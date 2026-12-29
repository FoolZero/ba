<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
$viewer = ba_auth(); $uid = (ba_admin() && isset($_GET['owner']) && ctype_digit((string)$_GET['owner'])) ? (int)$_GET['owner'] : $viewer;
if ($uid < 1) { http_response_code(400); exit('Ongeldige gebruiker.'); }
$pdo = ba_db(); $id = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : null;
$existing = $id !== null ? ba_one_series($pdo, $id, $uid) : null;
if ($id !== null && !$existing) { http_response_code(404); exit('Serie niet gevonden.'); }
$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    ba_check_post();
    try {
        if (($_POST['action'] ?? '') === 'delete') {
            if (!$id) throw new InvalidArgumentException('Geen serie geselecteerd.');
            ba_delete_series($pdo, $id, $uid);
            ba_redirect(ba_admin() && $uid !== $viewer ? 'score/beheer.php?saved=1' : 'score/?saved=1');
        }
        if (($_POST['action'] ?? '') !== 'save') throw new InvalidArgumentException('Ongeldige actie.');
        $data = ba_validate_series($_POST);
        ba_store_series($pdo, $uid, $data, $id);
        ba_redirect(ba_admin() && $uid !== $viewer ? 'score/beheer.php?saved=1' : 'score/?season=' . ba_season_year($data['played_on']) . '&saved=1');
    } catch (InvalidArgumentException $e) { $error = $e->getMessage(); }
    catch (Throwable $e) { error_log('BA20 store: ' . $e->getMessage()); $error = 'Opslaan is niet gelukt. Controleer de invoer of probeer later opnieuw.'; }
}
$centers = ba_options($pdo, 'ba20_centers'); $competitions = ba_options($pdo, 'ba20_competitions');
$initial = $existing ? array_map(fn($d) => ['mode' => $d['mode'], 'pins' => $d['pins'], 'frames' => $d['frames']], $existing['details']) : [['mode'=>'final', 'pins'=>'', 'frames'=>null]];
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['games']) && is_array($_POST['games'])) {
    $initial = array_map(fn($g) => ['mode' => $g['mode'] ?? 'final', 'pins' => $g['pins'] ?? '', 'frames' => $g['frames'] ?? null], array_values($_POST['games']));
}
$v = fn($field,$default='') => ba_e($_POST[$field] ?? ($existing[$field] ?? $default));
ba_layout($id ? 'Serie bewerken' : 'Nieuwe serie','nieuw.php');
?>
<section class="hero"><p class="eyebrow">// JOUW SCORETRACKER</p><h1><?= $id ? 'SERIE <em>BEWERKEN.</em>' : 'NIEUWE <em>SERIE.</em>' ?></h1><p>Noteer de eindscore of registreer elke worp per frame.</p></section>
<?php if ($error): ?><div class="error" role="alert"><?= ba_e($error) ?></div><?php endif; ?>
<form method="post" id="scoreForm"><input type="hidden" name="my_post_key" value="<?= ba_e(ba_csrf()) ?>"><input type="hidden" name="action" value="save"><section class="card"><p class="eyebrow">01 / DETAILS</p><h2>Over de serie</h2><div class="form-grid">
<?php ba_field('Datum *','played_on', $_POST['played_on'] ?? ($existing['played_on'] ?? date('Y-m-d')), 'date', 'required'); ?>
<label class="field">Activiteit<select name="kind"><option value="training" <?= $v('kind','training')==='training'?'selected':'' ?>>Training</option><option value="competition" <?= $v('kind','training')==='competition'?'selected':'' ?>>Competitie</option></select></label>
<label class="field">Bowlingcentrum<select name="center_id"><option value="">Niet geselecteerd</option><?php foreach ($centers as $c): ?><option value="<?= $c['id'] ?>" <?= $v('center_id')===(string)$c['id']?'selected':'' ?>><?= ba_e($c['name']) ?></option><?php endforeach; ?></select></label>
<label class="field">Competitie<select name="competition_id"><option value="">Geen</option><?php foreach ($competitions as $c): ?><option value="<?= $c['id'] ?>" <?= $v('competition_id')===(string)$c['id']?'selected':'' ?>><?= ba_e($c['name']) ?></option><?php endforeach; ?></select></label>
<?php ba_field('Evenement','event_name', $_POST['event_name'] ?? ($existing['event_name'] ?? ''),'text','maxlength="150"'); ?>
<?php ba_field('Ronde','round_name', $_POST['round_name'] ?? ($existing['round_name'] ?? ''),'text','maxlength="100"'); ?>
<?php ba_field('Oliepatroon','oil_pattern', $_POST['oil_pattern'] ?? ($existing['oil_pattern'] ?? ''),'text','maxlength="120"'); ?>
<?php ba_field('Gebruikte bowlingbal','ball_name', $_POST['ball_name'] ?? ($existing['ball_name'] ?? ''),'text','maxlength="120"'); ?>
</div><label class="field">Opmerkingen<textarea name="notes" maxlength="1000" rows="3"><?= $v('notes') ?></textarea></label>
<label class="check"><input type="checkbox" name="is_public" value="1" <?= (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ? !empty($_POST['is_public']) : !empty($existing['is_public'] ?? false)) ? 'checked':'' ?>> Deze serie mag openbaar zijn (alleen als mijn profiel ook op openbaar staat).</label>
</section><section class="card"><p class="eyebrow">02 / SCORES</p><h2>Jouw games</h2><p class="muted">Kies per game: eindscore of frame-invoer. Bij frames voer je het aantal omgegooide pins per worp in, met extra worp(en) in frame 10 waar nodig.</p><div id="games"></div><div class="actions"><button type="button" class="button secondary" id="addGame">+ NOG EEN GAME</button><span id="liveStats" aria-live="polite">0 games · 0 pins</span></div></section><div class="actions"><button class="button" type="submit">SERIE OPSLAAN ↗</button><a href="<?= ba_e(ba_url('score/')) ?>">Annuleren</a></div></form>
<?php if ($id): ?><form method="post" onsubmit="return confirm('Deze serie definitief verwijderen?');" class="delete-form"><input type="hidden" name="my_post_key" value="<?= ba_e(ba_csrf()) ?>"><input type="hidden" name="action" value="delete"><button type="submit" class="button danger">Serie verwijderen</button></form><?php endif; ?>
<script>window.BA_INITIAL = <?= json_encode(array_values($initial),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;</script>
<script src="<?= ba_e(ba_url('score/assets/score-entry.js')) ?>" defer></script>
<?php ba_footer(); ?>
