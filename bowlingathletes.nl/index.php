<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
$page = (string)($_GET['page'] ?? 'home');
// Old activation links are handled by MyBB, not by the website.
if ($page === 'activate') { header('Location: '.forum_url('member.php?action=login'), true, 302); exit; }
$action = (string)($_GET['action'] ?? '');
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf();
        switch ($action) {
            case 'logout':
                logout(); flash('Je bent uitgelogd.'); go('index.php');
            case 'save_article':
                $user = require_editor();
                $id = save_article($_POST, $user);
                flash('Het artikel is opgeslagen.'); go('index.php?page=editor&id='.$id);
            case 'delete_article':
                $user = require_editor();
                delete_article((int)($_POST['id'] ?? 0), $user);
                flash('Het artikel is verwijderd.'); go('index.php?page=dashboard');
            default:
                http_response_code(400);
                throw new RuntimeException('Onbekende actie.');
        }
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    } catch (PDOException $e) {
        error_log('BA database error: '.$e->getMessage());
        http_response_code(503);
        $error = 'Databaseverbinding tijdelijk niet beschikbaar. Controleer de configuratie of probeer later opnieuw.';
    }
}
if (in_array($page, ['home','news','article','dashboard','editor'], true)) {
    try {
        if ($page === 'dashboard' || $page === 'editor') $editor = require_editor();
        if ($page === 'home') {
            $headline = homepage_headline();
            $featured = public_articles(null, 5);
            if ($headline) $featured = array_values(array_filter($featured, static fn(array $a): bool => (int)$a['id'] !== (int)$headline['id']));
            $featured = array_slice($featured, 0, 4);
        }
        if ($page === 'news') {
            $category = (string)($_GET['category'] ?? '');
            $articles = public_articles(in_array($category, article_categories(), true) ? $category : null, 48);
        }
        if ($page === 'article') {
            $article = article_by_slug((string)($_GET['slug'] ?? ''));
            if (!$article) { http_response_code(404); $page = 'not_found'; }
        }
        if ($page === 'dashboard') { $mine = admin_articles($editor); $headlineId = chosen_headline_id(); }
        if ($page === 'editor') {
            $headlineId = chosen_headline_id();
            $displayName = get_author_profile((int)$editor['uid']);
            $editing = (int)($_GET['id'] ?? 0);
            $article = $editing ? editor_article($editing, $editor) : null;
            if ($editing && !$article) { http_response_code(404); $page = 'not_found'; }
            if ($article) $displayName = get_author_profile((int)$article['author_uid']);
        }
    } catch (PDOException $e) {
        error_log('BA query error: '.$e->getMessage());
        http_response_code(503); $page = 'service_error';
    } catch (RuntimeException $e) { http_response_code(403); $error = $e->getMessage(); $page = 'permission_error'; }
}
layout_head(match($page) {
    'home' => 'Home', 'news' => 'Nieuws & blogs', 'article' => $article['title'] ?? 'Artikel', 'login' => 'Inloggen', 'register' => 'Registreren',
    'dashboard' => 'Redactie', 'editor' => 'Artikel bewerken', default => 'Bowling Athletes'
});
if ($error): ?><div class="wrap"><div class="flash error" role="alert"><?= h($error) ?></div></div><?php endif;

if ($page === 'home'): ?>
<section class="hero"><div class="wrap hero-grid"><div class="hero-copy"><span class="kicker"><span class="live-dot"></span> HÉT PLATFORM VOOR BOWLINGLIEFHEBBERS</span>
<?php if ($headline): ?><div class="hero-feature-kicker">UITGELICHT BLOG · <?= h(mb_strtoupper($headline['category'])) ?></div><h1 class="hero-blog-title"><?= h($headline['title']) ?></h1><p><?= h($headline['excerpt']) ?></p><div class="hero-headline-author">Door <?= author_html($headline) ?></div><div class="hero-actions"><a class="btn btn-primary" href="<?= h(site_url('index.php?page=article&slug='.rawurlencode($headline['slug']))) ?>">Lees het blog ↗</a><a class="btn btn-ghost" href="<?= h(site_url('index.php?page=news')) ?>">Andere verhalen →</a></div>
<?php else: ?><h1>Meer dan<br>alleen <em>bowlen.</em></h1><p>Bowlingnieuws, verhalen achter de sport en inzichten die je spel verder brengen. Van de Nederlandse bowlingbanen tot het internationale podium.</p><div class="hero-actions"><a class="btn btn-primary" href="<?= h(site_url('index.php?page=news')) ?>">Ontdek het laatste nieuws ↗</a></div><?php endif; ?>
<div class="hero-proof"><span><b>01</b> Nederlands nieuws</span><span><b>02</b> Internationale blik</span><span><b>03</b> Jouw community</span></div></div><div class="hero-art"><div class="hero-image" role="img" aria-label="Bowler van achteren gezien tijdens een worp richting de bowlingpins"><img src="<?= h(site_url('assets/bowler-naar-pins.webp')) ?>" alt="" width="1536" height="1024" fetchpriority="high"><span class="hero-side-label">FOCUS · PASSIE · PRECISIE</span></div><div class="hero-caption"><span class="dot"></span> THE NEXT GENERATION OF BOWLING <span>BA 2.0 / NL</span></div></div></div><div class="hero-bottom-line"></div></section>
<div class="ticker"><div class="wrap ticker-inner"><span class="ticker-badge">● IN DE SPOTLIGHT</span><?php if ($headline): ?><span><?= h($headline['title']) ?></span><a href="<?= h(site_url('index.php?page=article&slug='.rawurlencode($headline['slug']))) ?>">Lees het blog ↗</a><?php else: ?><span>Binnenkort: het eerste blog op Bowling Athletes 2.0</span><a href="<?= h(site_url('index.php?page=news')) ?>">Alle blogs ↗</a><?php endif; ?></div></div>
<section class="content-section" id="news"><div class="wrap"><div class="section-heading"><div><div class="eyebrow">01 / NIEUWS & VERHALEN</div><h2>Wat speelt er in<br><em>de bowlingwereld?</em></h2></div><div class="heading-side"><p>Nieuwe perspectieven, grootse prestaties en verhalen die je niet wilt missen.</p><a class="text-link" href="<?= h(site_url('index.php?page=news')) ?>">Alle artikelen bekijken <span>↗</span></a></div></div>
<?php if ($featured): ?><div class="stories-grid"><?php foreach ($featured as $i => $item) article_card($item, $i === 0); ?></div><?php else: empty_articles(); endif; ?>
<div class="region-bar"><span>IN DE SPOTLIGHT</span><a href="<?= h(site_url('index.php?page=news&category=Nederland')) ?>">NEDERLAND <b>↗</b></a><a href="<?= h(site_url('index.php?page=news&category=Europa')) ?>">EUROPA <b>↗</b></a><a href="<?= h(site_url('index.php?page=news&category=Verenigde%20Staten')) ?>">VERENIGDE STATEN <b>↗</b></a></div></div></section>
<section class="improve-section" id="improve"><div class="wrap"><div class="section-heading dark"><div><div class="eyebrow">02 / WORD EEN BETERE BOWLER</div><h2>Kleine aanpassingen.<br><em>Groot verschil.</em></h2></div><p>Bowling is meer dan kracht. Leer de baan lezen, verbeter je herhaalbaarheid en maak slimmere keuzes.</p></div><div class="skill-grid"><div class="skill-card"><span class="skill-number">01 / TECHNIEK</span><span class="skill-icon">◎</span><h3>Release & precisie</h3><p>Een stabiele aanloop, ontspannen release en consequente lijn vormen de basis van elke goede worp.</p><a href="https://bowl.com/coaching" target="_blank" rel="noopener noreferrer">Meer over techniek ↗</a></div><div class="skill-card"><span class="skill-number">02 / STRATEGIE</span><span class="skill-icon">⌖</span><h3>Lees de baan</h3><p>Oliepatronen veranderen het balgedrag. Observeer de reactie en pas je positie stap voor stap aan.</p><a href="https://www.kegel.net/wpa" target="_blank" rel="noopener noreferrer">Verdiep je in oliepatronen ↗</a></div><div class="skill-card"><span class="skill-number">03 / CONSTANTHEID</span><span class="skill-icon">↗</span><h3>Spare game</h3><p>Maak van je spares een wapen met een vaste routine, heldere richtpunten en gerichte training.</p><a href="https://bowl.com/coaching" target="_blank" rel="noopener noreferrer">Train slimmer ↗</a></div></div></div></section>
<section class="content-section resources-section" id="resources"><div class="wrap"><div class="section-heading"><div><div class="eyebrow">03 / DE BOWLINGWERELD</div><h2>Volg de sport.<br><em>Overal.</em></h2></div><p>Van de competities bij jou in de buurt tot de grootste internationale tours: ontdek de officiële kanalen.</p></div><div class="resource-grid"><a href="https://nbf.bowlen.nl/" target="_blank" rel="noopener noreferrer" class="resource-card"><span class="resource-monogram">NL</span><span class="resource-name">NEDERLAND</span><h3>Nederlandse Bowling Federatie</h3><p>Wedstrijden, competities, evenementen en verenigingen.</p><span class="resource-visit">Bezoek website ↗</span></a><a href="https://europeanbowling.sport/" target="_blank" rel="noopener noreferrer" class="resource-card"><span class="resource-monogram">EU</span><span class="resource-name">EUROPA</span><h3>European Bowling Federation</h3><p>Europese kampioenschappen, kalenders en resultaten.</p><span class="resource-visit">Bezoek website ↗</span></a><a href="https://www.pba.com/" target="_blank" rel="noopener noreferrer" class="resource-card"><span class="resource-monogram">US</span><span class="resource-name">VERENIGDE STATEN</span><h3>Professional Bowlers Association</h3><p>Het professionele Amerikaanse bowlingcircuit.</p><span class="resource-visit">Bezoek website ↗</span></a><a href="https://pwba.com/" target="_blank" rel="noopener noreferrer" class="resource-card"><span class="resource-monogram">W</span><span class="resource-name">DAMESCIRCUIT</span><h3>PWBA Tour</h3><p>Nieuws, speelsters en toernooien uit het damesbowlen.</p><span class="resource-visit">Bezoek website ↗</span></a></div></div></section>
<section class="community-banner"><div class="wrap community-layout"><div><div class="eyebrow">04 / SAMEN STERKER</div><h2>Jouw passie.<br><em>Onze community.</em></h2><p>Deel ervaringen en ga in gesprek met andere bowlers via het bestaande MyBB-forum. Eén account voor de website en het forum.</p></div><div class="community-actions"><a class="btn btn-primary" href="<?= h(site_url('index.php?page=register')) ?>">Maak een account ↗</a><a class="btn btn-light-outline" href="<?= h(forum_url()) ?>">Naar het forum →</a></div></div></section>

<?php elseif ($page === 'news'): ?>
<section class="page-hero"><div class="wrap"><div class="eyebrow">DE WERELD VAN DE SPORT</div><h1>Nieuws & <em>blogs.</em></h1><p>Verhalen uit Nederland, Europa en de Verenigde Staten. Geschreven door de redactie van Bowling Athletes 2.0.</p></div></section>
<section class="content-section"><div class="wrap"><nav class="category-filters" aria-label="Filter nieuws"><a class="<?= empty($category) ? 'selected' : '' ?>" href="<?= h(site_url('index.php?page=news')) ?>">Alles</a><?php foreach(article_categories() as $c): ?><a class="<?= ($category ?? '') === $c ? 'selected' : '' ?>" href="<?= h(site_url('index.php?page=news&category='.rawurlencode($c))) ?>"><?= h($c) ?></a><?php endforeach; ?></nav><?php if ($articles): ?><div class="stories-grid all-stories"><?php foreach ($articles as $item) article_card($item); ?></div><?php else: empty_articles(); endif; ?></div></section>

<?php elseif ($page === 'article'): ?>
<section class="article-header"><div class="wrap narrow"><a class="back-link" href="<?= h(site_url('index.php?page=news')) ?>">← Terug naar het nieuws</a><div class="eyebrow"><?= h(mb_strtoupper($article['category'])) ?> / BOWLING ATHLETES 2.0</div><h1><?= h($article['title']) ?></h1><p class="article-lead"><?= h($article['excerpt']) ?></p><div class="article-byline">Door <?= author_html($article) ?> <span>•</span> <?= h(article_date($article['published_at'])) ?></div></div></section><section class="article-section"><div class="wrap narrow"><div class="article-body"><?= body_html($article['body']) ?></div><?php if (!empty($article['source_url'])): ?><div class="article-source">Bron of verder lezen: <a rel="nofollow noopener noreferrer" target="_blank" href="<?= h($article['source_url']) ?>"><?= h(parse_url($article['source_url'], PHP_URL_HOST) ?: $article['source_url']) ?> ↗</a></div><?php endif; ?><a class="btn btn-outline-sm" href="<?= h(site_url('index.php?page=news')) ?>">← Meer verhalen</a></div></section>

<?php elseif ($page === 'login' || $page === 'register'): ?>
<section class="auth-section"><div class="wrap auth-grid"><div class="auth-aside"><div class="eyebrow">JOIN THE COMMUNITY</div><h2>Dit is jouw<br><em>bowlingwereld.</em></h2><p>Eén bestaand MyBB-account voor Bowling Athletes 2.0 en het forum. Je wachtwoord wordt uitsluitend door MyBB verwerkt.</p><div class="auth-pins">● ● ●</div></div><div class="auth-panel"><div class="eyebrow">MYBB ACCOUNT</div><h1><?= $page === 'login' ? 'Inloggen' : 'Registreren' ?><span>.</span></h1>
<?php if (current_user()): ?><p class="auth-intro">Je bent al aangemeld als <?= h(current_user()['username']) ?>.</p><a class="btn btn-primary form-submit" href="<?= h(site_url('index.php')) ?>">Terug naar de website ↗</a>
<?php elseif ($page === 'login'): ?><p class="auth-intro">Meld je veilig aan met de inlogpagina van het bestaande MyBB-forum. Keer daarna terug naar de website; je bent hier automatisch ingelogd.</p><a class="btn btn-primary form-submit" href="<?= h(forum_url('member.php?action=login')) ?>">Inloggen met MyBB ↗</a><div class="auth-switch">Nog geen account? <a href="<?= h(site_url('index.php?page=register')) ?>">Registreren →</a></div>
<?php else: ?><p class="auth-intro">Maak je account rechtstreeks aan in het MyBB-forum. MyBB verzorgt de registratie, activatie en eventuele wachtwoordherstel.</p><a class="btn btn-primary form-submit" href="<?= h(forum_url('member.php?action=register')) ?>">Registreren via MyBB ↗</a><div class="auth-switch">Al geregistreerd? <a href="<?= h(site_url('index.php?page=login')) ?>">Inloggen →</a></div><?php endif; ?></div></div></section>

<?php elseif ($page === 'dashboard'): ?>
<section class="page-hero compact"><div class="wrap"><div class="eyebrow">BOWLING ATHLETES / REDACTIE</div><h1>Artikel<em>beheer.</em></h1><p><?= is_admin($editor) ? 'Beheer artikelen van alle auteurs.' : 'Schrijf, bewerk en publiceer je eigen artikelen.' ?></p><a class="btn btn-primary" href="<?= h(site_url('index.php?page=editor')) ?>">+ Nieuw artikel</a></div></section><section class="content-section dashboard-section"><div class="wrap"><div class="dashboard-head"><h2>Artikelen</h2><span><?= count($mine) ?> items</span></div><div class="dashboard-table"><?php if (!$mine): ?><p class="muted">Er zijn nog geen artikelen. Maak je eerste blogbericht.</p><?php endif; ?><?php foreach($mine as $item): ?><div class="dashboard-row"><div><span class="dash-status <?= h($item['status']) ?>"><?= $item['status'] === 'published' ? 'Gepubliceerd' : 'Concept' ?></span><h3><?= h($item['title']) ?></h3><p><?= h($item['category']) ?> · <?= h($item['author_name'] ?? 'Onbekend') ?> · <?= h(article_date($item['updated_at'])) ?><?php if ((int)$item['id'] === $headlineId): ?> · ★ Voorpagina-headline<?php endif; ?></p></div><div class="dash-actions"><a class="btn btn-outline-sm" href="<?= h(site_url('index.php?page=editor&id='.$item['id'])) ?>">Bewerken</a><form method="post" action="<?= h(site_url('index.php?page=dashboard&action=delete_article')) ?>" data-confirm="Dit artikel echt verwijderen?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$item['id'] ?>"><button class="btn btn-danger" type="submit">Verwijderen</button></form></div></div><?php endforeach; ?></div></div></section>

<?php elseif ($page === 'editor'): ?>
<section class="page-hero compact"><div class="wrap"><div class="eyebrow">BOWLING ATHLETES / REDACTIE</div><h1><?= $article ? 'Bewerk je' : 'Schrijf een' ?> <em>artikel.</em></h1><p>Maak een verhaal en kies of het als concept bewaard of direct gepubliceerd wordt.</p></div></section><section class="content-section editor-section"><div class="wrap editor-wrap"><a class="back-link" href="<?= h(site_url('index.php?page=dashboard')) ?>">← Terug naar de redactie</a><form class="site-form editor-form" action="<?= h(site_url('index.php?page=editor&action=save_article')) ?>" method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)($article['id'] ?? 0) ?>">
<?php if (!$article || (int)$article['author_uid'] === (int)$editor['uid']): ?><label class="field"><span>Naam auteur (optioneel; leeg = MyBB-gebruikersnaam)</span><input type="text" name="author_display_name" maxlength="120" value="<?= h((string)($_POST['author_display_name'] ?? $displayName)) ?>" placeholder="Je echte naam"></label><?php else: ?><p class="form-hint">De auteursnaam wordt door de oorspronkelijke auteur beheerd.</p><?php endif; ?>
<?php field('title','Titel','text',(string)($article['title'] ?? ($_POST['title'] ?? '')),'required maxlength="180" minlength="5"'); ?>
<label class="field"><span>Categorie</span><select name="category" required><?php foreach(article_categories() as $cat): ?><option value="<?= h($cat) ?>" <?= ($article['category'] ?? ($_POST['category'] ?? 'Nederland')) === $cat ? 'selected' : '' ?>><?= h($cat) ?></option><?php endforeach; ?></select></label>
<label class="field"><span>Korte samenvatting (25–350 tekens)</span><textarea name="excerpt" required minlength="25" maxlength="350" rows="3"><?= h((string)($article['excerpt'] ?? ($_POST['excerpt'] ?? ''))) ?></textarea></label>
<label class="field"><span>Artikeltekst (minimaal 80 tekens)</span><textarea name="body" required minlength="80" maxlength="60000" rows="16" placeholder="Schrijf in alinea's. Lege regels scheiden alinea's."><?= h((string)($article['body'] ?? ($_POST['body'] ?? ''))) ?></textarea></label>
<?php field('source_url','Bronlink (optioneel; https://...)','url',(string)($article['source_url'] ?? ($_POST['source_url'] ?? '')),'maxlength="500" placeholder="https://..."'); ?>
<label class="field"><span>Status</span><select name="status"><option value="draft" <?= ($article['status'] ?? ($_POST['status'] ?? 'draft')) === 'draft' ? 'selected' : '' ?>>Concept — alleen zichtbaar in de redactie</option><option value="published" <?= ($article['status'] ?? ($_POST['status'] ?? 'draft')) === 'published' ? 'selected' : '' ?>>Publiceren — zichtbaar op de website</option></select></label>
<label class="headline-checkbox"><input type="checkbox" name="is_headline" value="1" <?= (isset($_POST['is_headline']) ? $_POST['is_headline'] === '1' : ($article && (int)$article['id'] === $headlineId)) ? 'checked' : '' ?>><span>Toon dit gepubliceerde blog als headline op de voorpagina (vervangt de vorige)</span></label>
<p class="form-hint">De forum-nickname en eventuele avatar worden automatisch uit je MyBB-profiel geladen. Een headline moet gepubliceerd zijn. Artikelen worden veilig als platte tekst weergegeven. HTML en scripts worden niet uitgevoerd.</p><div class="form-buttons"><button class="btn btn-primary" type="submit">Artikel opslaan ↗</button><a class="btn btn-outline-sm" href="<?= h(site_url('index.php?page=dashboard')) ?>">Annuleren</a><?php if ($article && $article['status'] === 'published'): ?><a class="text-link" href="<?= h(site_url('index.php?page=article&slug='.$article['slug'])) ?>">Bekijk publicatie ↗</a><?php endif; ?></div></form></div></section>

<?php else: ?><section class="content-section"><div class="wrap empty-state"><h1><?= $page === 'service_error' ? 'Dienst tijdelijk niet beschikbaar' : ($page === 'permission_error' ? 'Geen toegang' : 'Pagina niet gevonden') ?></h1><p><?= $page === 'service_error' ? 'Controleer of de database bereikbaar is en ba_site.sql is geïmporteerd.' : ($error ?: 'Deze pagina bestaat niet of is niet beschikbaar.') ?></p><a class="btn btn-primary" href="<?= h(site_url('index.php')) ?>">Terug naar de homepage</a></div></section><?php endif;
layout_foot();
