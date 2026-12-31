<?php
declare(strict_types=1);
// Run only through tools/upgrade.php with an existing DB config and explicit CLI.
// Target only the configured Bowling Athletes score database, never the MyBB DB.
function upgrade_pins_column(PDO $db): void {
    $q = $db->prepare('SELECT DATA_TYPE, IS_NULLABLE, ORDINAL_POSITION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
    $q->execute(['ba_games', 'frames_json']);
    $frames = $q->fetch(PDO::FETCH_ASSOC);
    if ($frames === false) {
        throw new RuntimeException('ba_games.frames_json ontbreekt; controleer eerst de score-database.');
    }
    $q->execute(['ba_games', 'pins_json']);
    $column = $q->fetch(PDO::FETCH_ASSOC);
    if ($column === false) {
        $db->exec('ALTER TABLE ba_games ADD COLUMN pins_json LONGTEXT NULL AFTER frames_json');
    } elseif (in_array($column['DATA_TYPE'], ['text', 'longtext'], true)
        && ($column['DATA_TYPE'] !== 'longtext' || $column['IS_NULLABLE'] !== 'YES'
            || (int)$column['ORDINAL_POSITION'] !== (int)$frames['ORDINAL_POSITION'] + 1)) {
        // Previous 2.1 packages used TEXT and put the column at the end of ba_games.
        // Widen/reposition without removing stored pin data; a correct column is left alone.
        $db->exec('ALTER TABLE ba_games MODIFY COLUMN pins_json LONGTEXT NULL AFTER frames_json');
    } elseif ($column['DATA_TYPE'] !== 'longtext') {
        throw new RuntimeException('ba_games.pins_json heeft een onverwacht kolomtype; voer geen automatische wijziging uit.');
    }
}
function upgrade_database(PDO $db): void {
    upgrade_pins_column($db);
    $columns=[
      'ba_centers'=>['city'=>"ALTER TABLE ba_centers ADD city VARCHAR(120) NOT NULL DEFAULT ''",'country'=>"ALTER TABLE ba_centers ADD country CHAR(2) NOT NULL DEFAULT 'NL'",'source_url'=>"ALTER TABLE ba_centers ADD source_url VARCHAR(500) NULL",'added_by'=>"ALTER TABLE ba_centers ADD added_by BIGINT UNSIGNED NULL"],
      'ba_sessions'=>['activity_id'=>"ALTER TABLE ba_sessions ADD activity_id INT UNSIGNED NULL",'pattern_id'=>"ALTER TABLE ba_sessions ADD pattern_id INT UNSIGNED NULL",'visibility'=>"ALTER TABLE ba_sessions ADD visibility ENUM('private','public') NOT NULL DEFAULT 'public'"],
      'ba_games'=>['lane_number'=>"ALTER TABLE ba_games ADD lane_number SMALLINT UNSIGNED NULL"]
    ];
    foreach($columns as $table=>$defs) foreach($defs as $col=>$sql) {
      $q=$db->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');$q->execute([$table,$col]);
      if(!(int)$q->fetchColumn())$db->exec($sql);
    }
    // Existing account choices remain unchanged; only the default for NEW accounts changes.
    $db->exec("ALTER TABLE ba_users MODIFY visibility ENUM('private','public') NOT NULL DEFAULT 'public'");
    // Preserve old center name uniqueness until the new composite key is created.
    // This migrates the previous global uniqueness to (name,city,country).
    $schema=file_get_contents(__DIR__.'/schema.sql');
    foreach (explode(';',$schema) as $sql) { $sql=trim($sql); if(str_starts_with($sql,'CREATE TABLE IF NOT EXISTS'))$db->exec($sql); }
    $idx=$db->query("SELECT index_name,column_name,seq_in_index FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='ba_centers' ORDER BY index_name,seq_in_index")->fetchAll(PDO::FETCH_ASSOC);
    $keys=[];foreach($idx as $i)$keys[$i['index_name']][]=$i['column_name'];
    if(!isset($keys['center_place'])) $db->exec('ALTER TABLE ba_centers ADD UNIQUE KEY center_place (name,city,country)');
    foreach($keys as $key=>$cols)if($key!=='center_place'&&$key!=='PRIMARY'&&$cols===['name']){$db->exec('ALTER TABLE ba_centers DROP INDEX `'.str_replace('`','``',$key).'`');}
    $db->exec("ALTER TABLE ba_sessions MODIFY kind ENUM('training','competition') NOT NULL DEFAULT 'competition'");
    require_once __DIR__.'/catalog.php';seed_catalog($db);
    // Backfill existing legacy training as training, competition as Huisleague. Do not overwrite edits.
    $db->exec("UPDATE ba_sessions SET activity_id=(SELECT id FROM ba_activities WHERE name='Training') WHERE activity_id IS NULL AND kind='training'");
    $db->exec("UPDATE ba_sessions SET activity_id=(SELECT id FROM ba_activities WHERE name='Huisleague') WHERE activity_id IS NULL AND kind='competition'");
    // Historical sessions retain their original privacy; if account was private, preserve it.
    $db->exec("UPDATE ba_sessions s JOIN ba_users u ON u.id=s.user_id SET s.visibility='private' WHERE u.visibility='private'");
}
