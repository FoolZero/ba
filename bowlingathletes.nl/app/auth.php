<?php
declare(strict_types=1);

/**
 * MyBB 1.8 is the identity provider. This application NEVER creates or
 * updates MyBB accounts, passwords, login keys, settings or schema objects.
 * MyBB owns login, registration, password resets and activation.
 */
function mybb_cookie_settings(): array
{
    static $settings = null;
    if ($settings !== null) return $settings;
    $query = db()->query("SELECT name,value FROM mybb_settings WHERE name IN ('cookieprefix','cookiepath','cookiedomain')");
    $settings = ['cookieprefix' => '', 'cookiepath' => '', 'cookiedomain' => ''];
    foreach ($query->fetchAll() as $row) $settings[$row['name']] = (string)$row['value'];
    return $settings;
}

function mybb_cookie_name(): string
{
    $prefix = mybb_cookie_settings()['cookieprefix'];
    if (!preg_match('/^[A-Za-z0-9_-]{0,48}$/D', $prefix)) throw new RuntimeException('Ongeldige MyBB-cookieprefix.');
    return $prefix.'mybbuser';
}

/** Shared cookie requirements, matching the settings MyBB itself uses. */
function mybb_shared_cookie_options(): array
{
    $settings = mybb_cookie_settings();
    $base = rtrim(env_value('APP_BASE_PATH'), '/');
    $expected = ($base === '' ? '/' : $base . '/');
    $cookiePath = '/' . trim($settings['cookiepath'], '/') . (trim($settings['cookiepath'], '/') === '' ? '' : '/');
    if ($cookiePath !== '/' && $cookiePath !== $expected) {
        throw new RuntimeException('MyBB Cookie Path moet / of ' . $expected . ' zijn om site, forum en scores te delen.');
    }
    $siteHost = strtolower((string)parse_url(env_value('APP_URL', 'https://bowlingathletes.nl'), PHP_URL_HOST));
    $forumHost = strtolower((string)(parse_url(forum_url(), PHP_URL_HOST) ?: $siteHost));
    $domain = strtolower(ltrim(trim($settings['cookiedomain']), '.'));
    if ($siteHost === '' || $forumHost === '') throw new RuntimeException('Controleer APP_URL en FORUM_URL.');
    if ($forumHost !== $siteHost && $domain === '') {
        throw new RuntimeException('De MyBB-cookie moet op het gedeelde domein ingesteld zijn voor een forumsubdomein.');
    }
    if ($domain !== '' && $siteHost !== $domain && !str_ends_with($siteHost, '.'.$domain)) {
        throw new RuntimeException('Het MyBB-cookie-domein komt niet overeen met het websitedomein.');
    }
    $sharedDomain = $domain ?: $siteHost;
    if ($forumHost !== $sharedDomain && !str_ends_with($forumHost, '.'.$sharedDomain)) {
        throw new RuntimeException('Website en forum moeten dezelfde cookie kunnen gebruiken.');
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    // Uitsluitend lokaal mag HTTP worden gebruikt. Externe servers vereisen HTTPS.
    if (!$https && $siteHost !== 'localhost' && $siteHost !== '127.0.0.1') {
        throw new RuntimeException('Gedeeld uitloggen vereist HTTPS op de website.');
    }
    return ['path' => $cookiePath, 'domain' => $settings['cookiedomain'] ?: '', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax'];
}

/**
 * The cookie carries <uid>_<loginkey>; the UID alone is not authentication.
 * Validate the key against MyBB on EVERY request (no persistent site login).
 */
function mybb_cookie_identity(): ?array
{
    $name = mybb_cookie_name();
    $value = $_COOKIE[$name] ?? null;
    if (!is_string($value) || !preg_match('/^([1-9][0-9]*)_([A-Za-z0-9]{1,50})$/D', $value, $match)) return null;
    $q = db()->prepare('SELECT uid,username,email,usergroup,additionalgroups,displaygroup,loginlockoutexpiry,loginkey FROM mybb_users WHERE uid = ? LIMIT 1');
    $q->execute([(int)$match[1]]);
    $record = $q->fetch();
    if (!$record || (string)$record['loginkey'] === '' || !hash_equals((string)$record['loginkey'], $match[2])) return null;
    if ((int)$record['loginlockoutexpiry'] > time() || !account_active($record)) return null;
    unset($record['loginkey']);
    return $record;
}

function current_user(): ?array
{
    try {
        return mybb_cookie_identity();
    } catch (Throwable $e) {
        error_log('BA MyBB identity lookup: '.$e->getMessage());
        return null;
    }
}

function groups(array $user): array
{
    $groups = [(int)$user['usergroup']];
    foreach (explode(',', (string)$user['additionalgroups']) as $group) if (ctype_digit(trim($group))) $groups[] = (int)trim($group);
    return array_unique($groups);
}
function account_active(array $user): bool
{
    if (array_intersect([1, 5, 7], groups($user))) return false;
    $stmt = db()->prepare('SELECT COUNT(*) FROM mybb_banned WHERE uid = ?');
    $stmt->execute([(int)$user['uid']]);
    return !(bool)$stmt->fetchColumn();
}
function can_write_blog(?array $user): bool
{
    if (!$user || !account_active($user)) return false;
    $groups = groups($user);
    if (array_intersect([3, 4, 6], $groups)) return true;
    $placeholders = implode(',', array_fill(0, count($groups), '?'));
    $query = db()->prepare("SELECT COUNT(*) FROM mybb_moderators WHERE (isgroup = 0 AND id = ?) OR (isgroup = 1 AND id IN ($placeholders))");
    $query->execute(array_merge([(int)$user['uid']], $groups));
    return (bool)$query->fetchColumn();
}
function is_admin(?array $user): bool { return $user !== null && account_active($user) && in_array(4, groups($user), true); }
function require_editor(): array
{
    $user = current_user();
    if (!$user) go('index.php?page=login');
    if (!can_write_blog($user)) { http_response_code(403); throw new RuntimeException('Je hebt geen rechten om blogartikelen te beheren.'); }
    return $user;
}

/** Log out both website and forum by expiring their shared MyBB login cookie. */
function logout(): void
{
    $name = mybb_cookie_name();
    $options = mybb_shared_cookie_options();
    // MyBB created the cookie; this site merely expires it. Never rotate a
    // loginkey and never update a MyBB row, including other device sessions.
    if (!setcookie($name, '', $options + ['expires' => time() - 3600])) {
        throw new RuntimeException('Uitloggen is niet gelukt: de cookie kon niet worden verwijderd.');
    }
    unset($_COOKIE[$name]);
    $_SESSION = [];
    session_regenerate_id(true);
}
