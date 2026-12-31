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

/** Validate optional physical pinfall per frame; null means the roll numbers have no known pin positions. */
function bowling_validate_pins(string $json, array $frames): array {
    try { $data=json_decode($json,true,32,JSON_THROW_ON_ERROR); }
    catch (JsonException $e) { throw new InvalidArgumentException('Ongeldige pinposities.'); }
    // 2.1 compatibility: older saves contain a bare array of layouts;
    // updated saves additionally carry foul indices, without changing numeric scoring.
    $fouls=[];
    if (!is_array($data)) throw new InvalidArgumentException('Ongeldige pinposities.');
    $hasMetadata=!array_is_list($data);
    if ($hasMetadata) {
        if (!isset($data['layouts'],$data['fouls']) || !is_array($data['layouts']) || !is_array($data['fouls'])) {
            throw new InvalidArgumentException('Ongeldige pin- of foulgegevens.');
        }
        $fouls=$data['fouls'];
        $data=$data['layouts'];
    }
    if (!is_array($data) || !array_is_list($data) || count($data)!==10) throw new InvalidArgumentException('Pinposities moeten 10 frames bevatten.');
    if ($hasMetadata && (!array_is_list($fouls) || count($fouls)!==10)) throw new InvalidArgumentException('Foulgegevens moeten 10 frames bevatten.');
    foreach ($data as $f=>$layouts) {
        if ($hasMetadata && $fouls[$f]!==null) {
            $flags=$fouls[$f];
            if (!is_array($flags) || !array_is_list($flags) || count(array_unique($flags))!==count($flags)) throw new InvalidArgumentException('Ongeldige foulgegevens in frame '.($f+1).'.');
            foreach ($flags as $r) {
                if (!is_int($r) || $r<0 || $r>=count($frames[$f]) || $frames[$f][$r]!==0 || $layouts===null) {
                    throw new InvalidArgumentException('Een foul moet een geregistreerde nulworp zijn in frame '.($f+1).'.');
                }
            }
        }
        if ($layouts===null) continue;
        if (!is_array($layouts) || !array_is_list($layouts) || count($layouts)!==count($frames[$f])) throw new InvalidArgumentException('Pinposities komen niet overeen met frame '.($f+1).'.');
        $seen=[];
        foreach ($layouts as $roll=>$pins) {
            if (!is_array($pins) || !array_is_list($pins) || count($pins)!==$frames[$f][$roll]) throw new InvalidArgumentException('Het aantal omgevallen pins klopt niet in frame '.($f+1).'.');
            // Frame 10 starts a new rack after a strike or spare (also after two strikes).
            $newRack=$roll===0 || ($f===9 && ($roll===1 && count($layouts[0])===10 || $roll===2 && (count($layouts[1])===10 || count($layouts[0])<10 && count($layouts[0])+count($layouts[1])===10)));
            if ($newRack) $seen=[];
            foreach ($pins as $pin) {
                if (!is_int($pin) || $pin<1 || $pin>10 || in_array($pin,$seen,true)) throw new InvalidArgumentException('Dubbele of ongeldige pin in frame '.($f+1).'.');
                $seen[]=$pin;
            }
        }
    }
    return $hasMetadata ? ['layouts'=>$data, 'fouls'=>$fouls] : $data;
}
