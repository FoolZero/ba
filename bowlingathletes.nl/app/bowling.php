<?php
declare(strict_types=1);
/** Parse ten frame fields, each comma-separated (e.g. 10 or 7,3). */
function bowling_score(array $fields): array {
    if (count($fields) !== 10) throw new InvalidArgumentException('Vul precies 10 frames in.');
    $frames = [];
    foreach (array_values($fields) as $i => $field) {
        if (!is_string($field) || !preg_match('/^\s*(?:\d{1,2}\s*,\s*){0,2}\d{1,2}\s*$/', $field)) {
            throw new InvalidArgumentException('Ongeldige invoer bij frame ' . ($i + 1) . '. Gebruik bijvoorbeeld 10 of 7,3.');
        }
        $rolls = array_map('intval', preg_split('/\s*,\s*/', trim($field)));
        foreach ($rolls as $v) if ($v < 0 || $v > 10) throw new InvalidArgumentException('Een worp moet tussen 0 en 10 liggen.');
        if ($i < 9) {
            if ($rolls[0] === 10 && count($rolls) !== 1) throw new InvalidArgumentException('Een strike in frame 1-9 bevat één worp.');
            if ($rolls[0] !== 10 && (count($rolls) !== 2 || $rolls[0] + $rolls[1] > 10)) throw new InvalidArgumentException('Frame ' . ($i + 1) . ' heeft twee geldige worpen nodig.');
        } else {
            $n = count($rolls); $a = $rolls[0]; $b = $rolls[1] ?? -1; $c = $rolls[2] ?? -1;
            if ($n < 2) throw new InvalidArgumentException('Het tiende frame heeft ten minste twee worpen.');
            if ($a === 10) {
                if ($n !== 3 || ($b < 10 && $b + $c > 10)) throw new InvalidArgumentException('Bonusworpen in frame 10 zijn ongeldig.');
            } elseif ($a + $b === 10) {
                if ($n !== 3) throw new InvalidArgumentException('Bij een spare hoort een bonusworp in frame 10.');
            } elseif ($a + $b > 10 || $n !== 2) {
                throw new InvalidArgumentException('Ongeldige worpen in frame 10.');
            }
        }
        $frames[] = $rolls;
    }
    $flat = array_merge(...$frames); $cursor = 0; $score = 0;
    for ($i = 0; $i < 10; $i++) {
        if ($i === 9) { $score += array_sum($frames[9]); break; }
        $a = $flat[$cursor];
        if ($a === 10) { $score += 10 + $flat[$cursor+1] + $flat[$cursor+2]; $cursor++; }
        else {
            $b = $flat[$cursor+1];
            $score += ($a + $b === 10) ? 10 + $flat[$cursor+2] : $a + $b;
            $cursor += 2;
        }
    }
    if ($score > 300) throw new InvalidArgumentException('De totaalscore is onmogelijk.');
    return ['score' => $score, 'frames' => $frames];
}
