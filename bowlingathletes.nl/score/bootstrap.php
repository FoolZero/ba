<?php
declare(strict_types=1);
error_reporting(E_ALL);
date_default_timezone_set('Europe/Amsterdam');
$forum = dirname(__DIR__) . '/forum';
if (!is_file($forum . '/global.php')) {
    http_response_code(503);
    exit('Het Bowling Athletes Forum (MyBB) is nog niet geïnstalleerd.');
}
if (!defined('IN_MYBB')) define('IN_MYBB', 1);
if (!defined('THIS_SCRIPT')) define('THIS_SCRIPT', 'score/index.php');
$previousDirectory = getcwd();
chdir($forum);
require_once $forum . '/global.php';
chdir($previousDirectory);
require_once __DIR__ . '/analytics.php';
require_once __DIR__ . '/repository.php';
$configFile = dirname(__DIR__, 2) . '/config/ba20_scores_config.php';
if (!is_file($configFile)) { http_response_code(503); exit('De scoremodule is nog niet geconfigureerd.'); }
$baConfig = require $configFile;
if (!is_array($baConfig)) throw new RuntimeException('Ongeldige scoreconfiguratie.');
function ba_db(): PDO
{
    global $baConfig;
    static $pdo;
    if (!$pdo) {
        $pdo = new PDO($baConfig['dsn'], $baConfig['user'], $baConfig['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}
function ba_user(): array
{
    global $mybb;
    $u = $mybb->user ?? [];
    return is_array($u) ? $u : [];
}
function ba_admin(): bool
{
    global $baConfig;
    return (int)(ba_user()['uid'] ?? 0) > 0 && in_array((int)(ba_user()['uid'] ?? 0), array_map('intval', $baConfig['admin_uids'] ?? []), true);
}
function ba_auth(): int
{
    $user = ba_user();
    if ((int)($user['uid'] ?? 0) < 1) {
        header('Location: ' . ba_url('forum/member.php?action=login'), true, 302);
        exit;
    }
    // MyBB standard banned group (7) and explicit account suspension; adjust for custom groups.
    if (in_array((int)($user['usergroup'] ?? 0), [1, 5, 7], true) || (int)($user['banned'] ?? 0) === 1) {
        http_response_code(403); exit('Deze account heeft geen toegang tot scores.');
    }
    return (int)$user['uid'];
}
function ba_e(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function ba_csrf(): string { global $mybb; return (string)($mybb->post_code ?? ''); }
function ba_check_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit('Methode niet toegestaan.'); }
    $token = $_POST['my_post_key'] ?? null;
    if (!is_string($token) || !hash_equals(ba_csrf(), $token) || $token === '') {
        http_response_code(403); exit('Ongeldige formulierbeveiliging.');
    }
}
function ba_base(): string
{
    static $base = null;
    if ($base === null) {
        $site = require dirname(__DIR__, 2) . '/config/basite_config.php';
        $base = rtrim((string)($site['APP_BASE_PATH'] ?? ''), '/');
    }
    return $base;
}
function ba_url(string $path = ''): string { return ba_base() . '/' . ltrim($path, '/'); }
function ba_redirect(string $path): never { header('Location: ' . ba_url($path), true, 303); exit; }
function ba_num(?float $value, int $decimals = 2): string { return $value === null ? '—' : number_format($value, $decimals, ',', '.'); }
function ba_season(): int
{
    $y = $_GET['season'] ?? ba_season_year(date('Y-m-d'));
    if (!is_numeric($y) || (int)$y < 2000 || (int)$y > 2100) return ba_season_year(date('Y-m-d'));
    return (int)$y;
}
function ba_username(int $uid): string
{
    global $db;
    if ($uid < 1) return 'Onbekend';
    $q = $db->simple_select('users', 'username', 'uid=' . $uid, ['limit' => 1]);
    $row = $db->fetch_array($q);
    return (string)($row['username'] ?? ('Bowler ' . $uid));
}
function ba_names(array $uids): array
{
    global $db;
    $ids = array_values(array_unique(array_filter(array_map('intval', $uids), fn($v) => $v > 0)));
    if (!$ids) return [];
    $q = $db->simple_select('users', 'uid,username', 'uid IN (' . implode(',', $ids) . ')');
    $names = [];
    while ($row = $db->fetch_array($q)) $names[(int)$row['uid']] = (string)$row['username'];
    return $names;
}
function ba_layout(string $title, string $active = ''): void
{
    $user = ba_user(); $logged = (int)($user['uid'] ?? 0) > 0;
    $nav = ['index.php' => 'Dashboard', 'nieuw.php' => 'Score invoeren', 'ranglijsten.php' => 'Ranglijsten', 'profiel.php' => 'Mijn profiel'];
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#0b1725"><title>' . ba_e($title) . ' | Bowling Athletes 2.0</title><link rel="stylesheet" href="' . ba_e(ba_url('score/assets/app.css')) . '"></head><body>';
    echo '<header class="site-header"><div class="wrap nav"><a class="brand" href="' . ba_e(ba_url()) . '">BOWLING <strong>ATHLETES <span>2.0</span></strong></a><a href="' . ba_e(ba_url()) . '">Home</a><a href="' . ba_e(ba_url('forum/')) . '">BAF Forum</a>';
    foreach ($nav as $url => $name) echo '<a class="' . ($active === $url ? 'active' : '') . '" href="' . ba_e(ba_url('score/' . $url)) . '">' . ba_e($name) . '</a>';
    if (ba_admin()) echo '<a href="' . ba_e(ba_url('score/beheer.php')) . '">Beheer</a>';
    echo $logged ? '<a class="member" href="' . ba_e(ba_url('score/profiel.php')) . '">● ' . ba_e($user['username']) . '</a>' : '<a href="' . ba_e(ba_url('forum/member.php?action=login')) . '">Inloggen</a>';
    echo '</div></header><main class="wrap">';
}
function ba_footer(): void
{
    echo '</main><footer class="site-footer"><div class="wrap">BOWLING ATHLETES 2.0 <span>THE NEXT FRAME · <a href="' . ba_e(ba_url('forum/')) . '">Community</a></span></div></footer></body></html>';
}
function ba_field(string $label, string $name, mixed $value = '', string $type = 'text', string $extra = ''): void
{
    echo '<label class="field">' . ba_e($label) . '<input type="' . ba_e($type) . '" name="' . ba_e($name) . '" value="' . ba_e($value) . '" ' . $extra . '></label>';
}
