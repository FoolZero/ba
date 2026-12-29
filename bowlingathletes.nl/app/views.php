<?php
declare(strict_types=1);

function layout_head(string $title, string $description = 'Bowling Athletes 2.0 – nieuws, kennis en verhalen uit de Nederlandse en internationale bowlingsport.'): void
{
    $user = current_user();
    ?><!doctype html>
<html lang="nl"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#081b2a">
<meta name="description" content="<?= h($description) ?>">
<title><?= h($title) ?> · Bowling Athletes 2.0</title>
<link rel="icon" href="<?= h(site_url('assets/logo.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= h(site_url('assets/style.css')) ?>">
<script defer src="<?= h(site_url('assets/site.js')) ?>"></script>
</head><body>
<div class="top-strip"><div class="wrap strip-layout"><span>THE HOME OF <b>TEN-PIN BOWLING</b></span><span>NEDERLAND · EUROPA · VERENIGDE STATEN</span><a href="https://nbf.bowlen.nl/" target="_blank" rel="noopener noreferrer">Nederlandse Bowling Federatie ↗</a></div></div>
<header class="site-header"><div class="wrap nav-layout">
<a class="brand" href="<?= h(site_url('index.php')) ?>" aria-label="Bowling Athletes 2.0 home"><img src="<?= h(site_url('assets/logo.svg')) ?>" width="46" height="46" alt=""><span>BOWLING <strong>ATHLETES</strong> <i>2.0</i><small>THE BOWLING HUB</small></span></a>
<button class="menu-toggle" type="button" aria-expanded="false" aria-controls="site-nav" aria-label="Menu openen">☰</button>
<nav class="main-nav" id="site-nav" aria-label="Hoofdnavigatie"><a href="<?= h(site_url('index.php')) ?>">Home</a><a href="<?= h(site_url('index.php?page=news')) ?>">Nieuws & blogs</a><a href="<?= h(site_url('index.php#improve')) ?>">Techniek</a><a href="<?= h(site_url('index.php#resources')) ?>">Links</a><a href="<?= h(forum_url()) ?>">Forum ↗</a><a href="<?= h(site_url('score/')) ?>">Scores ↗</a></nav>
<div class="nav-user">
<?php if ($user): ?><span class="hello">Hoi, <?= h($user['username']) ?></span><?php if (can_write_blog($user)): ?><a class="btn btn-outline-sm" href="<?= h(site_url('index.php?page=dashboard')) ?>">Redactie</a><?php endif; ?>
<form action="<?= h(site_url('index.php?action=logout')) ?>" method="post"><?= csrf_field() ?><button class="btn btn-dark-sm" type="submit">Uitloggen</button></form>
<?php else: ?><a class="nav-login" href="<?= h(site_url('index.php?page=login')) ?>">Inloggen</a><a class="btn btn-primary-sm" href="<?= h(site_url('index.php?page=register')) ?>">Word lid <span aria-hidden="true">↗</span></a><?php endif; ?>
</div></div></header>
<?php $flash = take_flash(); if ($flash): ?><div class="wrap"><div class="flash <?= h($flash['type']) ?>" role="status"><?= h($flash['message']) ?></div></div><?php endif; ?>
<main id="main">
<?php
}
function layout_foot(): void
{
    ?><div class="footer-cta"><div class="wrap cta-layout"><div><span class="eyebrow">HIER BEGINT JOUW VOLGENDE FRAME</span><h2>Meer dan alleen<br><em>een sport.</em></h2><p>Verhalen, kennis en mensen die dezelfde passie delen.</p></div><a class="btn btn-primary" href="<?= h(site_url('index.php?page=news')) ?>">Ontdek alle verhalen ↗</a></div></div>
</main><footer><div class="wrap"><div class="footer-grid"><div><a href="<?= h(site_url('index.php')) ?>" class="footer-brand">BOWLING ATHLETES <b>2.0</b></a><p>Een onafhankelijk platform voor iedereen met een passie voor bowling. Van de lokale bowlingbaan tot het wereldpodium.</p></div><div><strong>Ontdek</strong><a href="<?= h(site_url('index.php?page=news')) ?>">Nieuws & blogs</a><a href="<?= h(site_url('index.php#improve')) ?>">Techniek en tactiek</a><a href="<?= h(site_url('index.php#resources')) ?>">Bowlingsites</a></div><div><strong>Community</strong><a href="<?= h(site_url('index.php?page=register')) ?>">Registreren</a><a href="<?= h(site_url('index.php?page=login')) ?>">Inloggen</a><a href="<?= h(forum_url()) ?>">MyBB-forum</a><a href="<?= h(site_url('score/')) ?>">Scores en ranglijsten</a></div></div><div class="footer-bottom"><span>© <?= date('Y') ?> Bowling Athletes 2.0</span><span>Sport verbindt. Kennis brengt je verder.</span></div></div></footer></body></html><?php
}
function article_card(array $article, bool $feature = false): void
{
    $slug = 'index.php?page=article&slug='.rawurlencode($article['slug']);
    ?><article class="story-card <?= $feature ? 'featured' : '' ?>"><a class="story-visual <?= $feature ? 'visual-feature' : '' ?>" href="<?= h(site_url($slug)) ?>" aria-label="Lees: <?= h($article['title']) ?>"><span class="story-category"><?= h(mb_strtoupper($article['category'])) ?></span><span class="bowling-graphic"><span class="pin-shape">♟</span><span class="ball-shape"></span></span><span class="visual-label">BOWLING ATHLETES <b>2.0</b></span></a><div class="story-content"><div class="story-meta"><?= h($article['category']) ?> <span class="dot">•</span> <?= h(article_date($article['published_at'])) ?></div><div class="story-author"><?= author_html($article) ?></div><h3><a href="<?= h(site_url($slug)) ?>"><?= h($article['title']) ?></a></h3><p><?= h($article['excerpt']) ?></p><a class="text-link" href="<?= h(site_url($slug)) ?>">Lees het verhaal <span aria-hidden="true">↗</span></a></div></article><?php
}
function empty_articles(): void
{
    ?><div class="empty-state"><div class="empty-icon">◎</div><h3>Het eerste verhaal verschijnt binnenkort.</h3><p>De redactie werkt aan nieuws en achtergrondverhalen uit de Nederlandse en internationale bowlingsport.</p><a class="text-link" href="https://nbf.bowlen.nl/" target="_blank" rel="noopener noreferrer">Bezoek ondertussen de Nederlandse Bowling Federatie ↗</a></div><?php
}
function field(string $name, string $label, string $type = 'text', string $value = '', string $extra = ''): void
{
    ?><label class="field"><span><?= h($label) ?></span><input name="<?= h($name) ?>" id="<?= h($name) ?>" type="<?= h($type) ?>" value="<?= h($value) ?>" <?= $extra ?>></label><?php
}
