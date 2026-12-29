<?php
/**
 * Bowling Athletes 2.0 site navigation for MyBB 1.8.x.
 * Copy this file to YOUR EXISTING forum/inc/plugins/ directory, then enable
 * "Bowling Athletes – website menu" in MyBB Admin CP > Configuration > Plugins.
 * This file does not replace any MyBB template or change existing users.
 */
if (!defined('IN_MYBB')) { die('Directe toegang niet toegestaan.'); }

$plugins->add_hook('pre_output_page', 'ba_site_nav_render');

function ba_site_nav_info(): array
{
    return [
        'name' => 'Bowling Athletes – website menu',
        'description' => 'Toont de hoofdmenubalk van Bowling Athletes 2.0 boven het MyBB-forum.',
        'website' => 'https://bowlingathletes.nl/',
        'author' => 'Bowling Athletes',
        'version' => '1.1.0',
        'compatibility' => '18*',
    ];
}
function ba_site_nav_activate(): void {}
function ba_site_nav_deactivate(): void {}

function ba_site_nav_render(string $page): string
{
    global $mybb;
    // The pre_output_page hook expects the MODIFIED forum HTML as its return value.
    // Do not redirect to, or substitute, the website homepage.
    if (strpos($page, 'id="ba-site-bar"') !== false || stripos($page, '<body') === false) return $page;
    // Pas deze URL aan als de website onder een ander domein staat.
    $base = preg_replace('~/forum/?$~i', '/', rtrim((string)($mybb->settings['bburl'] ?? ''), '/'));
    if (!$base || !preg_match('~^https?://~i', $base)) return $page;
    $base = rtrim($base, '/') . '/';
    $links = [
        ['Home', $base],
        ['Nieuws & blogs', $base.'index.php?page=news'],
        ['Techniek', $base.'index.php#improve'],
        ['Links', $base.'index.php#resources'],
        ['Scores', $base.'score/'],
    ];
    $items = '';
    foreach ($links as [$name, $url]) {
        $items .= '<a href="'.htmlspecialchars($url, ENT_QUOTES, 'UTF-8').'">'.htmlspecialchars($name, ENT_QUOTES, 'UTF-8').'</a>';
    }
    $username = trim((string)($mybb->user['username'] ?? ''));
    $right = $username !== ''
        ? '<span class="ba-site-user">Hoi, '.htmlspecialchars($username, ENT_QUOTES, 'UTF-8').'</span>'
        : '<a href="'.$base.'index.php?page=login">Inloggen</a>';
    $css = '<style>
        #ba-site-bar{box-sizing:border-box;position:relative;z-index:9999;background:#fff;color:#354e5d;border-bottom:1px solid #e5eded;font:750 12px/1.6 Inter,Segoe UI,system-ui,sans-serif}
        #ba-site-bar *,#ba-site-bar *:before,#ba-site-bar *:after{box-sizing:border-box}
        #ba-site-bar .ba-site-inner{max-width:1200px;margin:0 auto;min-height:82px;padding:10px 20px;display:flex;align-items:center;gap:24px;flex-wrap:wrap}
        #ba-site-bar a{display:inline-block;padding:8px 5px;color:#354e5d;text-decoration:none}
        #ba-site-bar a:hover,#ba-site-bar a:focus-visible{color:#0c9990;text-decoration:underline}
        #ba-site-bar .ba-site-brand{font-weight:900;letter-spacing:-.035em;font-size:16px;color:#10293b;margin-right:auto;white-space:nowrap}
        #ba-site-bar .ba-site-brand strong{color:#119b96}
        #ba-site-bar .ba-site-nav{display:flex;gap:20px;align-items:center;flex-wrap:wrap}
        #ba-site-bar .ba-site-nav a[aria-current="page"]{color:#0b938d;border-bottom:2px solid #0b938d}
        #ba-site-bar .ba-site-user{font-size:12px;color:#506573}
        @media(max-width:720px){#ba-site-bar .ba-site-inner{gap:8px;min-height:60px}#ba-site-bar .ba-site-brand{width:100%}#ba-site-bar .ba-site-nav{gap:8px}#ba-site-bar a{padding:5px 3px}}
        </style>';
    $bar = $css.'<nav id="ba-site-bar" aria-label="Bowling Athletes website navigatie">'
        .'<div class="ba-site-inner"><a class="ba-site-brand" href="'.$base.'">BOWLING <strong>ATHLETES 2.0</strong></a>'
        .'<div class="ba-site-nav">'.$items.'<a href="'.htmlspecialchars(rtrim((string)$mybb->settings['bburl'], '/'), ENT_QUOTES, 'UTF-8').'/" aria-current="page">Forum</a></div>'
        .$right.'</div></nav>';
    return preg_replace_callback('~(<body\b[^>]*>)~i', static function (array $matches) use ($bar): string {
        return $matches[1].$bar;
    }, $page, 1) ?? $page;
}
