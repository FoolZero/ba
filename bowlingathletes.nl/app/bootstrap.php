<?php
declare(strict_types=1);

// Applicatiecode staat buiten de publieke website-map bowlingathletes.nl/.
// Het configuratiebestand staat naast de site in ../config/basite_config.php.
function env_value(string $key, string $fallback = ''): string
{
    static $config = null;
    if ($config === null) {
		$path = dirname(__DIR__, 2) . '/config/basite_config.php';
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('Het configuratiebestand ontbreekt of is niet leesbaar.');
        }
        $loaded = require $path;
        if (!is_array($loaded)) {
            throw new RuntimeException('Het configuratiebestand moet een array teruggeven.');
        }
        $config = $loaded;
    }
    $fromEnv = getenv($key);
    if ($fromEnv !== false) return $fromEnv;
    return isset($config[$key]) ? (string) $config[$key] : $fallback;
}

function db(): PDO
{
    static $connection = null;
    if ($connection === null) {
        $connection = new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', env_value('DB_HOST', '127.0.0.1'), (int)env_value('DB_PORT', '3306'), env_value('DB_NAME', 'db_baf')),
            env_value('DB_USER'), env_value('DB_PASSWORD'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
        );
    }
    return $connection;
}

function site_url(string $path = 'index.php'): string
{
    $base = rtrim(env_value('APP_BASE_PATH'), '/');
    return $base . '/' . ltrim($path, '/');
}
function absolute_url(string $path): string { return rtrim(env_value('APP_URL', 'https://bowlingathletes.nl'), '/') . site_url($path); }
function h(?string $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function go(string $path): never { header('Location: ' . site_url($path), true, 303); exit; }
function csrf_token(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="'.h(csrf_token()).'">'; }
function verify_csrf(): void
{
    if (!isset($_POST['csrf']) || !is_string($_POST['csrf']) || !hash_equals(csrf_token(), $_POST['csrf'])) {
        http_response_code(419);
        throw new RuntimeException('Sessie verlopen. Vernieuw de pagina en probeer opnieuw.');
    }
}
function flash(string $message, string $type = 'success'): void { $_SESSION['flash'] = ['message' => $message, 'type' => $type]; }
function take_flash(): ?array { $m = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $m; }
function require_post(): void { if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('Methode niet toegestaan.'); } }
function safe_next(?string $next): string
{
    if ($next !== null && preg_match('/^index\.php\?page=(dashboard|editor|news)(?:&[A-Za-z0-9=_-]+)*$/', $next)) return $next;
    return 'index.php';
}
function trim_text(string $value, int $max): string { return mb_substr(trim($value), 0, $max, 'UTF-8'); }
function valid_source(string $value): bool { return $value === '' || (strlen($value) <= 500 && filter_var($value, FILTER_VALIDATE_URL) && parse_url($value, PHP_URL_SCHEME) === 'https'); }

// Host via HTTPS: secure cookies worden uitsluitend via HTTPS meegestuurd.
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.cookie_httponly', '1');
session_name('ba_site_session');
session_set_cookie_params(['lifetime' => 0, 'path' => env_value('APP_BASE_PATH') ?: '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
session_start();
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: DENY');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header('Content-Security-Policy: default-src \'self\'; img-src \'self\' https: data:; style-src \'self\'; script-src \'self\'; form-action \'self\'; base-uri \'self\'; frame-ancestors \'none\'');
require_once __DIR__.'/auth.php';
require_once __DIR__.'/forum.php';
require_once __DIR__.'/articles.php';
require_once __DIR__.'/views.php';
