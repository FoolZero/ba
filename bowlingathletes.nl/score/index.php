<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
$uid = ba_auth(); $pdo = ba_db(); $season = ba_season();
$series = ba_load_series($pdo, $uid, $season); $all = ba_load_series($pdo, $uid, null);
$stats = ba_stats($series); $career = ba_stats($all);
$seasons = $pdo->query('SELECT start_year,label FROM ba20_seasons WHERE active=1 ORDER BY start_year DESC')->fetchAll();
ba_layout('Mijn scores', 'index.php');
?>
<section class="hero"><p class="eyebrow">// JOUW SCORETRACKER</p><div class="hero-row"><div><h1>MIJN <em>SCORES.</em></h1><p>Elke game telt. Volg je progressie, records en seizoenen.</p></div><a class="button" href="<?= ba_e(ba_url('score/nieuw.php')) ?>">+ NIEUWE SERIE ↗</a></div></section>
<?php if (isset($_GET['saved'])): ?><div class="notice">Je serie is opgeslagen.</div><?php endif; ?>
<div class="toolbar"><form method="get"><label for="season">BOWLINGSEIZOEN</label><select id="season" name="season" onchange="this.form.submit()">
<?php
$options = [$season => $season . ' / ' . ($season+1)];
foreach ($all as $s) { $yr = ba_season_year($s['played_on']); $options[$yr] = $yr . ' / ' . ($yr+1); }
foreach ($seasons as $row) $options[(int)$row['start_year']] = $row['label'];
foreach (array_keys($options) as $year) if ($year >= 2000 && $year <= 2100) {
    echo '<option value="' . $year . '"' . ($season === $year ? ' selected' : '') . '>' . ba_e($options[$year]) . '</option>';
}
?></select></form><span>1 september – 31 augustus</span><a href="?season=<?= $season-1 ?>">← Vorig</a><a href="?season=<?= $season+1 ?>">Volgend →</a></div>
<div class="metrics">
<div class="metric"><small>GEMIDDELDE</small><strong><?= ba_num($stats['average']) ?></strong><span>per game · seizoen</span></div>
<div class="metric"><small>GESPEELDE GAMES</small><strong><?= $stats['games'] ?></strong><span><?= $stats['series'] ?> series</span></div>
<div class="metric"><small>HOOGSTE GAME</small><strong><?= $stats['highest'] ?? '—' ?></strong><span>persoonlijk seizoensrecord</span></div>
<div class="metric"><small>TOTAAL PINS</small><strong><?= number_format($stats['pins'], 0, ',', '.') ?></strong><span>in dit seizoen</span></div>
</div>
<div class="two-cols"><section class="card"><p class="eyebrow">// PERSOONLIJKE RECORDS</p><h2>Beste series</h2><div class="records">
<?php foreach ($stats['best'] as $n => $best): ?><div><span><?= $n ?> opeenvolgende games</span><b><?= $best ?? '—' ?></b></div><?php endforeach; ?>
</div><p>200+ games: <b><?= $stats['over200'] ?></b> · Laagste game: <b><?= $stats['lowest'] ?? '—' ?></b></p></section>
<section class="card"><p class="eyebrow">// TOTAALOVERZICHT</p><h2>Alle seizoenen</h2><div class="records"><div><span>Games</span><b><?= $career['games'] ?></b></div><div><span>Gemiddelde</span><b><?= ba_num($career['average']) ?></b></div><div><span>Hoogste game</span><b><?= $career['highest'] ?? '—' ?></b></div><div><span>200+ games</span><b><?= $career['over200'] ?></b></div></div></section></div>
<section class="card"><p class="eyebrow">// ONTWIKKELING</p><h2>Gemiddelde door de tijd</h2><div class="chart"><canvas id="trend" role="img" aria-label="Grafiek van het gemiddelde per serie"></canvas></div><p id="noTrend" class="muted" hidden>Nog geen grafiekgegevens.</p><div class="records"><div><span>Trainingen</span><b><?= ba_num($stats['training_avg']) ?></b></div><div><span>Competities</span><b><?= ba_num($stats['competition_avg']) ?></b></div></div></section>
<section class="card"><p class="eyebrow">// STATISTIEKEN</p><h2>Per bowlingcentrum</h2>
<?php if (!$stats['centers']): ?><p class="muted">Nog geen scores voor dit seizoen.</p><?php else: ?><div class="table-scroll"><table><thead><tr><th>Centrum</th><th>Games</th><th>Gemiddelde</th></tr></thead><tbody>
<?php foreach ($stats['centers'] as $name => $values): ?><tr><td><?= ba_e($name) ?></td><td><?= $values['games'] ?></td><td><?= ba_num($values['average']) ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section>
<section class="card"><p class="eyebrow">// GESPEELDE SERIES</p><h2>Mijn series</h2>
<?php if (!$series): ?><p class="muted">Nog geen series in dit seizoen. <a href="<?= ba_e(ba_url('score/nieuw.php')) ?>">Voeg je eerste serie toe ↗</a></p><?php else: ?><div class="table-scroll"><table><thead><tr><th>Datum</th><th>Type / Evenement</th><th>Centrum</th><th>Scores</th><th>Totaal</th><th>Gem.</th><th>Zichtbaar</th><th>Acties</th></tr></thead><tbody>
<?php foreach ($series as $s): $sum = array_sum($s['games']); $count = count($s['games']); ?><tr><td><?= ba_e($s['played_on']) ?></td><td><?= $s['kind'] === 'competition' ? 'Competitie' : 'Training' ?><br><small><?= ba_e($s['event_name'] ?? $s['competition_name'] ?? '') ?></small></td><td><?= ba_e($s['center_name'] ?? '—') ?></td><td><?= ba_e(implode(' · ', $s['games'])) ?></td><td><b><?= $sum ?></b></td><td><?= $count ? ba_num($sum / $count) : '—' ?></td><td><span class="pill"><?= $s['is_public'] ? 'Openbaar*' : 'Privé' ?></span></td><td><a href="<?= ba_e(ba_url('score/nieuw.php')) ?>?id=<?= (int)$s['id'] ?>">Bewerk</a></td></tr><?php endforeach; ?>
</tbody></table></div><small>* Alleen zichtbaar als ook in je profiel openbare scores zijn ingeschakeld.</small><?php endif; ?></section>
<script src="<?= ba_e(ba_url('score/assets/dashboard.js')) ?>" defer></script>
<script>window.BA_TREND = <?= json_encode($stats['timeline'], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;</script>
<?php ba_footer(); ?>
