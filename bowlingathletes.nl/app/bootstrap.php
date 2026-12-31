<?php
declare(strict_types=1);
$baseDir = dirname(__DIR__);
$configPath = dirname($baseDir) . '/config/config.php';
if (!is_file($configPath)) {
    header('Location: install.php'); exit;
}
$config = require $configPath;
if (!is_array($config)) { http_response_code(500); exit('Configuratiefout.'); }
foreach (['db_host','db_port','db_name','db_user','db_pass','mybb_db_host','mybb_db_port','mybb_db_name','mybb_db_user','mybb_db_pass','mybb_table_prefix','forum_url'] as $key) {
    if (!array_key_exists($key, $config)) {
        error_log('Bowling Athletes: verplichte database-instelling ontbreekt: ' . $key);
        http_response_code(503);
        exit('Databaseconfiguratie is onvolledig. Controleer ../config/config.php.');
    }
}
ini_set('display_errors', '0');
ini_set('log_errors', '1');
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ini_set('session.cookie_secure', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.use_strict_mode', '1');
ini_set('session.cookie_samesite', 'Lax');
session_name('ba_score_session');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
try {
    $scoreDb = new PDO('mysql:host=' . $config['db_host'] . ';port=' . (int)$config['db_port'] . ';dbname=' . $config['db_name'] . ';charset=utf8mb4',
        $config['db_user'], $config['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
} catch (PDOException $e) { http_response_code(503); exit('Database tijdelijk niet beschikbaar.'); }
// MyBB identity is verified with read-only SQL against the existing database.
// Do not include global.php: it may change forum/session state outside MyBB.
require_once $baseDir . '/app/bowling.php';
require_once $baseDir . '/app/functions.php';
require_once $baseDir . '/app/auth.php';
require_once $baseDir . '/app/shared_navigation.php';

require_once $baseDir . '/app/catalog.php';
require_once $baseDir . '/app/analytics.php';
require_once $baseDir . '/app/catalog_actions.php';
require_once $baseDir . '/app/catalog_views.php';

require_once $baseDir . '/app/content.php';
