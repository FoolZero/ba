<?php
declare(strict_types=1);
$base=__DIR__;
$configDir=dirname($base).'/config';
$configFile=$configDir.'/config.php';
if(is_file($configFile)){http_response_code(403);exit('Installatie is al voltooid. Verwijder install.php van de server.');}
ini_set('display_errors','0');
ini_set('session.cookie_httponly','1');
ini_set('session.use_strict_mode','1');
if(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')ini_set('session.cookie_secure','1');
session_start();
$token=$_SESSION['install_csrf']??=bin2hex(random_bytes(32));
$error='';$missing=[];
foreach(['pdo_mysql','mbstring','json'] as $ext) if(!extension_loaded($ext))$missing[]=$ext;
if(version_compare(PHP_VERSION,'8.2.0','<'))$missing[]='PHP 8.2+';
if(!is_dir($configDir)||!is_writable($configDir))$missing[]='schrijfbare map ../config/ naast bowlingathletes.nl/';
if($_SERVER['REQUEST_METHOD']==='POST'){
 try {
  if($missing)throw new RuntimeException('Systeemvereisten ontbreken: '.implode(', ',$missing));
  if(!hash_equals($token,(string)($_POST['csrf']??'')))throw new RuntimeException('Ongeldig beveiligingstoken.');
  $host=trim((string)($_POST['db_host']??''));$port=(int)($_POST['db_port']??3306);$name=trim((string)($_POST['db_name']??''));
  $dbuser=(string)($_POST['db_user']??'');$dbpass=(string)($_POST['db_pass']??'');
  $site=trim((string)($_POST['site_name']??''));
  $forumUrl=rtrim(trim((string)($_POST['forum_url']??'')),'/').'/';
  $forumHost=trim((string)($_POST['mybb_db_host']??''));
  $forumPort=(int)($_POST['mybb_db_port']??3306);
  $forumName=trim((string)($_POST['mybb_db_name']??''));
  $forumUser=(string)($_POST['mybb_db_user']??'');
  $forumPass=(string)($_POST['mybb_db_pass']??'');
  $forumPrefix=trim((string)($_POST['mybb_table_prefix']??'mybb_'));
  $adminUid=(int)($_POST['mybb_admin_uid']??0);
  if(!preg_match('/^[a-zA-Z0-9_.-]{1,128}$/',$host)||$port<1||$port>65535||!preg_match('/^[a-zA-Z0-9_]{1,64}$/',$name)||$dbuser==='')throw new RuntimeException('Controleer databasehost, -poort, -naam en -gebruiker.');
  if(mb_strlen($site)<2||mb_strlen($site)>100)throw new RuntimeException('Sitenaam is ongeldig.');
  if(!preg_match('/^[a-zA-Z0-9_.-]{1,128}$/',$forumHost)||$forumPort<1||$forumPort>65535||!preg_match('/^[a-zA-Z0-9_]{1,64}$/',$forumName)||$forumUser===''
    ||!preg_match('/^[A-Za-z0-9_]{0,48}$/D',$forumPrefix)||$adminUid<1)
    throw new RuntimeException('Controleer de MyBB-databasegegevens, tabelprefix en beheerders-UID.');
  if(!filter_var($forumUrl,FILTER_VALIDATE_URL)||!parse_url($forumUrl,PHP_URL_HOST)||
      !(parse_url($forumUrl,PHP_URL_SCHEME)==='https'||
       (parse_url($forumUrl,PHP_URL_SCHEME)==='http' && in_array(parse_url($forumUrl,PHP_URL_HOST),['localhost','127.0.0.1'],true))))
    throw new RuntimeException('De forum-URL moet HTTPS gebruiken (alleen http://localhost is toegestaan voor lokaal testen).');
  // Read-only check: never create, alter or update existing MyBB objects.
  $forumDb=new PDO('mysql:host='.$forumHost.';port='.$forumPort.';dbname='.$forumName.';charset=utf8mb4',$forumUser,$forumPass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
  foreach (['settings','users','banned'] as $suffix) $forumDb->query('SELECT 1 FROM `'.$forumPrefix.$suffix.'` LIMIT 1');
  $check=$forumDb->prepare('SELECT uid FROM `'.$forumPrefix.'users` WHERE uid=?');
  $check->execute([$adminUid]);
  if(!$check->fetchColumn())throw new RuntimeException('De MyBB-beheerders-UID bestaat niet.');
  $db=new PDO('mysql:host='.$host.';port='.$port.';dbname='.$name.';charset=utf8mb4',$dbuser,$dbpass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
  // Refuse to touch an existing database: this wizard is only for a brand-new site.
  if((int)$db->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchColumn()!==0)throw new RuntimeException('Deze database is niet leeg. Maak voor installatie een nieuwe lege database aan.');
  $schemaFile=$base.'/app/schema.sql';
  if(!is_readable($schemaFile))throw new RuntimeException('Databaseschema ontbreekt: app/schema.sql. Upload eerst het volledige pakket.');
  foreach(['centers.csv','patterns.csv'] as $seedFile)
    if(!is_readable($base.'/app/seeds/'.$seedFile))throw new RuntimeException('Startgegevens ontbreken: app/seeds/'.$seedFile);
  $schema=file_get_contents($schemaFile);
  if(!$schema)throw new RuntimeException('Databaseschema is leeg.');
  // Static trusted statements from this package; no user-provided SQL.
  foreach(explode(';',$schema) as $sql){$sql=trim($sql);if($sql!=='')$db->exec($sql);}
  foreach(['ba_users','ba_sessions','ba_games','ba_centers','ba_patterns','ba_activities','ba_seasons','ba_settings','ba_articles','ba_links'] as $table) {
    $db->query('SELECT 1 FROM '.$table.' LIMIT 1');
  }
  // No BA password or local administrator: users are linked by existing MyBB UID at first login.
  require_once $base.'/app/catalog.php'; seed_catalog($db); require_once $base.'/app/content.php'; seed_content($db);
  $defaults=[['Seizoen 2026-2027','2026-07-01','2027-06-30']];
  $q=$db->prepare('INSERT IGNORE INTO ba_seasons (name,start_date,end_date) VALUES (?,?,?)');foreach($defaults as $row)$q->execute($row);
  $settings=['db_host'=>$host,'db_port'=>$port,'db_name'=>$name,'db_user'=>$dbuser,'db_pass'=>$dbpass,'site_name'=>$site,'mybb_db_host'=>$forumHost,'mybb_db_port'=>$forumPort,'mybb_db_name'=>$forumName,'mybb_db_user'=>$forumUser,'mybb_db_pass'=>$forumPass,'mybb_table_prefix'=>$forumPrefix,'mybb_admin_uid'=>$adminUid,'forum_url'=>$forumUrl];
  $content='<?php' . "\nreturn " . var_export($settings,true) . ";\n";
  $tmp=$configFile.'.'.bin2hex(random_bytes(6)).'.tmp';
  if(file_put_contents($tmp,$content,LOCK_EX)===false)throw new RuntimeException('Configuratie kan niet worden opgeslagen.');
  chmod($tmp,0600);
  if(!rename($tmp,$configFile))throw new RuntimeException('Configuratie kan niet definitief worden opgeslagen.');
  session_regenerate_id(true);unset($_SESSION['install_csrf']);
  header('Location: index.php?p=login&installed=1',true,303);exit;
 }catch(Throwable $e){$error=$e instanceof PDOException?'Databasefout. Controleer de databaseverbinding, lege database en rechten.':$e->getMessage();}
}
function esc(string $s):string{return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
?><!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Bowling Athletes installeren</title><link rel="stylesheet" href="assets/style.css"></head><body><main class="wrap"><h1>🎳 Bowling Athletes – installatie</h1><p>Eenmalige installatie op een lege MySQL/MariaDB-database. De installer maakt alleen score- en contenttabellen aan. Inloggen en registratie verlopen uitsluitend via je bestaande MyBB-forum.</p>
<?php if($missing):?><div class="notice">Niet beschikbaar: <?=esc(implode(', ',$missing))?>. Verhelp dit vóór installatie.</div><?php endif;?>
<?php if($error):?><div class="notice"><?=esc($error)?></div><?php endif;?>
<form method="post" class="panel narrow"><input type="hidden" name="csrf" value="<?=esc($token)?>"><h2>Database</h2>
<label>Databasehost<input required name="db_host" value="localhost"></label><label>Poort<input required type="number" min="1" max="65535" name="db_port" value="3306"></label><label>Naam van lege database<input required name="db_name" placeholder="bowlingathletes"></label><label>Databasegebruiker<input required name="db_user"></label><label>Databasewachtwoord<input name="db_pass" type="password" autocomplete="off"></label>
<h2>Website en bestaand MyBB-account</h2><label>Websitenaam<input required name="site_name" value="Bowling Athletes 2.0"></label>
<p>Vul een <strong>bestaande MyBB-database</strong> in. Het MyBB-account blijft de enige login. Gebruik voor de MyBB-database een gebruiker met uitsluitend SELECT-rechten.</p>
<label>MyBB forum-URL (HTTPS; localhost mag HTTP)<input required type="url" name="forum_url" placeholder="https://forum.bowlingathletes.nl/"></label>
<label>MyBB databasehost<input required name="mybb_db_host" value="localhost"></label>
<label>MyBB poort<input required type="number" min="1" max="65535" name="mybb_db_port" value="3306"></label>
<label>MyBB databasenaam<input required name="mybb_db_name"></label>
<label>MyBB databasegebruiker (alleen SELECT)<input required name="mybb_db_user"></label>
<label>MyBB databasewachtwoord<input name="mybb_db_pass" type="password" autocomplete="off"></label>
<label>MyBB tabelprefix<input name="mybb_table_prefix" value="mybb_" required></label>
<label>Numerieke UID van bestaande MyBB-beheerder<input required type="number" name="mybb_admin_uid" min="1"></label>
<button <?= $missing?'disabled':''?>>Website installeren</button></form><p>Na succesvolle installatie: verwijder <code>bowlingathletes.nl/install.php</code> van je hosting.</p></main></body></html>
