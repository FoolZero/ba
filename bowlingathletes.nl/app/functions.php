<?php
declare(strict_types=1);
function h(?string $value): string { return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function base_url(): string {
    // SCRIPT_NAME reflects the actual subdirectory on localhost and the document root on production.
    $script = (string)($_SERVER['SCRIPT_NAME'] ?? '/index.php');
    $dir = str_replace('\\', '/', dirname($script));
    return $dir === '/' || $dir === '.' ? '/' : rtrim($dir, '/') . '/';
}
function asset_url(string $file): string {
    // Only trusted, hard-coded asset filenames may be passed to this helper.
    $path = dirname(__DIR__) . '/assets/' . $file;
    return base_url() . 'assets/' . $file . (is_file($path) ? '?v=' . filemtime($path) : '');
}
function url(string $page = 'home', array $args = []): string { return base_url() . 'index.php?' . http_build_query(['p'=>$page] + $args); }
function go(string $page = 'home', array $args = []): never { header('Location: ' . url($page, $args), true, 303); exit; }
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . h(csrf()) . '">'; }
function verify_csrf(): void {
    if (!isset($_POST['csrf']) || !is_string($_POST['csrf']) || !hash_equals(csrf(), $_POST['csrf'])) { http_response_code(403); exit('Ongeldig beveiligingstoken. Herlaad de pagina.'); }
}
function flash(string $message): void { $_SESSION['flash'] = $message; }
function take_flash(): string { $message = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']); return $message; }
function stmt(string $sql, array $params = []): PDOStatement { global $scoreDb; $q=$scoreDb->prepare($sql); $q->execute($params); return $q; }
function one(string $sql, array $params=[]): ?array { $r=stmt($sql,$params)->fetch(); return $r ?: null; }
function all(string $sql, array $params=[]): array { return stmt($sql,$params)->fetchAll(); }
function require_user(): array { $u=current_user(); if (!$u) go('login'); return $u; }
function admin_only(): array { $u=require_user(); if ($u['role']!=='admin') { http_response_code(403); exit('Geen toegang.'); } return $u; }
function assert_date(string $value): string { $d=DateTimeImmutable::createFromFormat('!Y-m-d',$value); if (!$d || $d->format('Y-m-d') !== $value) throw new InvalidArgumentException('Ongeldige datum.'); return $value; }
function select_id(string $table, mixed $raw): ?int {
    if ($raw === null || $raw === '') return null;
    if (!is_scalar($raw) || !ctype_digit((string)$raw) || (int)$raw < 1) throw new InvalidArgumentException('Ongeldige selectie.');
    $id=(int)$raw;
    if (!in_array($table,['ba_centers','ba_seasons','ba_competitions','ba_balls','ba_patterns','ba_activities'],true)) throw new LogicException('Ongeldige tabel.');
    if (!one('SELECT id FROM '.$table.' WHERE id=?',[$id])) throw new InvalidArgumentException('Geselecteerd item bestaat niet.');
    return $id;
}
function layout_start(string $title): void {
    global $config, $page;
    $u=current_user(); $flash=take_flash();
    $site=(string)($config['site_name'] ?? 'Bowling Athletes 2.0');
    $role=$u ? ($u['role']==='admin' ? 'admin' : (!empty($u['mybb_moderator']) ? 'moderator' : 'member')) : 'guest';
    echo '<!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.h($title).' · '.h($site).'</title><link rel="icon" href="'.h(asset_url('favicon.svg')).'" type="image/svg+xml"><link rel="icon" href="'.h(asset_url('favicon-32.png')).'" sizes="32x32" type="image/png"><link rel="apple-touch-icon" href="'.h(asset_url('apple-touch-icon.png')).'"><meta name="theme-color" content="#111e32"><link rel="manifest" href="'.h(asset_url('site.webmanifest')).'"><link rel="stylesheet" href="'.h(asset_url('style.css')).'"><link rel="stylesheet" href="'.h(asset_url('shared-header.css')).'"></head><body>';
    echo ba_nav_render('site', $role, (string)($page ?? 'home'), $site, csrf_field());
    echo '<main class="wrap"><h1>'.h($title).'</h1>';
    if ($flash) echo '<div class="notice">'.h($flash).'</div>';
}
function layout_end(): void { echo '</main><footer><div class="wrap">Bowling Athletes · Je bepaalt welke scores openbaar zijn · <a href="'.url('privacy').'">Privacy</a></div></footer></body></html>'; }
function number(float|int|null $n, int $precision=2): string { return $n === null ? '–' : number_format((float)$n,$precision,',','.'); }
