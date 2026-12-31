<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
$page = (string)($_GET['p'] ?? 'home');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $returnPage = match ($page) {
        'center_save', 'pattern_save' => 'catalog',
        'catalog_delete' => 'admin_catalog',
        'activity_save', 'activity_delete', 'ratio_save' => 'admin',
        'article_save', 'article_delete', 'link_save', 'link_delete' => 'admin_content',
        default => $page,
    };
    try {
        actions($page);
    } catch (InvalidArgumentException $e) {
        flash('Controleer de invoer: ' . $e->getMessage());
        go($returnPage, isset($_GET['id']) ? ['id' => (int)$_GET['id']] : []);
    } catch (PDOException $e) {
        error_log('Bowling Athletes databasefout bij actie ' . $page . ': ' . $e->getMessage());
        flash($e->getCode()==='23000' ? 'Deze combinatie bestaat al.' : 'Opslaan is mislukt. Raadpleeg de serverlogs.');
        go($returnPage);
    }
}
function actions(string $page): void {
    global $scoreDb,$config;
    if (in_array($page,['article_save','article_delete','link_save','link_delete'],true)) { content_action($page); return; }
    if (in_array($page,['center_save','pattern_save','catalog_delete','activity_save','activity_delete','ratio_save'],true)) { catalog_action($page); return; }
    if ($page==='logout') { logout(); go(); }
    // Login, registration and password management are exclusively handled by MyBB.
    if ($page==='login' || $page==='register') { http_response_code(405); exit('Gebruik het MyBB-forum om aan te melden of te registreren.'); }
    if ($page==='profile') {
        $u=require_user();
        $v=(string)($_POST['visibility'] ?? 'public');
        if (!in_array($v,['private','public'],true)) throw new InvalidArgumentException('Ongeldige privacykeuze.');
        stmt('UPDATE ba_users SET visibility=? WHERE id=?',[$v,$u['id']]); flash('Je privacyinstelling is opgeslagen.'); go('profile');
    }
    if ($page==='balls') {
        $u=require_user(); $name=trim((string)($_POST['name'] ?? ''));
        if ($name==='' || mb_strlen($name)>100) throw new InvalidArgumentException('Ongeldige balnaam.');
        stmt('INSERT INTO ba_balls (user_id,name) VALUES (?,?) ON DUPLICATE KEY UPDATE name=VALUES(name)',[$u['id'],$name]); flash('Bowlingbal opgeslagen.'); go('profile');
    }
    if ($page==='edit') {
        $u=require_user(); $id=max(0,(int)($_GET['id'] ?? 0)); $target=null;
        if ($id) { $target=one('SELECT * FROM ba_sessions WHERE id=?',[$id]); if (!$target || ((int)$target['user_id'] !== (int)$u['id'] && $u['role']!=='admin')) { http_response_code(403); exit('Geen toegang tot deze speeldag.'); } }
        $date=assert_date((string)($_POST['played_on'] ?? ''));
        $kind=(string)($_POST['kind'] ?? 'competition'); if (!in_array($kind,['training','competition'],true)) throw new InvalidArgumentException('Ongeldig type.');
        $notes=trim((string)($_POST['notes'] ?? '')); if (mb_strlen($notes)>2000) throw new InvalidArgumentException('Opmerking maximaal 2000 tekens.');
        $center=lookup_catalog('ba_centers',trim((string)($_POST['center_name']??'')));
        $pattern=lookup_catalog('ba_patterns',trim((string)($_POST['pattern_name']??'')));
        $activity=select_id('ba_activities',$_POST['activity_id']??null);
        if(!$activity) throw new InvalidArgumentException('Selecteer een activiteit.');
        $visibility=(string)($_POST['visibility']??'public');if(!in_array($visibility,['private','public'],true))throw new InvalidArgumentException('Ongeldige zichtbaarheid.');
        $season=select_id('ba_seasons',$_POST['season_id'] ?? null);
        $competition=select_id('ba_competitions',$_POST['competition_id'] ?? null);
        $ownerId=$target ? (int)$target['user_id'] : (int)$u['id'];
        $ball=select_id('ba_balls',$_POST['ball_id'] ?? null);
        if ($ball && !one('SELECT id FROM ba_balls WHERE id=? AND user_id=?',[$ball,$ownerId])) throw new InvalidArgumentException('Bowlingbal hoort niet bij deze gebruiker.');
        $raw=$_POST['games'] ?? [];
        if (!is_array($raw) || count($raw)<1 || count($raw)>12) throw new InvalidArgumentException('Voer 1 tot 12 games in.');
        $games=[];
        foreach ($raw as $row) {
            if (!is_array($row)) throw new InvalidArgumentException('Ongeldige game.');
            $laneRaw=$row['lane_number']??'';
            $lane=null;if($laneRaw!==''){if(!is_scalar($laneRaw)||!ctype_digit((string)$laneRaw)||(int)$laneRaw<1||(int)$laneRaw>999)throw new InvalidArgumentException('Baannummer moet 1-999 zijn.');$lane=(int)$laneRaw;}
            $mode=(string)($row['mode'] ?? 'total');
            if ($mode==='frames') {
                $frames=$row['frames'] ?? null;
                if (!is_array($frames)) throw new InvalidArgumentException('Frames ontbreken.');
                $calc=bowling_score(array_values($frames));
                if (isset($row['pins']) && !is_string($row['pins'])) throw new InvalidArgumentException('Ongeldige pinposities.');
                $pinData=trim($row['pins'] ?? '');
                $pins=$pinData==='' ? null : bowling_validate_pins($pinData,$calc['frames']);
                $games[]=['score'=>$calc['score'],'frames'=>json_encode($calc['frames'],JSON_THROW_ON_ERROR),'pins'=>$pins===null?null:json_encode($pins,JSON_THROW_ON_ERROR),'lane'=>$lane];
            } elseif ($mode==='total') {
                $score=$row['score'] ?? '';
                if (!is_scalar($score) || !preg_match('/^(?:0|[1-9]\d{0,2})$/',(string)$score) || (int)$score>300) throw new InvalidArgumentException('Scores moeten gehele getallen van 0 tot 300 zijn.');
                $games[]=['score'=>(int)$score,'frames'=>null,'pins'=>null,'lane'=>$lane];
            } else throw new InvalidArgumentException('Ongeldige invoermethode.');
        }
        $scoreDb->beginTransaction();
        try {
            if ($target) {
                stmt('UPDATE ba_sessions SET played_on=?,center_id=?,season_id=?,competition_id=?,ball_id=?,kind=?,notes=?,pattern_id=?,activity_id=?,visibility=? WHERE id=?',[$date,$center,$season,$competition,$ball,$kind,$notes,$pattern,$activity,$visibility,$id]);
                stmt('DELETE FROM ba_games WHERE session_id=?',[$id]);
            } else {
                stmt('INSERT INTO ba_sessions (user_id,played_on,center_id,season_id,competition_id,ball_id,kind,notes,pattern_id,activity_id,visibility) VALUES (?,?,?,?,?,?,?,?,?,?,?)',[$ownerId,$date,$center,$season,$competition,$ball,$kind,$notes,$pattern,$activity,$visibility]);
                $id=(int)$scoreDb->lastInsertId();
            }
            foreach ($games as $position=>$game) stmt('INSERT INTO ba_games (session_id,position,score,frames_json,pins_json,lane_number) VALUES (?,?,?,?,?,?)',[$id,$position+1,$game['score'],$game['frames'],$game['pins'],$game['lane']]);
            $scoreDb->commit();
        } catch (Throwable $e) { if($scoreDb->inTransaction())$scoreDb->rollBack(); throw $e; }
        flash('Speeldag met '.count($games).' games opgeslagen.'); go('sessions');
    }
    if ($page==='delete') {
        $u=require_user(); $id=(int)($_POST['id'] ?? 0);
        $session=one('SELECT user_id FROM ba_sessions WHERE id=?',[$id]);
        if (!$session || ((int)$session['user_id'] !== (int)$u['id'] && $u['role']!=='admin')) { http_response_code(403); exit('Geen toegang.'); }
        stmt('DELETE FROM ba_sessions WHERE id=?',[$id]); flash('Speeldag verwijderd.'); go('sessions');
    }
    if ($page==='admin') {
        admin_only(); $type=(string)($_POST['type'] ?? ''); $name=trim((string)($_POST['name'] ?? ''));
        $tables=['center'=>'ba_centers','competition'=>'ba_competitions','season'=>'ba_seasons'];
        if (!isset($tables[$type]) || $name==='' || mb_strlen($name)>150) throw new InvalidArgumentException('Ongeldige naam of categorie.');
        if ($type==='season') {
            $start=assert_date((string)($_POST['start_date'] ?? '')); $end=assert_date((string)($_POST['end_date'] ?? ''));
            if ($end<$start) throw new InvalidArgumentException('Einddatum ligt vóór begindatum.');
            stmt('INSERT INTO ba_seasons (name,start_date,end_date) VALUES (?,?,?)',[$name,$start,$end]);
        } else stmt('INSERT INTO '.$tables[$type].' (name) VALUES (?)',[$name]);
        flash('Item aangemaakt.'); go('admin');
    }
    if ($page==='admin_user') {
        admin_only(); $id=(int)($_POST['id'] ?? 0); $value=(string)($_POST['role'] ?? 'user');
        if (!in_array($value,['user','admin'],true) || $id<1) throw new InvalidArgumentException('Ongeldige gebruiker of rol.');
        $me=require_user(); if ($id===(int)$me['id'] && $value!=='admin') throw new InvalidArgumentException('Je kunt je eigen beheerdersrol niet verwijderen.');
        if ($value!=='admin' && one('SELECT id FROM ba_users WHERE id=? AND mybb_uid=?',[$id,(int)($config['mybb_admin_uid'] ?? 0)])) throw new InvalidArgumentException('De aangewezen MyBB-beheerder mag niet worden gedegradeerd.');
        stmt('UPDATE ba_users SET role=? WHERE id=?',[$value,$id]); flash('Gebruikersrol bijgewerkt.'); go('admin');
    }
    http_response_code(405); exit('Deze actie is niet toegestaan.');
}
/** Pick an active season by date, without assuming a fixed July/August boundary. */
function current_season_id(?string $date=null): ?int {
    $date ??= date('Y-m-d');
    $row=one('SELECT id FROM ba_seasons WHERE start_date<=? AND end_date>=? ORDER BY start_date DESC,id DESC LIMIT 1',[$date,$date]);
    return $row ? (int)$row['id'] : null;
}
/** Strip only the trailing MyBB UID suffix added to ba_users.username. */
function bowler_name(string $name): string {
    return preg_replace('/\s+#\d+$/u','',$name) ?? $name;
}
/** Blank season parameter means explicitly all seasons; missing means current. */
function selected_season_id(): ?int {
    if (!array_key_exists('season',$_GET)) return current_season_id();
    if ($_GET['season']==='') return null;
    if (!is_string($_GET['season']) || !ctype_digit($_GET['season'])) return current_season_id();
    $id=(int)$_GET['season'];
    return $id>0 && one('SELECT id FROM ba_seasons WHERE id=?',[$id]) ? $id : current_season_id();
}
function season_filter_form(string $page, array $seasons, ?int $selected): void {
    echo '<form method="get" class="inline"><input type="hidden" name="p" value="'.h($page).'"><label>Seizoen <select name="season"><option value="" '.($selected===null?'selected':'').'>Alle seizoenen</option>';
    foreach ($seasons as $season) echo '<option value="'.(int)$season['id'].'" '.($selected===(int)$season['id']?'selected':'').'>'.h($season['name']).'</option>';
    echo '</select></label><button>Filter</button></form>';
}
function field(string $name, string $label, string $type='text', string $value='', string $extra=''): void { echo '<label>'.h($label).'<input name="'.h($name).'" type="'.h($type).'" value="'.h($value).'" '.$extra.'></label>'; }
function select_box(string $name, string $label, array $items, ?int $selected): void {
    echo '<label>'.h($label).'<select name="'.h($name).'"><option value="">— Geen —</option>';
    foreach ($items as $x) echo '<option value="'.(int)$x['id'].'" '.((int)$x['id']===$selected?'selected':'').'>'.h($x['name']).'</option>';
    echo '</select></label>';
}
$u=current_user();
$authMode='mybb';
switch ($page) {
case 'home':
    layout_start('Bowling Athletes 2.0');
    $headline=content_articles('', '', 1);
    echo '<section class="hero home-hero"><div><p class="eyebrow">HÉT PLATFORM VOOR BOWLINGLIEFHEBBERS</p><h2>'.($headline && !empty($headline[0]['is_headline'])?h($headline[0]['title']):'Meer dan alleen bowlen.').'</h2><p>'.($headline && !empty($headline[0]['is_headline'])?h($headline[0]['summary']):'Bowlingnieuws, persoonlijke verhalen, praktische links en alle scores op één plek.').'</p><div class="hero-buttons"><a class="button" href="'.url('news').'">Nieuws & blogs →</a><a class="button subtle" href="'.url('score').'">Score Tracker →</a></div></div><div class="hero-image"><img src="'.h(asset_url('bowler-naar-pins.webp')).'" alt="Bowler in actie op een bowlingbaan"></div></section>';
    content_home();
    // Dates use the server calendar; ISO week runs Monday through Sunday.
    $weekStart=(new DateTimeImmutable('today'))->modify('monday this week')->format('Y-m-d');
    $today=date('Y-m-d');
    $weekEnd=(new DateTimeImmutable('today'))->modify('sunday this week')->format('Y-m-d');
    $weekly=one("SELECT g.score,g.lane_number,s.played_on,u.username,c.name AS center
      FROM ba_games g JOIN ba_sessions s ON s.id=g.session_id
      JOIN ba_users u ON u.id=s.user_id LEFT JOIN ba_centers c ON c.id=s.center_id
      WHERE u.visibility='public' AND s.visibility='public' AND s.played_on BETWEEN ? AND ?
      ORDER BY g.score DESC,s.played_on DESC,g.id DESC LIMIT 1",[$weekStart,$today]);
    echo '<section class="score-highlights" aria-label="Scorehoogtepunten"><div class="section-title"><div><span class="eyebrow">04 / SCORES IN BEELD</span><h2>Op de banen</h2></div><a href="'.url('leaderboard').'">Bekijk ranglijsten →</a></div>';
    echo '<article class="week-best"><div><span class="eyebrow">🏆 Hoogste game van de week</span><p class="week-dates">'.h(date('d-m',strtotime($weekStart))).' t/m '.h(date('d-m',strtotime($weekEnd))).'</p>';
    if ($weekly) {
        echo '<strong class="best-score">'.(int)$weekly['score'].' <small>pins</small></strong><h3>'.h(bowler_name($weekly['username'])).'</h3><p>'.h($weekly['center'] ?: 'Bowlingcentrum niet opgegeven');
        if ($weekly['lane_number']!==null) echo ' · Baan '.(int)$weekly['lane_number'];
        echo '</p><p>Gespeeld op '.h(date('d-m-Y',strtotime($weekly['played_on']))).'</p>';
    } else echo '<p>Er zijn deze week nog geen openbare games geregistreerd.</p>';
    echo '</div><div class="week-best-art" aria-hidden="true">🎳</div></article>';
    $recent=all("SELECT s.id,s.played_on,s.kind,u.username,c.name AS center,COUNT(g.id) AS games,
      SUM(g.score) AS pins,ROUND(AVG(g.score),1) AS avg_score,MAX(g.score) AS best,
      SUM(CASE WHEN g.score>=200 THEN 1 ELSE 0 END) AS games200
      FROM ba_sessions s JOIN ba_users u ON u.id=s.user_id
      JOIN ba_games g ON g.session_id=s.id LEFT JOIN ba_centers c ON c.id=s.center_id
      WHERE u.visibility='public' AND s.visibility='public' AND s.played_on<=?
      GROUP BY s.id,s.played_on,s.kind,u.username,c.name
      ORDER BY s.played_on DESC,s.id DESC LIMIT 6",[$today]);
    echo '<h3 class="score-subtitle">Recente scoreprestaties</h3><div class="score-update-grid">';
    foreach ($recent as $r) {
        echo '<article class="score-update"><div class="score-update-top"><span>'.h(date('d-m-Y',strtotime($r['played_on']))).'</span><span>'.($r['kind']==='training'?'Training':'Competitie').'</span></div>';
        echo '<h4>'.h(bowler_name($r['username'])).'</h4><p>'.h($r['center'] ?: 'Bowlingcentrum niet opgegeven').'</p>';
        echo '<div class="score-facts"><span><b>'.(int)$r['best'].'</b> hoogste game</span><span><b>'.number((float)$r['avg_score'],1).'</b> gemiddeld</span></div>';
        echo '<p class="score-foot">'.(int)$r['games'].' games · '.(int)$r['pins'].' pins';
        if ((int)$r['games200']>0) echo ' <span class="score-badge">'.(int)$r['games200'].' × 200+</span>';
        echo '</p></article>';
    }
    if (!$recent) echo '<p>Nog geen gedeelde scores om weer te geven.</p>';
    echo '</div></section>';
    $totals=one("SELECT COUNT(DISTINCT CASE WHEN s.visibility='public' AND u.visibility='public' THEN s.id END) AS sessions, SUM(CASE WHEN s.visibility='public' AND u.visibility='public' AND g.id IS NOT NULL THEN 1 ELSE 0 END) AS games,ROUND(AVG(CASE WHEN s.visibility='public' AND u.visibility='public' THEN g.score END),2) AS average_score FROM ba_sessions s JOIN ba_users u ON u.id=s.user_id LEFT JOIN ba_games g ON g.session_id=s.id");
    $centerCount=one('SELECT COUNT(*) AS n FROM ba_centers');$patternCount=one('SELECT COUNT(*) AS n FROM ba_patterns');
    echo '<section class="section-title"><div><span class="eyebrow">05 / SCORE TRACKER</span><h2>De scoremodule in cijfers</h2></div><a href="'.url('score').'">Naar de scores →</a></section><div class="metrics">';
    foreach(['Gedeelde games'=>(int)$totals['games'],'Gedeelde speeldagen'=>(int)$totals['sessions'],'Gem. gedeelde scores'=>number($totals['average_score']===null?null:(float)$totals['average_score']),'Bowlingcentra'=>(int)$centerCount['n'],'Oliepatronen'=>(int)$patternCount['n']] as $label=>$value)echo '<div><small>'.h($label).'</small><strong>'.h((string)$value).'</strong></div>';
    echo '</div>';
    break;
case 'news':
    content_news_page();break;
case 'article':
    content_article_page();break;
case 'links':
    layout_start('Bowlinglinks');echo '<p>Organisaties, tours en bronnen voor bowlers.</p>';content_links_block();break;
case 'forum':
    header('Location: '.forum_href(),true,302);exit;
case 'admin_content':
    content_admin();break;
case 'score':
    layout_start('Bowling Score Tracker');
    echo '<section class="panel"><h2>Scores en statistieken</h2><p>Bekijk openbare scores en ranglijsten zonder account. Om je eigen scores in te voeren of je dashboard te bekijken moet je inloggen.</p><p><a class="button" href="'.url('leaderboard').'">Openbare ranglijsten</a> ';
    echo $u?'<a class="button" href="'.url('edit').'">Scores invoeren</a>':'<a class="button" href="'.url('login').'">Inloggen</a> <a href="'.url('register').'">Registreren</a>';
    echo '</p></section><p><a href="'.url('catalog').'">Doorzoek bowlingcentra en oliepatronen →</a></p>';
    break;
case 'catalog':
    layout_start('Bowlingcentra en oliepatronen');catalog_view(false);
    break;
case 'register':
    if ($u) go('dashboard');
    header('Location: '.forum_href().'member.php?action=register',true,302);exit;
case 'login':
    if ($u) go('dashboard');
    header('Location: '.forum_href().'member.php?action=login',true,302);exit;
case 'dashboard':
    $u=require_user(); $seasonId=selected_season_id();
    $seasons=all('SELECT * FROM ba_seasons ORDER BY start_date DESC');
    $st=stats((int)$u['id'],$seasonId);
    layout_start('Mijn dashboard');
    echo '<p>Welkom, <strong>'.h($u['username']).'</strong>. <a class="button" href="'.url('edit').'">+ Nieuwe speeldag</a></p>';
    season_filter_form('dashboard',$seasons,$seasonId);
    echo '<div class="metrics">';
    foreach(['Games'=>$st['count'],'Gemiddelde (ongewogen)'=>number($st['avg']),'Seizoensgemiddelde (gewogen)'=>number($st['weighted_avg']),'Beste game'=>$st['max']??'–','Laagste game'=>$st['min']??'–','Pins'=>$st['pins'],'200+ games'=>$st['over200']] as $label=>$value) echo '<div><small>'.h($label).'</small><strong>'.h((string)$value).'</strong></div>';
    echo '</div><section class="panel"><h2>Scoreontwikkeling</h2>'.trend($st['running']).'</section><section class="panel"><h2>Hoogste series (binnen één speeldag)</h2><div class="metrics">';
    foreach($st['series'] as $n=>$v) echo '<div><small>'.$n.' games</small><strong>'.($v===null?'–':$v).'</strong></div>';
    echo '</div></section><p><a href="'.url('sessions').'">Bekijk of bewerk alle speeldagen →</a></p>';
    break;
case 'sessions':
    $u=require_user();
    $sessions=all('SELECT s.*,c.name AS center,COALESCE(SUM(g.score),0) AS total,COUNT(g.id) AS games FROM ba_sessions s LEFT JOIN ba_centers c ON c.id=s.center_id LEFT JOIN ba_games g ON g.session_id=s.id WHERE s.user_id=? GROUP BY s.id,c.name ORDER BY s.played_on DESC,s.id DESC LIMIT 500',[$u['id']]);
    layout_start('Mijn speeldagen');
    echo '<p><a class="button" href="'.url('edit').'">+ Speeldag toevoegen</a></p><div class="table-scroll"><table><thead><tr><th>Datum</th><th>Type</th><th>Bowlingcentrum</th><th>Games</th><th>Totaal</th><th>Gem.</th><th>Acties</th></tr></thead><tbody>';
    foreach($sessions as $s) {
        echo '<tr><td>'.h($s['played_on']).'</td><td>'.h($s['kind']).'</td><td>'.h($s['center'] ?? '—').'</td><td>'.$s['games'].'</td><td>'.$s['total'].'</td><td>'.number($s['games']?(float)$s['total']/(int)$s['games']:null).'</td><td><a href="'.url('edit',['id'=>$s['id']]).'">Bewerken</a> ';
        echo '<form method="post" action="'.url('delete').'" class="inline" onsubmit="return confirm(\'Speeldag definitief verwijderen?\')">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$s['id'].'"><button class="danger">Verwijderen</button></form></td></tr>';
    }
    echo '</tbody></table></div>'; if (!$sessions) echo '<p>Nog geen scores opgeslagen.</p>';
    break;
case 'edit':
    $u=require_user(); $id=(int)($_GET['id'] ?? 0);
    $s=$id?one('SELECT * FROM ba_sessions WHERE id=?',[$id]):null;
    if ($id && (!$s || ((int)$s['user_id']!==(int)$u['id'] && $u['role']!=='admin'))) { http_response_code(403); exit('Geen toegang.'); }
    $games=$s?all('SELECT * FROM ba_games WHERE session_id=? ORDER BY position',[$id]):[];
    $centers=all('SELECT * FROM ba_centers ORDER BY name'); $seasons=all('SELECT * FROM ba_seasons ORDER BY start_date DESC'); $competitions=all('SELECT * FROM ba_competitions ORDER BY name');
    $patterns=all('SELECT * FROM ba_patterns ORDER BY name');$activities=all('SELECT * FROM ba_activities ORDER BY name');
    $owner=$s ? (int)$s['user_id'] : (int)$u['id']; $balls=all('SELECT * FROM ba_balls WHERE user_id=? ORDER BY name',[$owner]);
    layout_start($s?'Speeldag bewerken':'Speeldag toevoegen');
    echo '<div class="notice">Kies per game tussen eindscore en frames. Bij een nieuwe worp zijn standaard alle beschikbare pins omgevallen. Klik alleen de pins aan die blijven staan en bevestig de worp. Gebruik Alles om ↔ Niks om, 0 pins, F (foulline) of Spare bij de tweede worp. In het tiende frame zijn zo nodig bonusworpen beschikbaar. Maximaal 12 games per speeldag.</div>';
    echo '<form method="post" action="'.h(url('edit',$s?['id'=>(int)$s['id']]:[])).'" class="panel" id="score-form">'.csrf_field().'<div class="grid">';
    field('played_on','Speeldatum','date',$s['played_on'] ?? date('Y-m-d'),'required');
    echo '<label>Type <select name="kind"><option value="competition" '.(($s['kind']??'competition')==='competition'?'selected':'').'>Competitie</option><option value="training" '.(($s['kind']??'')==='training'?'selected':'').'>Training</option></select></label>';
    echo '<label>Score delen <select name="visibility"><option value="public" '.(($s['visibility']??'public')==='public'?'selected':'').'>Toestaan</option><option value="private" '.(($s['visibility']??'public')==='private'?'selected':'').'>Niet delen</option></select></label>';
    select_box('activity_id','Activiteit',$activities,isset($s['activity_id'])?(int)$s['activity_id']:(int)(one("SELECT id FROM ba_activities WHERE name='Huisleague'")['id']??0));
    catalog_input('ba_centers','center_name','Bowlingcentrum (typ om te zoeken)',$centers,isset($s['center_id'])?(int)$s['center_id']:null);
    catalog_input('ba_patterns','pattern_name','Oliepatroon (typ om te zoeken)',$patterns,isset($s['pattern_id'])?(int)$s['pattern_id']:null);
    select_box('season_id','Seizoen',$seasons,$s?(isset($s['season_id'])?(int)$s['season_id']:null):current_season_id());
    select_box('competition_id','Competitie',$competitions,isset($s['competition_id'])?(int)$s['competition_id']:null);
    select_box('ball_id','Bowlingbal',$balls,isset($s['ball_id'])?(int)$s['ball_id']:null);
    echo '</div><p>Ontbreekt een centrum of patroon? <a href="'.url('catalog').'">Voeg het toe aan de catalogus</a>.</p><label>Opmerkingen <textarea name="notes" maxlength="2000" rows="3">'.h($s['notes']??'').'</textarea></label><h2>Games</h2><div id="games">';
    foreach($games as $i=>$g) {
        $frames=$g['frames_json'] ? json_decode($g['frames_json'],true) : null;
        $mode=$frames?'frames':'total';
        echo '<div class="game-card" data-index="'.$i.'"><div class="game-heading"><strong>Game '.($i+1).'</strong> <button type="button" class="subtle remove-game">Verwijder game</button></div>';
        echo '<label>Invoermethode <select class="mode" name="games['.$i.'][mode]"><option value="total" '.($mode==='total'?'selected':'').'>Eindscore</option><option value="frames" '.($mode==='frames'?'selected':'').'>Per frame</option></select></label>';
        echo '<div class="total-box"><label>Score (0-300) <input type="number" min="0" max="300" name="games['.$i.'][score]" value="'.(int)$g['score'].'"></label></div><div class="frames-box">';
        echo '<input type="hidden" class="pin-data" name="games['.$i.'][pins]" value="'.h((string)($g['pins_json']??'')).'">';
        echo '<div class="pin-editor"></div><details class="manual-frames"><summary>Framecijfers handmatig invoeren</summary><div class="frames-grid">';
        for($f=0;$f<10;$f++) echo '<label>Frame '.($f+1).'<input name="games['.$i.'][frames]['.$f.']" value="'.h($frames?implode(',',$frames[$f]):'').'" placeholder="'.($f===9?'10,10,10':'7,3').'"></label>';
        echo '</div></details><p class="computed" aria-live="polite"></p></div><label>Baannummer (optioneel) <input type="number" name="games['.$i.'][lane_number]" min="1" max="999" value="'.h((string)($g['lane_number']??'')).'"></label></div>';
    }
    echo '</div><div class="actions"><button type="button" id="add-game" class="subtle">+ Game toevoegen</button><button type="submit">Speeldag opslaan</button></div></form>';
    echo '<script src="'.h(asset_url('bowling.js')).'" defer></script><script src="'.h(asset_url('pins.js')).'" defer></script><script src="'.h(asset_url('scores.js')).'" defer></script>';
    break;
case 'profile':
    $u=require_user(); layout_start('Mijn profiel en privacy');
    echo '<div class="panel"><p><strong>Gebruikersnaam:</strong> '.h($u['username']).'</p><p><strong>E-mail:</strong> '.h($authMode==='mybb'?'Beheerd in MyBB':$u['email']).'</p><form method="post" action="'.url('profile').'">'.csrf_field().'<label>Mijn scores op ranglijsten <select name="visibility"><option value="private" '.($u['visibility']==='private'?'selected':'').'>Privé</option><option value="public" '.($u['visibility']==='public'?'selected':'').'>Openbaar (standaard)</option></select></label><button>Privacy opslaan</button></form></div>';
    echo '<div class="panel"><h2>Mijn bowlingballen</h2><form method="post" action="'.url('balls').'" class="inline">'.csrf_field(); field('name','Bal toevoegen','text','','required maxlength="100"'); echo '<button>Toevoegen</button></form><ul>';
    foreach(all('SELECT name FROM ba_balls WHERE user_id=? ORDER BY name',[$u['id']]) as $ball) echo '<li>'.h($ball['name']).'</li>';
    echo '</ul></div>';
    break;
case 'leaderboard':
    layout_start('Openbare ranglijsten');
    $seasonId=selected_season_id();
    $seasons=all('SELECT * FROM ba_seasons ORDER BY start_date DESC');
    season_filter_form('leaderboard',$seasons,$seasonId);
    $seasonSql=$seasonId!==null?' AND s.season_id=?':'';
    $rows=all("SELECT u.id,u.username,COUNT(g.id) AS games,ROUND(AVG(g.score),2) AS average_score,MAX(g.score) AS max_score, SUM(CASE WHEN g.score>=200 THEN 1 ELSE 0 END) AS games200 FROM ba_users u JOIN ba_sessions s ON s.user_id=u.id JOIN ba_games g ON g.session_id=s.id WHERE u.visibility='public' AND s.visibility='public'".$seasonSql." GROUP BY u.id,u.username ORDER BY average_score DESC,u.username LIMIT 100",$seasonId!==null?[$seasonId]:[]);
    echo '<p>Alleen bowlers met een openbaar profiel én gedeelde speeldagen verschijnen hier. Voor het gemiddelde geldt geen minimumaantal games.</p><div class="table-scroll"><table><thead><tr><th>Bowler</th><th>Games</th><th>Gemiddelde</th><th>Hoogste game</th><th>200+ games</th></tr></thead><tbody>';
    foreach($rows as $r) echo '<tr><td>'.h(bowler_name($r['username'])).'</td><td>'.$r['games'].'</td><td>'.number((float)$r['average_score']).'</td><td>'.$r['max_score'].'</td><td>'.$r['games200'].'</td></tr>';
    echo '</tbody></table></div>'; if (!$rows) echo '<p>Nog geen openbare scores beschikbaar.</p>';
    break;
case 'admin':
    admin_only(); layout_start('Beheer');
    echo '<p><a class="button" href="'.url('catalog').'">Catalogus bekijken</a> <a class="button" href="'.url('admin_content').'">Nieuws, blog en links beheren</a></p>';
    if(isset($_GET['edit_center'])){ $item=one('SELECT * FROM ba_centers WHERE id=?',[(int)$_GET['edit_center']]);if($item)center_form($item); }
    if(isset($_GET['edit_pattern'])){ $item=one('SELECT * FROM ba_patterns WHERE id=?',[(int)$_GET['edit_pattern']]);if($item)pattern_form($item); }
    echo '<div class="cards">';
    foreach(['competition'=>'Competitie','season'=>'Seizoen'] as $type=>$label) {
        echo '<form class="panel" method="post" action="'.url('admin').'">'.csrf_field().'<h2>'.h($label).' toevoegen</h2><input type="hidden" name="type" value="'.h($type).'">';
        field('name','Naam','text','','required maxlength="150"');
        if ($type==='season') { field('start_date','Begindatum','date','','required'); field('end_date','Einddatum','date','','required'); }
        echo '<button>Toevoegen</button></form>';
    }
    echo '</div>';
    [$sport,$challenge]=ratio_limits();echo '<section class="panel"><h2>Ratio-grenzen</h2><p>Sport: ratio kleiner dan sportgrens; Challenge: vanaf sportgrens tot onder challengegrens; Recreational: vanaf challengegrens. Training is handmatig.</p><form method="post" action="'.url('ratio_save').'" class="grid">'.csrf_field();field('sport_limit','Start Challenge (standaard 4:1)','number',(string)$sport,'required min="0.01" step="0.01"');field('challenge_limit','Start Recreational (standaard 8:1)','number',(string)$challenge,'required min="0.01" step="0.01"');echo '<button>Ratio-grenzen opslaan</button></form></section>';
    echo '<section class="panel"><h2>Activiteiten en scoreweging</h2><p>Een activiteit met 0× telt niet mee in het gewogen gemiddelde. Wijzigingen gelden voor bestaande scores.</p>';
    foreach(all('SELECT * FROM ba_activities ORDER BY id') as $a){echo '<form class="inline weight-row" method="post" action="'.url('activity_save').'">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$a['id'].'">';field('name','Activiteit','text',$a['name'],'required maxlength="100"');field('weight','Gewicht','number',(string)$a['weight'],'required min="0" max="999.99" step="0.01"');echo '<button>Opslaan</button></form><form class="inline" method="post" action="'.url('activity_delete').'" onsubmit="return confirm(\'Activiteit verwijderen?\')">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$a['id'].'"><button class="danger">Verwijderen als ongebruikt</button></form>'; }
    echo '<form method="post" action="'.url('activity_save').'" class="inline">'.csrf_field();field('name','Nieuwe activiteit','text','','required maxlength="100"');field('weight','Gewicht','number','1','required min="0" max="999.99" step="0.01"');echo '<button>Toevoegen</button></form></section>';
    echo '<section class="panel"><h2>Bowlingcentra en oliepatronen beheren</h2><p>Voor het wijzigen of verwijderen van catalogusitems en het bekijken van alle items: <a href="'.url('admin_catalog').'">Open beheer catalogus →</a></p></section>';
    echo '<section class="panel"><h2>Gebruikers</h2><div class="table-scroll"><table><tr><th>Account</th><th>Rol</th><th>Zichtbaarheid</th><th>Wijzigen</th></tr>';
    foreach(all('SELECT id,username,role,visibility FROM ba_users ORDER BY id DESC LIMIT 500') as $person) {
        echo '<tr><td>'.h($person['username']).'</td><td>'.h($person['role']).'</td><td>'.h($person['visibility']).'</td><td><form method="post" action="'.url('admin_user').'" class="inline">'.csrf_field().'<input type="hidden" name="id" value="'.$person['id'].'"><select name="role"><option value="user" '.($person['role']==='user'?'selected':'').'>Gebruiker</option><option value="admin" '.($person['role']==='admin'?'selected':'').'>Beheerder</option></select><button>Opslaan</button></form></td></tr>';
    }
    echo '</table></div></section><section class="panel"><h2>Speeldagen beheren</h2><p>Je kunt als beheerder foutieve scores corrigeren of een speeldag verwijderen.</p><div class="table-scroll"><table><tr><th>Bowler</th><th>Datum</th><th>Games</th><th>Acties</th></tr>';
    foreach(all('SELECT s.id,s.played_on,u.username,COUNT(g.id) AS games FROM ba_sessions s JOIN ba_users u ON u.id=s.user_id LEFT JOIN ba_games g ON g.session_id=s.id GROUP BY s.id,s.played_on,u.username ORDER BY s.id DESC LIMIT 500') as $session) {
        echo '<tr><td>'.h($session['username']).'</td><td>'.h($session['played_on']).'</td><td>'.$session['games'].'</td><td><a href="'.url('edit',['id'=>$session['id']]).'">Corrigeren</a> <form method="post" action="'.url('delete').'" class="inline" onsubmit="return confirm(\'Speeldag definitief verwijderen?\')">'.csrf_field().'<input type="hidden" name="id" value="'.$session['id'].'"><button class="danger">Verwijderen</button></form></td></tr>';
    }
    echo '</table></div></section>';
    break;
case 'admin_catalog':
    admin_only();layout_start('Catalogus beheren');
    if(isset($_GET['edit_center'])){ $item=one('SELECT * FROM ba_centers WHERE id=?',[(int)$_GET['edit_center']]);if($item)center_form($item); }
    if(isset($_GET['edit_pattern'])){ $item=one('SELECT * FROM ba_patterns WHERE id=?',[(int)$_GET['edit_pattern']]);if($item)pattern_form($item); }
    catalog_view(true);
    break;
case 'privacy':
    layout_start('Privacy en persoonsgegevens');
    echo '<section class="panel"><p>We bewaren accountgegevens en de scores die je zelf invoert. Nieuwe profielen staan standaard op openbaar; je kunt dit uitschakelen. Ranglijsten tonen alleen resultaten van openbare profielen én speeldagen waarvoor delen is toegestaan. Scores en notities zijn alleen voor jou beschikbaar in je privéoverzicht.</p><p>Je kunt speeldagen zelf wijzigen of verwijderen. Voor het verwijderen van je volledige account en gegevens neem je contact op met de beheerder van deze website. Maak met de beheerder afspraken over de wettelijke privacyverklaring, bewaartermijn en contactgegevens voordat de site live gaat.</p></section>';
    break;
default: http_response_code(404); layout_start('Pagina niet gevonden'); echo '<p>Deze pagina bestaat niet.</p>';
}
layout_end();
