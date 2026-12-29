<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
$pdo = ba_db();
$uid = isset($_GET['uid']) && ctype_digit((string)$_GET['uid']) ? (int)$_GET['uid'] : ba_auth();
if ($uid < 1) { http_response_code(404); exit('Profiel niet gevonden.'); }
$self = (int)(ba_user()['uid'] ?? 0) === $uid;
// Openbaar gemaakte series zijn ook zichtbaar voor bezoekers zonder account.

$pref = ba_preference($pdo,$uid); $error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    ba_auth(); ba_check_post();
    if (!$self) { http_response_code(403); exit('Alleen de eigenaar kan dit profiel wijzigen.'); }
    try {
        $bio = $_POST['bio'] ?? '';
        if (!is_string($bio)) throw new InvalidArgumentException('Ongeldige profieltekst.');
        ba_set_preference($pdo, $uid, isset($_POST['public_scores']), $bio);
        ba_redirect('score/profiel.php?saved=1');
    } catch (InvalidArgumentException $e) { $error = $e->getMessage(); }
}
$public = (int)$pref['public_scores'] === 1;
if (!$self && !$public) { http_response_code(404); exit('Dit profiel is privé.'); }
$series = ba_load_series($pdo, $uid, null, !$self); $stat = ba_stats($series);
$username = $self ? (string)(ba_user()['username'] ?? '') : ba_username($uid);
ba_layout($self ? 'Mijn profiel' : 'Bowlerprofiel', 'profiel.php');
?>
<section class="hero"><p class="eyebrow">// BOWLERPROFIEL</p><h1><?= ba_e(mb_strtoupper($username, 'UTF-8')) ?><em>.</em></h1><p><?= $self ? 'Beheer je profiel en de zichtbaarheid van je scores.' : 'Openbaar gedeelde bowlingprestaties.' ?></p></section>
<?php if (isset($_GET['saved'])): ?><div class="notice">Je profiel is opgeslagen.</div><?php endif; ?>
<?php if ($error): ?><div class="error"><?= ba_e($error) ?></div><?php endif; ?>
<div class="metrics"><div class="metric"><small>GESPEELDE GAMES</small><strong><?= $stat['games'] ?></strong></div><div class="metric"><small>GEMIDDELDE</small><strong><?= ba_num($stat['average']) ?></strong></div><div class="metric"><small>HOOGSTE GAME</small><strong><?= $stat['highest'] ?? '—' ?></strong></div><div class="metric"><small>200+ GAMES</small><strong><?= $stat['over200'] ?></strong></div></div>
<section class="card"><h2>Over deze bowler</h2><p><?= nl2br(ba_e($pref['bio'] ?: 'Nog geen profieltekst.')) ?></p></section>
<?php if ($self): ?><section class="card"><p class="eyebrow">// PRIVACY</p><h2>Mijn instellingen</h2><form method="post"><input type="hidden" name="my_post_key" value="<?= ba_e(ba_csrf()) ?>"><label class="check"><input type="checkbox" name="public_scores" value="1" <?= $public ? 'checked':'' ?>> Sta toe dat mijn expliciet openbaar gemarkeerde series en bijbehorende statistieken zichtbaar zijn op profielen en ranglijsten.</label><p class="muted">Standaard is alles privé. Alleen series waarbij je ook „openbaar” aanvinkt tellen mee in openbare overzichten. Uitschakelen hier verbergt al je scores direct, ook eerder gedeelde series.</p><label class="field">Profieltekst (maximaal 500 tekens)<textarea name="bio" maxlength="500" rows="4"><?= ba_e($pref['bio']) ?></textarea></label><button class="button">INSTELLINGEN OPSLAAN</button></form></section><?php endif; ?>
<section class="card"><h2><?= $self ? 'Mijn wedstrijden en trainingen' : 'Openbare series' ?></h2>
<?php if (!$series): ?><p class="muted">Nog geen zichtbare series.</p><?php else: ?><div class="table-scroll"><table><thead><tr><th>Datum</th><th>Activiteit</th><th>Centrum</th><th>Scores</th></tr></thead><tbody><?php foreach ($series as $s): ?><tr><td><?= ba_e($s['played_on']) ?></td><td><?= ba_e($s['event_name'] ?? $s['kind']) ?></td><td><?= ba_e($s['center_name'] ?? '—') ?></td><td><?= ba_e(implode(', ', $s['games'])) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php ba_footer(); ?>
