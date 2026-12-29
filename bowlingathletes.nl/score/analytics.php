<?php
declare(strict_types=1);

/** Ten-pin scoring. Each of the 10 frames contains actual pinfalls, not symbols. */
function ba_score_frames(array $frames): int
{
    if (count($frames) !== 10 || array_keys($frames) !== range(0, 9)) {
        throw new InvalidArgumentException('Een game heeft precies tien frames nodig.');
    }
    $rolls = [];
    $offsets = [];
    foreach ($frames as $i => $frame) {
        if (!is_array($frame) || array_keys($frame) !== range(0, count($frame) - 1)) {
            throw new InvalidArgumentException('Ongeldige worpen in frame ' . ($i + 1) . '.');
        }
        $pins = [];
        foreach ($frame as $roll) {
            if (!is_int($roll) && (!is_string($roll) || !preg_match('/^(?:10|[0-9])$/D', $roll))) {
                throw new InvalidArgumentException('Frame ' . ($i + 1) . ': gebruik gehele pinwaarden 0 t/m 10.');
            }
            $v = (int)$roll;
            if ($v < 0 || $v > 10) {
                throw new InvalidArgumentException('Frame ' . ($i + 1) . ': ongeldige pinwaarde.');
            }
            $pins[] = $v;
        }
        $n = count($pins);
        if ($i < 9) {
            if (($pins[0] ?? -1) === 10) {
                if ($n !== 1) throw new InvalidArgumentException('Strike: één worp in frame ' . ($i + 1) . '.');
            } elseif ($n !== 2 || $pins[0] + $pins[1] > 10) {
                throw new InvalidArgumentException('Frame ' . ($i + 1) . ': twee geldige worpen vereist.');
            }
        } else {
            if ($n < 2 || $n > 3) throw new InvalidArgumentException('Frame 10: twee of drie worpen vereist.');
            $bonus = ($pins[0] === 10 || $pins[0] + $pins[1] === 10);
            if (($bonus && $n !== 3) || (!$bonus && $n !== 2)) {
                throw new InvalidArgumentException('Frame 10: controleer de bonusworp.');
            }
            if ($pins[0] !== 10 && $pins[0] + $pins[1] > 10) {
                throw new InvalidArgumentException('Frame 10: teveel pins in de eerste twee worpen.');
            }
            if ($pins[0] === 10 && $pins[1] !== 10 && $pins[1] + $pins[2] > 10) {
                throw new InvalidArgumentException('Frame 10: teveel pins na de tweede worp.');
            }
        }
        $offsets[] = count($rolls);
        array_push($rolls, ...$pins);
    }
    $score = 0;
    for ($i = 0; $i < 9; $i++) {
        $a = $offsets[$i];
        if ($rolls[$a] === 10) $score += 10 + $rolls[$a + 1] + $rolls[$a + 2];
        elseif ($rolls[$a] + $rolls[$a + 1] === 10) $score += 10 + $rolls[$a + 2];
        else $score += $rolls[$a] + $rolls[$a + 1];
    }
    $score += array_sum($frames[9]);
    return $score;
}

function ba_season_year(string $date): int
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date) throw new InvalidArgumentException('Ongeldige datum.');
    return (int)$d->format('Y') - ((int)$d->format('n') < 9 ? 1 : 0);
}

function ba_stats(array $series): array
{
    $scores = []; $totals = []; $best = [3 => null, 4 => null, 5 => null, 6 => null];
    $training = []; $competition = []; $center = []; $timeline = [];
    foreach ($series as $s) {
        $games = array_map('intval', $s['games'] ?? []);
        if (!$games) continue;
        array_push($scores, ...$games);
        $totals[] = array_sum($games);
        foreach ([3, 4, 5, 6] as $n) {
            for ($i = 0; $i <= count($games) - $n; $i++) {
                $sum = array_sum(array_slice($games, $i, $n));
                if ($best[$n] === null || $sum > $best[$n]) $best[$n] = $sum;
            }
        }
        $kind = ($s['kind'] ?? 'training') === 'competition' ? 'competition' : 'training';
        foreach ($games as $v) { if ($kind === 'competition') $competition[] = $v; else $training[] = $v; }
        $name = (string)($s['center_name'] ?? 'Onbekend centrum');
        foreach ($games as $v) $center[$name][] = $v;
        $timeline[] = ['date' => $s['played_on'], 'avg' => round(array_sum($games) / count($games), 2)];
    }
    usort($timeline, fn($a, $b) => strcmp($a['date'], $b['date']));
    $sum = array_sum($scores); $n = count($scores);
    return [
        'games' => $n, 'series' => count($totals), 'pins' => $sum,
        'average' => $n ? $sum / $n : null,
        'highest' => $n ? max($scores) : null, 'lowest' => $n ? min($scores) : null,
        'best' => $best, 'over200' => count(array_filter($scores, fn($x) => $x >= 200)),
        'training_avg' => $training ? array_sum($training) / count($training) : null,
        'competition_avg' => $competition ? array_sum($competition) / count($competition) : null,
        'centers' => array_map(fn($arr) => ['games' => count($arr), 'average' => array_sum($arr) / count($arr)], $center),
        'timeline' => $timeline,
    ];
}
