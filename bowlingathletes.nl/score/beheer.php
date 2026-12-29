<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
ba_auth(); if (!ba_admin()) { http_response_code(403); exit('Alleen voor beheerders.'); }
$pdo = ba_db(); $error='';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    ba_check_post();
    try {
        $action = $_POST['action'] ?? '';
        if (in_array($action, ['add_center','add_competition'], true)) {
            $name = $_POST['name'] ?? '';
            if (!is_string($name) || ($name=trim($name)) === '' || mb_strlen($name) > 160) throw new InvalidArgumentException('Vul een naam van maximaal 160 tekens in.');
            $table = $action === 'add_center' ? 'ba20_centers' : 'ba20_competitions';
            $q = $pdo->prepare("INSERT INTO $table(name,active) VALUES(?,1)"); $q->execute([$name]);
        } elseif ($action === 'toggle') {
            $table = $_POST['table'] ?? '';
            if (!in_array($table, ['ba20_centers','ba20_competitions','ba20_seasons'], true)) throw new InvalidArgumentException('Ongeldige soort.');
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id || $id < 1) throw new InvalidArgumentException('Ongeldig nummer.');
            $column = $table === 'ba20_seasons' ? 'start_year' : 'id';
            $q = $pdo->prepare("UPDATE $table SET active=1-active WHERE $column=?"); $q->execute([$id]);
        } elseif ($action === 'add_season') {
            $year = filter_var($_POST['year'] ?? null, FILTER_VALIDATE_INT);
            if (!$year || $year < 2000 || $year > 2100) throw new InvalidArgumentException('Ongeldig seizoen.');
            $q = $pdo->prepare('INSERT INTO ba20_seasons(start_year,label) VALUES(?,?)'); $q->execute([$year, "$year / " . ($year+1)]);
        } elseif ($action === 'clear_visibility') {
            $uid = filter_var($_POST['uid'] ?? null, FILTER_VALIDATE_INT);
            if (!$uid || $uid < 1) throw new InvalidArgumentException('Ongeldige bowler-id.');
            $q = $pdo->prepare('INSERT INTO ba20_preferences(mybb_uid,public_scores,bio) VALUES(?,0,\'\') ON DUPLICATE KEY UPDATE public_scores=0'); $q->execute([$uid]);
        } else throw new InvalidArgumentException('Onbekende beheeractie.');
        ba_redirect('score/beheer.php?saved=1');
    } catch (InvalidArgumentException | PDOException $e) { $error = 'De wijziging is niet opgeslagen. Controleer gegevens of dubbele namen.'; }
}
$centers = $pdo->query('SELECT * FROM ba20_centers ORDER BY name')->fetchAll();
$competitions = $pdo->query('SELECT * FROM ba20_competitions ORDER BY name')->fetchAll();
$seasons = $pdo->query('SELECT * FROM ba20_seasons ORDER BY start_year DESC')->fetchAll();
$count = $pdo->query('SELECT COUNT(*) AS series_count, COUNT(DISTINCT mybb_uid) AS bowlers FROM ba20_series')->fetch();
$recent = $pdo->query('SELECT s.id,s.mybb_uid,s.played_on,s.event_name,COUNT(g.id) AS games,SUM(g.pins) AS pins FROM ba20_series s LEFT JOIN ba20_games g ON g.series_id=s.id GROUP BY s.id,s.mybb_uid,s.played_on,s.event_name ORDER BY s.played_on DESC,s.id DESC LIMIT 100')->fetchAll();
$names = ba_names(array_column($recent,'mybb_uid'));
ba_layout('Beheer');
?>
<section class="hero"><p class="eyebrow">// BEHEER</p><h1>CONTROL <em>CENTER.</em></h1><p>Beheer bowlingcentra, competities, seizoenen en scorecorrecties.</p></section>
<?php if ($error): ?><div class="error"><?= ba_e($error) ?></div><?php endif; ?><?php if (isset($_GET['saved'])): ?><div class="notice">Wijziging opgeslagen.</div><?php endif; ?>
<div class="metrics"><div class="metric"><small>SERIES</small><strong><?= (int)$count['series_count'] ?></strong></div><div class="metric"><small>BOWLERS MET SCORES</small><strong><?= (int)$count['bowlers'] ?></strong></div></div>
<div class="two-cols">
<?php foreach ([['center','Bowlingcentra',$centers,'ba20_centers'],['competition','Competities',$competitions,'ba20_competitions']] as [$type,$title,$rows,$table]): ?>
<section class="card"><p class="eyebrow">// <?= ba_e($title) ?></p><h2><?= ba_e($title) ?></h2><form method="post" class="inline-form"><input type="hidden" name="my_post_key" value="<?= ba_e(ba_csrf()) ?>"><input type="hidden" name="action" value="add_<?= $type ?>"><input type="text" name="name" required maxlength="160" placeholder="Naam toevoegen"><button class="button">Toevoegen</button></form><div class="records">
<?php foreach ($rows as $row): ?><div><span><?= ba_e($row['name']) ?> <?= !$row['active'] ? '(inactief)' : '' ?></span><form method="post"><input type="hidden" name="my_post_key" value="<?= ba_e(ba_csrf()) ?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="table" value="<?= $table ?>"><input type="hidden" name="id" value="<?= $row['id'] ?>"><button class="small-button"><?= $row['active'] ? 'Deactiveren' : 'Activeren' ?></button></form></div><?php endforeach; ?>
</div></section><?php endforeach; ?></div>
<section class="card"><p class="eyebrow">// SEIZOENEN</p><h2>Seizoenen beheren</h2><form method="post" class="inline-form"><input type="hidden" name="my_post_key" value="<?= ba_e(ba_csrf()) ?>"><input type="hidden" name="action" value="add_season"><input type="number" name="year" min="2000" max="2100" placeholder="Startjaar" required><button class="button">Seizoen toevoegen</button></form><div class="records">
<?php foreach ($seasons as $row): ?><div><span><?= ba_e($row['label']) ?> <?= !$row['active'] ? '(inactief)' : '' ?></span><form method="post"><input type="hidden" name="my_post_key" value="<?= ba_e(ba_csrf()) ?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="table" value="ba20_seasons"><input type="hidden" name="id" value="<?= $row['start_year'] ?>"><button class="small-button"><?= $row['active'] ? 'Deactiveren' : 'Activeren' ?></button></form></div><?php endforeach; ?></div></section>
<section class="card"><p class="eyebrow">// GEBRUIKERS</p><h2>Zichtbaarheid uitschakelen</h2><p>Accountgegevens, registratie en blokkeren verlopen via MyBB Admin CP. Hier kan een beheerder alle openbare scores van een gebruiker verbergen.</p><form method="post" class="inline-form"><input type="hidden" name="my_post_key" value="<?= ba_e(ba_csrf()) ?>"><input type="hidden" name="action" value="clear_visibility"><input type="number" name="uid" min="1" required placeholder="MyBB gebruikers-id"><button class="button">Maak privé</button></form></section>
<section class="card"><p class="eyebrow">// SCORECORRECTIES</p><h2>Laatste 100 series</h2><div class="table-scroll"><table><thead><tr><th>Bowler</th><th>Datum</th><th>Evenement</th><th>Games</th><th>Pins</th><th>Wijzig</th></tr></thead><tbody><?php foreach ($recent as $s): ?><tr><td><?= ba_e($names[(int)$s['mybb_uid']] ?? ('#'.$s['mybb_uid'])) ?></td><td><?= ba_e($s['played_on']) ?></td><td><?= ba_e($s['event_name']) ?></td><td><?= $s['games'] ?></td><td><?= $s['pins'] ?></td><td><a href="<?= ba_e(ba_url('score/nieuw.php')) ?>?id=<?= $s['id'] ?>&owner=<?= $s['mybb_uid'] ?>">Corrigeer ↗</a></td></tr><?php endforeach; ?></tbody></table></div></section>
<?php ba_footer(); ?>
