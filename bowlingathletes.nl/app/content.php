<?php
declare(strict_types=1);
// Content is intentionally independent of MyBB's database structure.
function content_categories(): array { return ['Nederland', 'Europa', 'Verenigde Staten', 'Techniek', 'Materiaal', 'Interviews', 'Evenementen', 'Community']; }
function content_articles(string $kind = '', string $category = '', int $limit = 30): array {
    $sql="SELECT a.*,u.username AS author_name FROM ba_articles a JOIN ba_users u ON u.id=a.author_id WHERE a.status='published' AND (a.published_at IS NULL OR a.published_at<=NOW())";
    $params=[];
    if (in_array($kind,['news','blog'],true)) { $sql.=' AND a.kind=?'; $params[]=$kind; }
    if (in_array($category,content_categories(),true)) { $sql.=' AND a.category=?'; $params[]=$category; }
    $sql.=' ORDER BY a.is_headline DESC,a.published_at DESC,a.id DESC LIMIT '.max(1,min($limit,100));
    return all($sql,$params);
}
function content_article(int $id, bool $public = true): ?array {
    return one('SELECT a.*,u.username AS author_name FROM ba_articles a JOIN ba_users u ON u.id=a.author_id WHERE a.id=?'.($public?" AND a.status='published' AND (a.published_at IS NULL OR a.published_at<=NOW())":''),[$id]);
}
function content_links(): array { return all('SELECT * FROM ba_links WHERE is_active=1 ORDER BY sort_order,id LIMIT 100'); }
function content_safe_link(string $value): string {
    $value=trim($value);
    if (strlen($value)>500 || !filter_var($value,FILTER_VALIDATE_URL) || strtolower((string)parse_url($value,PHP_URL_SCHEME))!=='https') throw new InvalidArgumentException('Gebruik een geldige https-link.');
    return $value;
}
function content_action(string $page): void {
    if ($page==='article_save') {
        $u=admin_only();
        $id=max(0,(int)($_POST['id']??0));
        $title=trim((string)($_POST['title']??''));
        $summary=trim((string)($_POST['summary']??''));
        $body=trim((string)($_POST['body']??''));
        $kind=(string)($_POST['kind']??'news'); $category=(string)($_POST['category']??'Nederland');
        $status=(string)($_POST['status']??'draft'); $headline=isset($_POST['is_headline'])?1:0;
        $source=trim((string)($_POST['source_url']??''));
        if (mb_strlen($title)<5 || mb_strlen($title)>180 || mb_strlen($summary)<10 || mb_strlen($summary)>350 || mb_strlen($body)<20 || mb_strlen($body)>60000 || !in_array($kind,['news','blog'],true) || !in_array($category,content_categories(),true) || !in_array($status,['draft','published'],true)) throw new InvalidArgumentException('Titel (5–180), samenvatting (10–350) of tekst (20–60.000) ontbreekt, of kies een geldige categorie en status.');
        if ($source!=='') $source=content_safe_link($source);
        if ($headline && $status!=='published') throw new InvalidArgumentException('Een voorpagina-headline moet gepubliceerd zijn.');
        global $scoreDb;
        $scoreDb->beginTransaction();
        try {
            if ($headline) stmt('UPDATE ba_articles SET is_headline=0 WHERE is_headline=1');
            if ($id) {
                if (!one('SELECT id FROM ba_articles WHERE id=?',[$id])) throw new InvalidArgumentException('Artikel bestaat niet.');
                stmt("UPDATE ba_articles SET title=?,summary=?,body=?,kind=?,category=?,source_url=?,status=?,is_headline=?,published_at=CASE WHEN ?='draft' THEN NULL WHEN published_at IS NULL THEN NOW() ELSE published_at END WHERE id=?",[$title,$summary,$body,$kind,$category,$source?:null,$status,$headline,$status,$id]);
            } else {
                stmt("INSERT INTO ba_articles (author_id,title,summary,body,kind,category,source_url,status,is_headline,published_at) VALUES (?,?,?,?,?,?,?,?,?,CASE WHEN ?='published' THEN NOW() ELSE NULL END)",[$u['id'],$title,$summary,$body,$kind,$category,$source?:null,$status,$headline,$status]);
                $id=(int)$scoreDb->lastInsertId();
            }
            $scoreDb->commit();
        } catch (Throwable $e) { if ($scoreDb->inTransaction()) $scoreDb->rollBack(); throw $e; }
        flash('Artikel opgeslagen.'); go('admin_content',['edit'=>$id]);
    }
    if ($page==='article_delete') {
        admin_only(); $id=(int)($_POST['id']??0); if ($id>0) stmt('DELETE FROM ba_articles WHERE id=?',[$id]);
        flash('Artikel verwijderd.'); go('admin_content');
    }
    if ($page==='link_save') {
        admin_only();$id=max(0,(int)($_POST['id']??0));
        $title=trim((string)($_POST['title']??'')); $description=trim((string)($_POST['description']??''));
        if (mb_strlen($title)<2 || mb_strlen($title)>160 || mb_strlen($description)>500) throw new InvalidArgumentException('Controleer linknaam en beschrijving.');
        $href=content_safe_link((string)($_POST['href']??'')); $sort=max(0,min(9999,(int)($_POST['sort_order']??100)));
        $active=isset($_POST['is_active'])?1:0;
        if ($id) { if (!one('SELECT id FROM ba_links WHERE id=?',[$id])) throw new InvalidArgumentException('Link bestaat niet.'); stmt('UPDATE ba_links SET title=?,description=?,href=?,sort_order=?,is_active=? WHERE id=?',[$title,$description,$href,$sort,$active,$id]); }
        else stmt('INSERT INTO ba_links (title,description,href,sort_order,is_active) VALUES (?,?,?,?,?)',[$title,$description,$href,$sort,$active]);
        flash('Link opgeslagen.');go('admin_content');
    }
    if ($page==='link_delete') {
        admin_only();$id=(int)($_POST['id']??0);if ($id>0) stmt('DELETE FROM ba_links WHERE id=?',[$id]);flash('Link verwijderd.');go('admin_content');
    }
}
function forum_href(): string {
    global $config;
    $target=trim((string)($config['forum_url']??'forum/'));
    // Permit only HTTPS absolute links or safe relative paths.
    if (preg_match('~^https://[a-z0-9.-]+(?::\d+)?(?:/[^\s]*)?$~i',$target) || preg_match('~^http://(localhost|127\.0\.0\.1)(?::\d+)?(?:/[^\s]*)?$~i',$target)) return $target;
    if (preg_match('~^[a-zA-Z0-9_/-]+/$~',$target) && !str_contains($target,'..')) return base_url().ltrim($target,'/');
    return base_url().'forum/';
}
function content_card(array $article): void {
    echo '<article class="story-card"><div class="story-kicker">'.h($article['kind']==='blog'?'Blog':'Nieuws').' · '.h($article['category']).'</div><h3><a href="'.h(url('article',['id'=>(int)$article['id']])).'">'.h($article['title']).'</a></h3><p>'.h($article['summary']).'</p><div class="story-meta">'.h($article['author_name']).' · '.h(substr((string)($article['published_at']??''),0,10)).'</div><a class="story-more" href="'.h(url('article',['id'=>(int)$article['id']])).'">Lees verder →</a></article>';
}
function content_home(): void {
    $latest=content_articles('', '', 4);
    echo '<section class="section-title"><div><span class="eyebrow">01 / NIEUWS & VERHALEN</span><h2>Wat speelt er in de bowlingwereld?</h2></div><a class="button subtle" href="'.url('news').'">Alle artikelen →</a></section>';
    if ($latest) { echo '<div class="story-grid">';foreach($latest as $a)content_card($a);echo '</div>'; }
    else echo '<div class="panel"><p>Het eerste nieuwsbericht of blog verschijnt hier zodra de redactie een artikel publiceert.</p></div>';
    echo '<section class="section-title"><div><span class="eyebrow">02 / ONTDEK</span><h2>Handige bowlinglinks</h2></div><a href="'.url('links').'">Alle links →</a></section>';
    content_links_block(4);
    echo '<section class="community-banner"><span class="eyebrow">03 / COMMUNITY</span><h2>Samen verder bowlen.</h2><p>Discussieer over bowling, materiaal en wedstrijden op het MyBB-forum.</p><a class="button" href="'.h(forum_href()).'">Bezoek het MyBB-forum →</a></section>';
}
function content_links_block(int $max = 100): void {
    $links=array_slice(content_links(),0,$max);
    if (!$links) { echo '<p>Er zijn nog geen links gepubliceerd.</p>';return; }
    echo '<div class="resource-grid">';foreach($links as $link)echo '<a class="resource-card" target="_blank" rel="noopener noreferrer" href="'.h($link['href']).'"><span class="eyebrow">BOWLINGLINK</span><h3>'.h($link['title']).'</h3><p>'.h($link['description']).'</p><span>Bezoek website ↗</span></a>';echo '</div>';
}
function content_news_page(): void {
    $kind=(string)($_GET['kind']??''); $category=(string)($_GET['category']??'');
    layout_start('Nieuws & blogs');
    echo '<p>Nieuws, verhalen en tips over bowling.</p><div class="filters">';
    foreach([''=>'Alles','news'=>'Nieuws','blog'=>'Blog'] as $k=>$label)echo '<a class="pill'.($kind===$k?' selected':'').'" href="'.h(url('news',$k?['kind'=>$k]:[])).'">'.h($label).'</a>';
    echo '</div><div class="story-grid">';$items=content_articles($kind,$category,60);foreach($items as $a)content_card($a);echo '</div>';if(!$items)echo '<p>Er zijn nog geen gepubliceerde artikelen in deze selectie.</p>';
}
function content_article_page(): void {
    $a=content_article((int)($_GET['id']??0));if(!$a){http_response_code(404);layout_start('Artikel niet gevonden');echo '<p>Dit artikel is niet beschikbaar.</p>';return;}
    layout_start($a['title']);echo '<article class="reading panel"><p class="eyebrow">'.h($a['kind']==='blog'?'Blog':'Nieuws').' / '.h($a['category']).'</p><p class="article-lead">'.h($a['summary']).'</p><p>Door '.h($a['author_name']).' · '.h(substr((string)$a['published_at'],0,10)).'</p><div class="article-body">';
    foreach(preg_split('/\R{2,}/u',trim($a['body'])) as $paragraph)echo '<p>'.nl2br(h(trim($paragraph)),false).'</p>';
    echo '</div>';if($a['source_url'])echo '<p>Bron: <a href="'.h($a['source_url']).'" rel="noopener noreferrer nofollow" target="_blank">'.h($a['source_url']).' ↗</a></p>';echo '</article><p><a href="'.url('news').'">← Alle artikelen</a></p>';
}
function content_admin(): void {
    admin_only();layout_start('Nieuws, blogs en links beheren');
    $editing=isset($_GET['edit'])?content_article((int)$_GET['edit'],false):null;
    echo '<p>Maak nieuws en blogartikelen, bepaal wat als headline op de voorpagina verschijnt en beheer de links.</p><div class="cards"><section class="panel"><h2>'.($editing?'Artikel bewerken':'Nieuw artikel').'</h2><form method="post" action="'.url('article_save').'">'.csrf_field().'<input type="hidden" name="id" value="'.(int)($editing['id']??0).'">';
    field('title','Titel','text',(string)($editing['title']??''),'required minlength="5" maxlength="180"');
    echo '<div class="grid"><label>Type <select name="kind">';foreach(['news'=>'Nieuws','blog'=>'Blog'] as $k=>$label)echo '<option value="'.$k.'" '.(($editing['kind']??'news')===$k?'selected':'').'>'.$label.'</option>';echo '</select></label><label>Categorie <select name="category">';foreach(content_categories() as $c)echo '<option '.(($editing['category']??'Nederland')===$c?'selected':'').'>'.h($c).'</option>';echo '</select></label></div>';
    echo '<label>Korte samenvatting <textarea name="summary" required minlength="10" maxlength="350" rows="3">'.h($editing['summary']??'').'</textarea></label><label>Artikeltekst <textarea name="body" required minlength="20" maxlength="60000" rows="10">'.h($editing['body']??'').'</textarea></label>';
    field('source_url','Bronlink (optioneel, https://)','url',(string)($editing['source_url']??''),'maxlength="500"');
    echo '<label>Status <select name="status"><option value="draft">Concept</option><option value="published" '.(($editing['status']??'')==='published'?'selected':'').'>Gepubliceerd</option></select></label><label class="check"><input type="checkbox" name="is_headline" value="1" '.(!empty($editing['is_headline'])?'checked':'').'> Gebruik als voorpagina-headline</label><button>Artikel opslaan</button></form></section>';
    echo '<section class="panel"><h2>Artikelen</h2>';
    foreach(all('SELECT a.id,a.title,a.status,a.kind,a.published_at FROM ba_articles a ORDER BY a.updated_at DESC LIMIT 150') as $a) {
        echo '<div class="admin-row"><div><a href="'.h(url('admin_content',['edit'=>$a['id']])).'">'.h($a['title']).'</a><small>'.h($a['kind'].' · '.$a['status']).'</small></div><form method="post" action="'.url('article_delete').'" onsubmit="return confirm(\'Artikel definitief verwijderen?\')">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$a['id'].'"><button class="danger">Verwijderen</button></form></div>';
    }
    echo '</section></div><h2>Linkbeheer</h2><div class="cards"><section class="panel"><h3>Link toevoegen</h3><form method="post" action="'.url('link_save').'">'.csrf_field();field('title','Naam','text','','required maxlength="160"');field('href','Webadres (https://)','url','','required maxlength="500"');echo '<label>Beschrijving<textarea name="description" maxlength="500" rows="2"></textarea></label>';field('sort_order','Volgorde','number','100','min="0" max="9999"');echo '<label class="check"><input type="checkbox" name="is_active" checked> Zichtbaar</label><button>Toevoegen</button></form></section><section class="panel"><h3>Bestaande links</h3>';
    foreach(all('SELECT * FROM ba_links ORDER BY sort_order,id LIMIT 200') as $link){echo '<details><summary>'.h($link['title']).'</summary><form method="post" action="'.url('link_save').'">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$link['id'].'">';field('title','Naam','text',$link['title'],'required maxlength="160"');field('href','URL','url',$link['href'],'required maxlength="500"');echo '<label>Beschrijving<textarea name="description" maxlength="500">'.h($link['description']).'</textarea></label>';field('sort_order','Volgorde','number',(string)$link['sort_order'],'min="0" max="9999"');echo '<label class="check"><input type="checkbox" name="is_active" '.($link['is_active']?'checked':'').'> Zichtbaar</label><button>Wijzigingen opslaan</button></form><form method="post" action="'.url('link_delete').'" onsubmit="return confirm(\'Link verwijderen?\')">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$link['id'].'"><button class="danger">Verwijderen</button></form></details>';}
    echo '</section></div>';
}
function seed_content(PDO $db): void {
    $q=$db->prepare('INSERT INTO ba_links (title,description,href,sort_order,is_active) VALUES (?,?,?,?,1)');
    foreach([
       ['Nederlandse Bowling Federatie','Competities, verenigingen en evenementen.','https://nbf.bowlen.nl/',10],
       ['European Bowling Federation','Europese toernooien en kampioenschappen.','https://europeanbowling.sport/',20],
       ['Professional Bowlers Association','Professioneel bowlen in de Verenigde Staten.','https://www.pba.com/',30],
       ['PWBA Tour','Professionele damesbowlingtour.','https://pwba.com/',40],
       ['Kegel','Informatie over baanonderhoud en oliepatronen.','https://www.kegel.net/',50],
       ['USBC','Bowlinginformatie, regels en opleidingen.','https://bowl.com/',60],
    ] as $row) $q->execute($row);
}
