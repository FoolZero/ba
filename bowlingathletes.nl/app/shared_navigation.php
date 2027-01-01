<?php
declare(strict_types=1);
/**
 * Bowling Athletes shared, presentation-only navigation (v2.3).
 * This file is included by both the website and MyBB plugin. It neither creates
 * sessions nor reads cookies, databases or MyBB globals. Roles are supplied by
 * the respective server-side identity providers, never by the browser.
 */
function ba_nav_items(): array {
    // Single source of truth. 'moderator' is verified against MyBB groups.
    // Change text, order, visibility and destinations HERE, not in the theme.
    return [
        ['name'=>'Home',            'page'=>'home',          'scope'=>'public'],
        ['name'=>'Nieuws & blogs',  'page'=>'news',          'scope'=>'public'],
        ['name'=>'Links',           'page'=>'links',         'scope'=>'public'],
        ['name'=>'Forum',           'page'=>'forum',         'scope'=>'public'],
        ['name'=>'Scores',          'page'=>'score',         'scope'=>'public'],
        ['name'=>'Ranglijsten',     'page'=>'leaderboard',   'scope'=>'public'],
        ['name'=>'Catalogus',       'page'=>'catalog',       'scope'=>'moderator'],
        ['name'=>'Dashboard',       'page'=>'dashboard',     'scope'=>'member'],
        ['name'=>'Speeldagen',      'page'=>'sessions',      'scope'=>'member'],
        ['name'=>'Scores invoeren', 'page'=>'edit',          'scope'=>'member'],
        ['name'=>'Profiel',         'page'=>'profile',       'scope'=>'member'],
        ['name'=>'Beheer',          'page'=>'admin',         'scope'=>'admin'],
        ['name'=>'Redactie',        'page'=>'admin_content', 'scope'=>'admin'],
        ['name'=>'Inloggen',        'page'=>'login',         'scope'=>'guest'],
        ['name'=>'Registreren',     'page'=>'register',      'scope'=>'guest'],
        ['name'=>'Uitloggen',       'page'=>'logout',        'scope'=>'member'],
        ['name'=>'?',               'page'=>'help_scores',   'scope'=>'public'],
    ];
}
function ba_nav_allowed(string $scope, string $role): bool {
    if ($scope==='public') return true;
    if ($scope==='guest') return $role==='guest';
    if ($scope==='member') return in_array($role,['member','moderator','admin'],true);
    if ($scope==='moderator') return $role==='moderator' || $role==='admin';
    return $scope==='admin' && $role==='admin';
}
function ba_nav_escape(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
/**
 * $surface is 'site' or 'forum'. Forum is a direct subdirectory of site.
 * $role is a verified guest/member/moderator/admin; all other values fail closed.
 * A website CSRF field or MyBB logoutkey is passed only by the host application.
 */
function ba_nav_render(string $surface, string $role, string $current, string $siteName,
                       string $csrfField = '', string $mybbLogoutKey = '', int $forumDepth = 0): string {
    if (!in_array($surface,['site','forum'],true)) throw new InvalidArgumentException('Invalid navigation surface');
    if (!in_array($role,['guest','member','moderator','admin'],true)) $role='guest';
    if ($forumDepth < 0 || $forumDepth > 20) throw new InvalidArgumentException('Invalid forum depth');
    $sitePrefix=$surface==='forum' ? str_repeat('../', $forumDepth + 1) : './';
    $forumPrefix=$surface==='forum' ? ($forumDepth ? str_repeat('../',$forumDepth) : './') : './forum/';
    $brand=ba_nav_escape($siteName);
    $html='<header class="ba-shared-header"><div class="ba-shared-wrap">'
        .'<a class="ba-shared-brand" href="'.$sitePrefix.'index.php?p=home">🎳 '.$brand.'</a>'
        .'<nav class="ba-shared-links" aria-label="Hoofdnavigatie">';
    foreach (ba_nav_items() as $item) {
        if (!ba_nav_allowed($item['scope'],$role)) continue;
        $page=$item['page'];
        if ($page==='logout') {
            if ($surface==='site') {
                $html.='<form method="post" action="'.$sitePrefix.'index.php?p=logout">'.$csrfField
                    .'<button type="submit" class="ba-shared-link">Uitloggen</button></form>';
            } elseif ($mybbLogoutKey!=='') {
                // MyBB validates its own logoutkey; never invent or bypass it.
                $html.='<a class="ba-shared-link" href="'.$forumPrefix.'member.php?action=logout&amp;logoutkey='
                    .rawurlencode($mybbLogoutKey).'">Uitloggen</a>';
            }
            continue;
        }
        $href=$page==='forum' ? $forumPrefix.'index.php' : $sitePrefix.'index.php?p='.rawurlencode($page);
        $active=($page===$current || ($page==='forum' && $surface==='forum')) ? ' aria-current="page"' : '';
        $help=$page==='help_scores' ? ' ba-shared-help' : '';
        $helpTitle=$page==='help_scores' ? ' aria-label="Handleiding Bowling Scores" title="Handleiding Bowling Scores"' : '';
        $html.='<a class="ba-shared-link'.$help.'" href="'.ba_nav_escape($href).'"'.$active.$helpTitle.'>'.ba_nav_escape($item['name']).'</a>';
    }
    return $html.'</nav></div></header>';
}
