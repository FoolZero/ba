<?php
declare(strict_types=1);
function ba_validate_game(array $raw): array
{
    $mode = $raw['mode'] ?? 'final';
    if ($mode === 'final') {
        $val = $raw['pins'] ?? null;
        if ((!is_string($val) && !is_int($val)) || !preg_match('/^(?:300|[12]?[0-9]{1,2})$/D', (string)$val) || (int)$val > 300) {
            throw new InvalidArgumentException('Eindscore: geef een geheel getal tussen 0 en 300.');
        }
        return ['mode' => 'final', 'pins' => (int)$val, 'frames_json' => null];
    }
    if ($mode !== 'frames') throw new InvalidArgumentException('Ongeldige invoermethode.');
    $frames = $raw['frames'] ?? null;
    if (!is_array($frames)) throw new InvalidArgumentException('Voer alle tien frames in.');
    $score = ba_score_frames($frames);
    return ['mode' => 'frames', 'pins' => $score, 'frames_json' => json_encode($frames, JSON_THROW_ON_ERROR)];
}
function ba_validate_series(array $data): array
{
    $date = $data['played_on'] ?? null;
    if (!is_string($date)) throw new InvalidArgumentException('Datum ontbreekt.');
    ba_season_year($date);
    $kind = $data['kind'] ?? 'training';
    if (!in_array($kind, ['training', 'competition'], true)) throw new InvalidArgumentException('Ongeldige activiteit.');
    $clean = ['played_on' => $date, 'kind' => $kind, 'is_public' => !empty($data['is_public']) ? 1 : 0];
    foreach (['center_id', 'competition_id'] as $field) {
        $v = $data[$field] ?? '';
        if ($v === '' || $v === null) $clean[$field] = null;
        elseif ((!is_string($v) && !is_int($v)) || !preg_match('/^[1-9][0-9]{0,8}$/D', (string)$v)) throw new InvalidArgumentException('Ongeldige keuze.');
        else $clean[$field] = (int)$v;
    }
    foreach (['event_name' => 150, 'round_name' => 100, 'oil_pattern' => 1000, 'ball_name' => 1000, 'notes' => 1000] as $field => $max) {
        $v = $data[$field] ?? '';
        if (!is_string($v) || mb_strlen(trim($v), 'UTF-8') > $max) throw new InvalidArgumentException('Ongeldige of te lange tekst bij ' . $field . '.');
        $clean[$field] = trim($v) ?: null;
    }
    $games = $data['games'] ?? null;
    if (!is_array($games) || count($games) < 1 || count($games) > 100) throw new InvalidArgumentException('Voer 1 tot 100 games per serie in.');
    $clean['games'] = [];
    foreach ($games as $game) {
        if (!is_array($game)) throw new InvalidArgumentException('Ongeldige game.');
        $clean['games'][] = ba_validate_game($game);
    }
    return $clean;
}
function ba_options(PDO $pdo, string $table): array
{
    if (!in_array($table, ['ba20_centers', 'ba20_competitions'], true)) throw new LogicException('Ongeldige tabel.');
    return $pdo->query("SELECT id,name FROM $table WHERE active=1 ORDER BY name")->fetchAll();
}
function ba_preference(PDO $pdo, int $uid): array
{
    $q = $pdo->prepare('SELECT public_scores, bio FROM ba20_preferences WHERE mybb_uid=?');
    $q->execute([$uid]);
    return $q->fetch() ?: ['public_scores' => 0, 'bio' => ''];
}
function ba_set_preference(PDO $pdo, int $uid, bool $public, string $bio): void
{
    if (mb_strlen($bio, 'UTF-8') > 500) throw new InvalidArgumentException('Profieltekst mag maximaal 500 tekens bevatten.');
    $q = $pdo->prepare('INSERT INTO ba20_preferences(mybb_uid,public_scores,bio) VALUES(?,?,?) ON DUPLICATE KEY UPDATE public_scores=VALUES(public_scores), bio=VALUES(bio)');
    $q->execute([$uid, (int)$public, trim($bio)]);
}
function ba_store_series(PDO $pdo, int $uid, array $data, ?int $id = null): int
{
    if ($id !== null) {
        $check = $pdo->prepare('SELECT id FROM ba20_series WHERE id=? AND mybb_uid=?');
        $check->execute([$id, $uid]);
        if (!$check->fetch()) throw new RuntimeException('Serie niet gevonden of geen toegang.');
    }
    // FK rejects nonexisting center/competition; reject inactive selections proactively.
    foreach (['center_id' => 'ba20_centers', 'competition_id' => 'ba20_competitions'] as $field => $table) {
        if ($data[$field] !== null) {
            $check = $pdo->prepare("SELECT id FROM $table WHERE id=? AND active=1");
            $check->execute([$data[$field]]);
            if (!$check->fetch()) throw new InvalidArgumentException('Geselecteerd centrum of competitie bestaat niet (meer).');
        }
    }
    $pdo->beginTransaction();
    try {
        $fields = ['played_on','kind','center_id','competition_id','event_name','round_name','oil_pattern','ball_name','notes','is_public'];
        $params = array_map(fn($f) => $data[$f], $fields);
        if ($id === null) {
            $q = $pdo->prepare('INSERT INTO ba20_series(mybb_uid,' . implode(',', $fields) . ') VALUES(?,' . implode(',', array_fill(0, count($fields), '?')) . ')');
            $q->execute(array_merge([$uid], $params)); $id = (int)$pdo->lastInsertId();
        } else {
            $q = $pdo->prepare('UPDATE ba20_series SET ' . implode(',', array_map(fn($f) => $f . '=?', $fields)) . ' WHERE id=? AND mybb_uid=?');
            $q->execute(array_merge($params, [$id, $uid]));
            $q = $pdo->prepare('DELETE FROM ba20_games WHERE series_id=?'); $q->execute([$id]);
        }
        $q = $pdo->prepare('INSERT INTO ba20_games(series_id,game_number,pins,entry_mode,frames_json) VALUES(?,?,?,?,?)');
        foreach ($data['games'] as $i => $game) $q->execute([$id, $i + 1, $game['pins'], $game['mode'], $game['frames_json']]);
        $pdo->commit(); return $id;
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
}
function ba_load_series(PDO $pdo, ?int $uid, ?int $season, bool $publicOnly = false): array
{
    $sql = 'SELECT s.*, c.name AS center_name, co.name AS competition_name FROM ba20_series s LEFT JOIN ba20_centers c ON c.id=s.center_id LEFT JOIN ba20_competitions co ON co.id=s.competition_id';
    $where = []; $args = [];
    if ($uid !== null) { $where[] = 's.mybb_uid=?'; $args[] = $uid; }
    if ($season !== null) {
        $where[] = 's.played_on>=? AND s.played_on<?';
        array_push($args, sprintf('%04d-09-01', $season), sprintf('%04d-09-01', $season+1));
    }
    if ($publicOnly) {
        $where[] = 's.is_public=1 AND EXISTS(SELECT 1 FROM ba20_preferences p WHERE p.mybb_uid=s.mybb_uid AND p.public_scores=1)';
    }
    if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
    $sql .= ' ORDER BY s.played_on DESC,s.id DESC';
    $q = $pdo->prepare($sql); $q->execute($args);
    $out = [];
    foreach ($q as $row) { $row['games'] = []; $row['details'] = []; $out[(int)$row['id']] = $row; }
    if (!$out) return [];
    $ids = array_keys($out);
    // Fixed chunks avoid max bind count issues.
    foreach (array_chunk($ids, 400) as $chunk) {
        $g = $pdo->prepare('SELECT series_id,game_number,pins,entry_mode,frames_json FROM ba20_games WHERE series_id IN (' . implode(',', array_fill(0, count($chunk), '?')) . ') ORDER BY series_id,game_number');
        $g->execute($chunk);
        foreach ($g as $game) {
            $sid = (int)$game['series_id']; $out[$sid]['games'][] = (int)$game['pins'];
            $out[$sid]['details'][] = ['mode' => $game['entry_mode'], 'pins' => (int)$game['pins'], 'frames' => $game['frames_json'] ? json_decode($game['frames_json'], true) : null];
        }
    }
    return array_values($out);
}
function ba_one_series(PDO $pdo, int $id, int $owner): ?array
{
    $q = $pdo->prepare('SELECT id FROM ba20_series WHERE id=? AND mybb_uid=?');
    $q->execute([$id, $owner]);
    if (!$q->fetch()) return null;
    foreach (ba_load_series($pdo, $owner, null) as $s) if ((int)$s['id'] === $id) return $s;
    return null;
}
function ba_delete_series(PDO $pdo, int $id, int $uid): void
{
    $q = $pdo->prepare('DELETE FROM ba20_series WHERE id=? AND mybb_uid=?'); $q->execute([$id,$uid]);
}
function ba_leaderboards(PDO $pdo, int $season): array
{
    // Privacy barrier applied in SQL, also to ranking counts and averages.
    $q = $pdo->prepare('SELECT s.mybb_uid,g.pins,s.id AS series_id,g.game_number FROM ba20_series s JOIN ba20_games g ON g.series_id=s.id JOIN ba20_preferences p ON p.mybb_uid=s.mybb_uid AND p.public_scores=1 WHERE s.is_public=1 AND s.played_on>=? AND s.played_on<? ORDER BY s.mybb_uid,s.id,g.game_number');
    $q->execute([sprintf('%04d-09-01',$season),sprintf('%04d-09-01',$season+1)]);
    $users = []; $series = [];
    foreach ($q as $row) {
        $uid = (int)$row['mybb_uid']; $pins = (int)$row['pins']; $sid = (int)$row['series_id'];
        $users[$uid] ??= ['uid'=>$uid, 'games'=>0,'pins'=>0,'highest'=>0,'over200'=>0,'series3'=>null];
        $users[$uid]['games']++; $users[$uid]['pins'] += $pins;
        $users[$uid]['highest'] = max($users[$uid]['highest'], $pins);
        $users[$uid]['over200'] += ($pins >= 200 ? 1 : 0);
        $series[$uid][$sid][] = $pins;
    }
    foreach ($users as $uid => &$u) {
        $u['average'] = $u['pins'] / $u['games'];
        foreach ($series[$uid] as $games) for ($i=0; $i+3<=count($games);$i++) {
            $total = array_sum(array_slice($games,$i,3));
            $u['series3'] = max($u['series3'] ?? 0,$total);
        }
    }
    unset($u);
    return array_values($users);
}
