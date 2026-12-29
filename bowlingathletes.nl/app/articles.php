<?php
declare(strict_types=1);

function article_categories(): array { return ['Nederland', 'Europa', 'Verenigde Staten', 'Techniek', 'Materiaal', 'Interviews', 'Evenementen']; }
function make_slug(string $title): string
{
    $name = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $title) ?: $title;
    $name = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $name));
    $name = trim($name, '-');
    return substr($name ?: 'artikel', 0, 175) . '-' . bin2hex(random_bytes(4));
}
function public_articles(?string $category = null, int $max = 24): array
{
    $max = max(1, min(60, $max));
    $where = "a.status = 'published' AND a.published_at <= NOW()";
    $params = [];
    if ($category !== null && in_array($category, article_categories(), true)) { $where .= ' AND a.category = ?'; $params[] = $category; }
    $q = db()->prepare("SELECT a.*,COALESCE(NULLIF(p.display_name, ''), u.username) AS author_name, u.username AS author_nickname, u.avatar AS author_avatar FROM ba_articles a LEFT JOIN mybb_users u ON a.author_uid = u.uid LEFT JOIN ba_author_profiles p ON p.uid = a.author_uid WHERE $where ORDER BY a.published_at DESC,a.id DESC LIMIT $max");
    $q->execute($params);
    return $q->fetchAll();
}
function article_by_slug(string $slug): ?array
{
    $q = db()->prepare("SELECT a.*,COALESCE(NULLIF(p.display_name, ''), u.username) AS author_name, u.username AS author_nickname, u.avatar AS author_avatar FROM ba_articles a LEFT JOIN mybb_users u ON a.author_uid = u.uid LEFT JOIN ba_author_profiles p ON p.uid = a.author_uid WHERE slug = ? AND status = 'published' AND published_at <= NOW() LIMIT 1");
    $q->execute([$slug]);
    return $q->fetch() ?: null;
}
function admin_articles(array $user): array
{
    $sql = "SELECT a.*,COALESCE(NULLIF(p.display_name, ''), u.username) AS author_name, u.username AS author_nickname, u.avatar AS author_avatar FROM ba_articles a LEFT JOIN mybb_users u ON a.author_uid = u.uid LEFT JOIN ba_author_profiles p ON p.uid = a.author_uid";
    $params = [];
    if (!is_admin($user)) { $sql .= ' WHERE a.author_uid = ?'; $params[] = (int)$user['uid']; }
    $sql .= ' ORDER BY a.updated_at DESC LIMIT 150';
    $q = db()->prepare($sql);
    $q->execute($params);
    return $q->fetchAll();
}
function editor_article(int $id, array $user): ?array
{
    $q = db()->prepare('SELECT * FROM ba_articles WHERE id = ?');
    $q->execute([$id]);
    $article = $q->fetch() ?: null;
    if ($article && !is_admin($user) && (int)$article['author_uid'] !== (int)$user['uid']) return null;
    return $article;
}
function homepage_headline(): ?array
{
    // Eén centrale keuze. Een concept wordt nooit op de voorpagina geplaatst.
    $q = db()->query("SELECT a.*, COALESCE(NULLIF(p.display_name, ''), u.username) AS author_name,
        u.username AS author_nickname, u.avatar AS author_avatar
        FROM ba_site_headline h JOIN ba_articles a ON a.id=h.article_id
        LEFT JOIN mybb_users u ON a.author_uid=u.uid
        LEFT JOIN ba_author_profiles p ON p.uid=a.author_uid
        WHERE h.id=1 AND a.status='published' AND a.published_at <= NOW() LIMIT 1");
    $selected = $q->fetch();
    if ($selected) return $selected;
    $articles = public_articles(null, 1);
    return $articles[0] ?? null;
}
function chosen_headline_id(): int
{
    return (int)db()->query('SELECT article_id FROM ba_site_headline WHERE id=1')->fetchColumn();
}
function get_author_profile(int $uid): string
{
    $q = db()->prepare('SELECT display_name FROM ba_author_profiles WHERE uid=?');
    $q->execute([$uid]);
    return (string)($q->fetchColumn() ?: '');
}
function save_author_profile(string $display, array $user): void
{
    $display = trim($display);
    if (mb_strlen($display) > 120 || preg_match('/[<>\x00-\x1f]/u', $display)) {
        throw new RuntimeException('Gebruik een naam van maximaal 120 tekens zonder stuurtekens of HTML.');
    }
    db()->prepare('INSERT INTO ba_author_profiles (uid,display_name) VALUES (?,?) ON DUPLICATE KEY UPDATE display_name=VALUES(display_name)')
        ->execute([(int)$user['uid'], $display]);
}
function validate_article(array $data): array
{
    $title = trim_text((string)($data['title'] ?? ''), 180);
    $category = (string)($data['category'] ?? 'Nederland');
    $excerpt = trim_text((string)($data['excerpt'] ?? ''), 350);
    $body = trim((string)($data['body'] ?? ''));
    $source = trim((string)($data['source_url'] ?? ''));
    $status = ($data['status'] ?? '') === 'published' ? 'published' : 'draft';
    if (mb_strlen($title) < 5 || !in_array($category, article_categories(), true) || mb_strlen($excerpt) < 25 || mb_strlen($body) < 80 || mb_strlen($body) > 60000 || !valid_source($source)) {
        throw new RuntimeException('Vul een titel (minimaal 5 tekens), samenvatting (25), artikel (80–60.000) en geldige categorie in. Een bronlink moet https gebruiken.');
    }
    return [$title, $category, $excerpt, $body, $source ?: null, $status];
}
function save_article(array $input, array $user): int
{
    [$title,$category,$excerpt,$body,$source,$status] = validate_article($input);
    $id = (int)($input['id'] ?? 0);
    $makeHeadline = isset($input['is_headline']) && $input['is_headline'] === '1';
    if ($makeHeadline && $status !== 'published') throw new RuntimeException('Een headline moet gepubliceerd zijn.');
    $pdo = db();
    $pdo->beginTransaction();
    try {
        if ($id > 0) {
            $article = editor_article($id, $user);
            if (!$article) throw new RuntimeException('Artikel niet gevonden of geen bewerkrechten.');
            $published = $status === 'published' ? ($article['published_at'] ?: date('Y-m-d H:i:s')) : null;
            $q = $pdo->prepare('UPDATE ba_articles SET title=?,category=?,excerpt=?,body=?,source_url=?,status=?,published_at=? WHERE id=?');
            $q->execute([$title,$category,$excerpt,$body,$source,$status,$published,$id]);
        } else {
            $q = $pdo->prepare('INSERT INTO ba_articles (author_uid,title,slug,category,excerpt,body,source_url,status,published_at) VALUES (?,?,?,?,?,?,?,?,?)');
            $q->execute([(int)$user['uid'],$title,make_slug($title),$category,$excerpt,$body,$source,$status,$status==='published'?date('Y-m-d H:i:s'):null]);
            $id = (int)$pdo->lastInsertId();
        }
        // Selectie is exclusief: één sitebrede headline, ongeacht redacteur.
        // Het deselecteren van een ander artikel mag de huidige headline niet wissen.
        if ($makeHeadline) {
            $pdo->prepare('INSERT INTO ba_site_headline (id,article_id) VALUES (1,?) ON DUPLICATE KEY UPDATE article_id=VALUES(article_id)')->execute([$id]);
        } else {
            $pdo->prepare('DELETE FROM ba_site_headline WHERE id=1 AND article_id=?')->execute([$id]);
        }
        if ($status !== 'published') {
            $pdo->prepare('DELETE FROM ba_site_headline WHERE id=1 AND article_id=?')->execute([$id]);
        }
        // Een redacteur mag uitsluitend de eigen auteursnaam wijzigen.
        $q = $pdo->prepare('SELECT author_uid FROM ba_articles WHERE id=?');
        $q->execute([$id]);
        if ((int)$q->fetchColumn() === (int)$user['uid']) {
            save_author_profile((string)($input['author_display_name'] ?? ''), $user);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $id;
}
function delete_article(int $id, array $user): void
{
    if (!editor_article($id, $user)) throw new RuntimeException('Artikel niet gevonden of geen verwijderrechten.');
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM ba_site_headline WHERE id=1 AND article_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM ba_articles WHERE id = ?')->execute([$id]);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
}
function body_html(string $body): string
{
    // Artikelen zijn platte tekst; hierdoor kan niemand scripts/HTML injecteren.
    return implode('', array_map(static fn(string $paragraph): string => '<p>'.nl2br(h(trim($paragraph)), false).'</p>', array_filter(preg_split('/\R{2,}/u', trim($body)), static fn($p) => trim($p)!=='')));
}
function article_date(?string $date): string
{
    if (!$date) return '';
    return (new DateTimeImmutable($date))->format('d-m-Y');
}
