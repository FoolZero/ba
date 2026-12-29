<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
 $season = ba_season(); $rank = ba_leaderboards(ba_db(), $season);
$names = ba_names(array_column($rank, 'uid'));
$seasonRows = ba_db()->query('SELECT DISTINCT YEAR(played_on) - (MONTH(played_on) < 9) AS year FROM ba20_series WHERE played_on IS NOT NULL ORDER BY year DESC')->fetchAll();
$years = array_unique(array_merge([$season],array_map(fn($r) => (int)$r['year'], $seasonRows)));
rsort($years);
$metrics = ['average' => 'Hoogste gemiddelde', 'highest' => 'Hoogste game', 'series3' => 'Beste 3-gameserie', 'over200' => 'Meeste 200+ games', 'games' => 'Meeste games'];
ba_layout('Ranglijsten', 'ranglijsten.php');
?>
<section class="hero"><p class="eyebrow">// BOWLING ATHLETES COMMUNITY</p><h1>RANG<em>LIJSTEN.</em></h1><p>Alleen games die bowlers zelf openbaar delen. Privé-scores tellen niet mee.</p></section>
<form method="get" class="toolbar"><label for="season">SEIZOEN</label><select id="season" name="season"><?php foreach ($years as $year): ?><option value="<?= $year ?>" <?= $year === $season ? 'selected' : '' ?>><?= $year ?> / <?= $year+1 ?></option><?php endforeach; ?></select><button class="button secondary">TONEN</button></form>
<?php if (!$rank): ?><section class="card"><h2>Nog geen openbare scores</h2><p class="muted">Zodra bowlers hun profiel én hun series openbaar maken, verschijnen hun resultaten hier.</p></section><?php endif; ?>
<div class="two-cols">
<?php foreach ($metrics as $key => $label): $sorted = $rank; usort($sorted, fn($a,$b) => ($b[$key] ?? -1) <=> ($a[$key] ?? -1) ?: $a['uid'] <=> $b['uid']); ?>
<section class="card"><p class="eyebrow">// <?= ba_e($label) ?></p><h2><?= ba_e($label) ?></h2><div class="records">
<?php $place = 0; foreach ($sorted as $u): if ($key === 'series3' && $u['series3'] === null) continue; $place++; if ($place > 20) break; ?><div><span><b><?= $place ?>.</b> <a href="<?= ba_e(ba_url('score/profiel.php')) ?>?uid=<?= $u['uid'] ?>"><?= ba_e($names[$u['uid']] ?? ('Bowler ' . $u['uid'])) ?></a></span><b><?= $key === 'average' ? ba_num($u[$key]) : (int)$u[$key] ?></b></div><?php endforeach; ?>
</div></section>
<?php endforeach; ?></div>
<?php ba_footer(); ?>
