<?php
declare(strict_types=1);
function seed_catalog(PDO $db): void {
    $base=__DIR__.'/seeds/';
    $q=$db->prepare('INSERT IGNORE INTO ba_centers (name,city,country,source_url) VALUES (?,?,?,?)');
    foreach (csv_rows($base.'centers.csv') as $r) $q->execute([$r['name'],$r['city'],$r['country'],$r['source_url']]);
    $q=$db->prepare('INSERT IGNORE INTO ba_patterns (name,brand,length_ft,ratio,source_url) VALUES (?,?,?,?,?)');
    foreach (csv_rows($base.'patterns.csv') as $r) $q->execute([$r['name'],$r['brand'],$r['length_ft']!==''?$r['length_ft']:null,$r['ratio']!==''?$r['ratio']:null,$r['source_url']]);
    $q=$db->prepare('INSERT IGNORE INTO ba_activities (name,weight) VALUES (?,?)');
    foreach ([['Training',0],['Huisleague',1],['Nationale League',4],['Toernooien',4]] as $row) $q->execute($row);
    $q=$db->prepare('INSERT IGNORE INTO ba_settings (setting_key,numeric_value) VALUES (?,?)');
    foreach ([['sport_limit',4],['challenge_limit',8]] as $row) $q->execute($row);
}
function csv_rows(string $file): Generator {
    $f=fopen($file,'rb'); if (!$f) throw new RuntimeException('Catalogus ontbreekt.');
    try {$keys=fgetcsv($f,0,',','"','');while(($vals=fgetcsv($f,0,',','"',''))!==false){ if(count($vals)===count($keys)) yield array_combine($keys,$vals); }}
    finally {fclose($f);}
}
function ratio_class(?float $ratio, bool $training, float $sport, float $challenge): string {
    if($training) return 'Training';
    if($ratio===null) return 'Onbekend';
    return $ratio<$sport ? 'Sport' : ($ratio<$challenge ? 'Challenge' : 'Recreational');
}
function ratio_limits(): array {
    $vals=all('SELECT setting_key,numeric_value FROM ba_settings'); $map=array_column($vals,'numeric_value','setting_key');
    return [(float)($map['sport_limit']??4),(float)($map['challenge_limit']??8)];
}
function pattern_class(array $p): string { [$sport,$challenge]=ratio_limits();return ratio_class($p['ratio']===null?null:(float)$p['ratio'],(bool)$p['training_override'],$sport,$challenge); }
function lookup_catalog(string $table, string $label): ?int {
    if(trim($label)==='') return null;
    if($table==='ba_centers') $items=all('SELECT id,name,city,country FROM ba_centers');
    elseif($table==='ba_patterns') $items=all('SELECT id,name,brand FROM ba_patterns');
    else throw new LogicException('Ongeldige catalogus.');
    foreach($items as $i) if (hash_equals(catalog_label($table,$i),$label)) return (int)$i['id'];
    throw new InvalidArgumentException('Selecteer een bestaande suggestie of voeg eerst het item toe via de catalogus.');
}
function catalog_label(string $table,array $item): string {
    return $table==='ba_centers' ? $item['name'].' — '.$item['city'].' ('.$item['country'].')' : $item['name'].' — '.$item['brand'];
}
function catalog_input(string $table,string $name,string $title,array $items,?int $selected): void {
    $list=$table==='ba_centers'?'centers-options':'patterns-options'; $value='';
    foreach($items as $i) if((int)$i['id']===$selected) $value=catalog_label($table,$i);
    echo '<label>'.h($title).'<input name="'.h($name).'" list="'.$list.'" value="'.h($value).'" autocomplete="off" placeholder="Begin met typen…"></label><datalist id="'.$list.'">';
    foreach($items as $i) echo '<option value="'.h(catalog_label($table,$i)).'"></option>';
    echo '</datalist>';
}
function validated_catalog_name(mixed $raw,int $max): string { if(!is_string($raw))throw new InvalidArgumentException('Ongeldige naam.'); $n=trim($raw);if(mb_strlen($n)<2||mb_strlen($n)>$max)throw new InvalidArgumentException('Naam moet 2-'.$max.' tekens bevatten.'); return $n; }
function validated_ratio(mixed $raw): ?float { if($raw===null||$raw==='')return null; if(!is_scalar($raw)||!is_numeric((string)$raw)||!is_finite((float)$raw)||(float)$raw<0||(float)$raw>999.99)throw new InvalidArgumentException('Ratio tussen 0 en 999,99.'); return (float)$raw; }
function validated_length(mixed $raw): ?float { if($raw===null||$raw==='') return null; if(!is_scalar($raw)||!is_numeric((string)$raw)||(float)$raw<1||(float)$raw>100)throw new InvalidArgumentException('Ongeldige patroonlengte.');return (float)$raw; }
function validated_source(mixed $raw): ?string { $s=trim((string)$raw); if($s==='')return null; if(strlen($s)>500||!filter_var($s,FILTER_VALIDATE_URL)||!in_array(strtolower(parse_url($s,PHP_URL_SCHEME)??''),['http','https'],true))throw new InvalidArgumentException('Ongeldige bron-URL.'); return $s; }
