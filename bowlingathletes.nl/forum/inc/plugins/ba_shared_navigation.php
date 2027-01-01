<?php
/**
 * Bowling Athletes 2.4 – central shared header for MyBB 1.8.41.
 * Copy this file to forum/inc/plugins/ba_shared_navigation.php and activate it.
 * No schema operations, no credential storage and no writes to MyBB tables.
 */
if (!defined('IN_MYBB')) { http_response_code(403); exit; }
function ba_shared_navigation_info(): array {
    return [
        'name'=>'Bowling Athletes – gedeelde navigatie',
        'description'=>'Toont dezelfde centrale header en rechtenmenu als de Bowling Athletes-site.',
        'website'=>'', 'author'=>'Bowling Athletes', 'authorsite'=>'',
        'version'=>'2.4', 'compatibility'=>'18*', 'codename'=>'ba_shared_navigation'
    ];
}
// MyBB calls global_start before evaluating the header template.
$plugins->add_hook('global_start', 'ba_shared_navigation_inject');
function ba_shared_navigation_inject(): void {
    global $mybb, $db, $ba_shared_header;
    $ba_shared_header='';
    try {
        // Layout assumption: site document root and /forum/ subdirectory.
        $websiteRoot=dirname(__DIR__, 3); // .../forum/inc/plugins -> website root
        $navFile=$websiteRoot.'/app/shared_navigation.php';
        $cssFile=$websiteRoot.'/assets/shared-header.css';
        $configFile=dirname($websiteRoot).'/config/config.php';
        if (!is_file($navFile) || !is_file($cssFile) || !is_file($configFile))
            throw new RuntimeException('Navigation, CSS or private config missing');
        $config=require $configFile;
        if (!is_array($config)) throw new RuntimeException('Invalid BA configuration');
        $forumPath=parse_url((string)($config['forum_url']??''), PHP_URL_PATH);
        $forumPath='/'.trim((string)$forumPath,'/').'/';
        $scriptPath=(string)($_SERVER['SCRIPT_NAME']??'');
        if ($forumPath==='//' || !str_starts_with($scriptPath, $forumPath))
            throw new RuntimeException('Forum must be directly under the configured site path');
        $subPath=substr($scriptPath, strlen($forumPath));
        $components=array_values(array_filter(explode('/',$subPath), 'strlen'));
        if (!$components || in_array('..',$components,true) || in_array('.',$components,true))
            throw new RuntimeException('Invalid MyBB script path');
        $depth=count($components)-1;
        if ($depth>20) throw new RuntimeException('Excessive forum nesting');
        require_once $navFile;
        $uid=(int)($mybb->user['uid']??0);
        $groups=array_merge([(int)($mybb->user['usergroup']??1)], array_map('intval',
            array_filter(explode(',',(string)($mybb->user['additionalgroups']??'')), 'strlen')));
        $role=($uid>0 && !array_intersect([1,5,7], $groups)) ? 'member':'guest';
        if ($role==='member') {
            // Mirror the existing BA site check: banned-table entries are never
            // granted member navigation, even if their cookie still exists.
            try {
                $banned=$db->simple_select('banned','uid','uid='.(int)$uid, ['limit'=>1]);
                if ($db->num_rows($banned)>0) $role='guest';
            } catch (Throwable $e) {
                error_log('BA shared navigation: MyBB banned check unavailable: '.$e->getMessage());
                $role='guest';
            }
        }
        if ($role==='member' && array_intersect([3,4,6],$groups)) $role='moderator';
        if ($role==='member' || $role==='moderator') {
            // Only BA's configured admin UID or a BA-granted admin role can manage BA.
            // MyBB's own moderator/admin status alone is not a BA permission.
            if ($uid===(int)($config['mybb_admin_uid']??0)) $role='admin';
            else {
                try {
                    $scoreDb=new PDO('mysql:host='.$config['db_host'].';port='.(int)$config['db_port']
                        .';dbname='.$config['db_name'].';charset=utf8mb4',
                        $config['db_user'],$config['db_pass'],[
                            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
                            PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
                            PDO::ATTR_EMULATE_PREPARES=>false,
                        ]);
                    $q=$scoreDb->prepare('SELECT role FROM ba_users WHERE mybb_uid=? LIMIT 1');
                    $q->execute([$uid]);
                    if ($q->fetchColumn()==='admin') $role='admin';
                } catch (Throwable $e) {
                    // Fail closed: no admin links when BA role cannot be verified.
                    error_log('BA shared navigation: BA role lookup unavailable: '.$e->getMessage());
                }
            }
        }
        $logoutKey=($role!=='guest' && is_string($mybb->user['logoutkey']??null))
            ? (string)$mybb->user['logoutkey'] : '';
        // Render the stylesheet link WITH the header so it isn't lost when
        // MyBB builds $headerinclude later in the page lifecycle.
        $sitePrefix=str_repeat('../',$depth+1);
        $cssHref=ba_nav_escape($sitePrefix.'assets/shared-header.css');
        $iconHref=ba_nav_escape($sitePrefix.'assets/favicon.svg');
        $pngHref=ba_nav_escape($sitePrefix.'assets/favicon-32.png');
        $ba_shared_header='<link rel="stylesheet" type="text/css" href="'.$cssHref.'?v='.filemtime($cssFile).'" />'
            .'<link rel="icon" href="'.$iconHref.'" type="image/svg+xml">'
            .'<link rel="icon" href="'.$pngHref.'" sizes="32x32" type="image/png">'
            .ba_nav_render('forum',$role,'forum',
                (string)($config['site_name']??'Bowling Athletes 2.0'),'', $logoutKey, $depth);
    } catch (Throwable $e) {
        // No forged identities, no MyBB schema modifications, no broken page.
        error_log('BA shared navigation unavailable: '.$e->getMessage());
        $ba_shared_header='';
    }
}
