<?php
declare(strict_types=1);
/**
 * MyBB is the ONLY authentication system. This module reads existing MyBB
 * cookies and tables; it NEVER writes to MyBB or changes its database schema.
 * ba_users holds score/profile FK IDs, NOT a second set of credentials.
 */
function forum_db(): PDO {
    global $config;
    static $db = null;
    if ($db instanceof PDO) return $db;
    $db = new PDO('mysql:host='.$config['mybb_db_host'].';port='.(int)$config['mybb_db_port'].';dbname='.$config['mybb_db_name'].';charset=utf8mb4',
        $config['mybb_db_user'], $config['mybb_db_pass'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
    return $db;
}
function forum_table(string $table): string {
    global $config;
    $prefix = (string)($config['mybb_table_prefix'] ?? 'mybb_');
    if (!preg_match('/^[A-Za-z0-9_]{0,48}$/D', $prefix)) throw new RuntimeException('Ongeldige MyBB-tabelprefix.');
    if (!in_array($table, ['settings','users','banned'], true)) throw new LogicException('Niet-toegestane MyBB-tabel.');
    return '`'.$prefix.$table.'`';
}
function forum_cookie_settings(): array {
    static $settings = null;
    if ($settings !== null) return $settings;
    $settings=['cookieprefix'=>'','cookiepath'=>'/','cookiedomain'=>''];
    $query=forum_db()->query('SELECT name,value FROM '.forum_table('settings')." WHERE name IN ('cookieprefix','cookiepath','cookiedomain')");
    $found=[];
    foreach ($query->fetchAll() as $row) { $settings[$row['name']]=(string)$row['value']; $found[$row['name']]=true; }
    if (!isset($found['cookieprefix'],$found['cookiepath'],$found['cookiedomain'])) throw new RuntimeException('MyBB-cookie-instellingen ontbreken.');
    return $settings;
}
function forum_cookie_options(): array {
    global $config;
    $s=forum_cookie_settings();
    // A local installation can share a cookie scoped to /ba/bowlingathletes.nl/.
    // It must cover BOTH the public site and the actual forum path, however.
    $path=$s['cookiepath'];
    if ($path==='' || $path[0]!=='/' || preg_match('~[?#\\\\\x00-\x1f]|(^|/)\.\.?(/|$)|//~', $path))
        throw new RuntimeException('Ongeldig MyBB Cookie Path.');
    $scope=rtrim($path,'/');
    $covers=static fn(string $target): bool => $scope==='' || $target===$scope || str_starts_with($target,$scope.'/');
    $sitePath=str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/index.php')));
    $sitePath=$sitePath==='.' ? '/' : $sitePath.'/';
    $forumPath=(string)(parse_url((string)($config['forum_url'] ?? ''),PHP_URL_PATH) ?: '/');
    if (!$covers($sitePath) || !$covers($forumPath))
        throw new RuntimeException('MyBB Cookie Path bereikt niet zowel de website als het forum.');
    $site=strtolower((string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));
    $site=preg_replace('/:\d+$/', '', $site);
    $forum=strtolower((string)parse_url((string)($config['forum_url'] ?? ''),PHP_URL_HOST));
    if (!$forum || !$site) throw new RuntimeException('Forum-URL of sitehost ontbreekt.');
    $domain=strtolower(ltrim(trim($s['cookiedomain']), '.'));
    // A host-only cookie is shareable only if forum and website use the same host.
    if (($domain==='' && $site!==$forum) ||
        ($domain!=='' && (($site!==$domain && !str_ends_with($site,'.'.$domain)) ||
                           ($forum!==$domain && !str_ends_with($forum,'.'.$domain)))))
        throw new RuntimeException('MyBB Cookie Domain bereikt de website en het forum niet.');
    $https=(!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off');
    $local=in_array($site,['localhost','127.0.0.1','[::1]'],true);
    if (!$https && !$local) throw new RuntimeException('HTTPS is vereist voor gedeelde MyBB-login.');
    return ['expires'=>time()-3600,'path'=>$path,'domain'=>$s['cookiedomain'],
        'secure'=>$https,'httponly'=>true,'samesite'=>'Lax'];
}
function forum_cookie_name(): string {
    $prefix=forum_cookie_settings()['cookieprefix'];
    if (!preg_match('/^[A-Za-z0-9_-]{0,48}$/D',$prefix)) throw new RuntimeException('Ongeldige MyBB-cookieprefix.');
    return $prefix.'mybbuser';
}
function forum_identity(): ?array {
    forum_cookie_options(); // Fail closed on incompatible site/cookie configuration.
    $cookie=$_COOKIE[forum_cookie_name()] ?? null;
    if (!is_string($cookie) || !preg_match('/^([1-9][0-9]*)_([A-Za-z0-9]{1,128})$/D',$cookie,$m)) return null;
    $q=forum_db()->prepare('SELECT uid,username,usergroup,additionalgroups,loginkey FROM '.forum_table('users').' WHERE uid=? LIMIT 1');
    $q->execute([$m[1]]);
    $user=$q->fetch();
    if (!$user || !$user['loginkey'] || !hash_equals((string)$user['loginkey'],$m[2])) return null;
    $groups=[(int)$user['usergroup']];
    foreach (explode(',',(string)$user['additionalgroups']) as $group) if (ctype_digit(trim($group))) $groups[]=(int)$group;
    if (array_intersect([1,5,7],$groups)) return null; // guest, not activated, banned
    $b=forum_db()->prepare('SELECT 1 FROM '.forum_table('banned').' WHERE uid=? LIMIT 1');
    $b->execute([$user['uid']]);
    if ($b->fetchColumn()) return null;
    // MyBB standard moderator/super moderator/administrator groups: 6, 3, 4.
    // This grants catalog menu visibility only; BA admin rights stay separate.
    return ['uid'=>(int)$user['uid'],'username'=>(string)$user['username'],
        'mybb_moderator'=>(bool)array_intersect([3,4,6],$groups)];
}
function current_user(): ?array {
    global $config;
    static $loaded=false, $result=null;
    if ($loaded) return $result;
    $loaded=true;
    try { $identity=forum_identity(); }
    catch (Throwable $e) {
        error_log('Bowling Athletes MyBB-login: '.$e->getMessage());
        http_response_code(503);
        exit('MyBB-login tijdelijk niet beschikbaar of onjuist geconfigureerd.');
    }
    if (!$identity) return null;
    $uid=$identity['uid'];
    $row=one('SELECT * FROM ba_users WHERE mybb_uid=?',[$uid]);
    $display=mb_substr($identity['username'],0,55).' #'.$uid;
    if (!$row) {
        // Unique deterministic placeholders: no MyBB email/password stored here.
        stmt("INSERT INTO ba_users (username,email,mybb_uid,role) VALUES (?,?,?,'user') ON DUPLICATE KEY UPDATE id=id",
            [$display,'mybb-'.$uid.'@invalid.local',$uid]);
        $row=one('SELECT * FROM ba_users WHERE mybb_uid=?',[$uid]);
        if (!$row) throw new RuntimeException('Forumaccount kan niet aan het scoreprofiel worden gekoppeld.');
    }
    if ($row['username']!==$display) {
        stmt('UPDATE ba_users SET username=? WHERE id=?',[$display,$row['id']]);
        $row['username']=$display;
    }
    // Admin permission is explicitly configured or granted in BA; never inferred
    // from a browser cookie or username. Manual BA grants remain intact.
    if ($uid === (int)($config['mybb_admin_uid'] ?? 0)) $row['role']='admin';
    $row['mybb_moderator']=$identity['mybb_moderator'];
    return $result=$row;
}
function logout(): void {
    // Clearing the shared MyBB cookie also signs out of the forum on this browser.
    $name=forum_cookie_name();
    if (!setcookie($name,'',forum_cookie_options())) throw new RuntimeException('Uitloggen is mislukt.');
    unset($_COOKIE[$name]);
    $_SESSION=[];
    session_regenerate_id(true);
}
