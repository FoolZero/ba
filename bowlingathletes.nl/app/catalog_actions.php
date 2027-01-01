<?php
declare(strict_types=1);
function catalog_action(string $page): void {
    $u=require_user();
    if($page==='center_save') {
        $id=(int)($_POST['id']??0);if($id)admin_only();
        $name=validated_catalog_name($_POST['name']??null,160);$city=validated_catalog_name($_POST['city']??null,120);
        $country=strtoupper(trim((string)($_POST['country']??'NL')));if(!preg_match('/^[A-Z]{2}$/',$country))throw new InvalidArgumentException('Landcode in ISO-formaat (NL, BE, DE, …).');
        $source=validated_source($_POST['source_url']??'');
        if($id){ if(!one('SELECT id FROM ba_centers WHERE id=?',[$id]))throw new InvalidArgumentException('Onbekend centrum.');stmt('UPDATE ba_centers SET name=?,city=?,country=?,source_url=? WHERE id=?',[$name,$city,$country,$source,$id]); }
        else stmt('INSERT INTO ba_centers (name,city,country,source_url,added_by) VALUES (?,?,?,?,?)',[$name,$city,$country,$source,$u['id']]);
    } elseif($page==='pattern_save') {
        $id=(int)($_POST['id']??0);if($id)admin_only();
        $name=validated_catalog_name($_POST['name']??null,180);$brand=trim((string)($_POST['brand']??'Overig'));if(!in_array($brand,['Kegel','Brunswick','Overig'],true))throw new InvalidArgumentException('Ongeldig merk.');
        $length=validated_length($_POST['length_ft']??'');$ratio=validated_ratio($_POST['ratio']??'');$training=isset($_POST['training_override'])?1:0;$source=validated_source($_POST['source_url']??'');
        if($id){if(!one('SELECT id FROM ba_patterns WHERE id=?',[$id]))throw new InvalidArgumentException('Onbekend oliepatroon.');stmt('UPDATE ba_patterns SET name=?,brand=?,length_ft=?,ratio=?,training_override=?,source_url=? WHERE id=?',[$name,$brand,$length,$ratio,$training,$source,$id]);}
        else stmt('INSERT INTO ba_patterns (name,brand,length_ft,ratio,training_override,source_url,added_by) VALUES (?,?,?,?,?,?,?)',[$name,$brand,$length,$ratio,$training,$source,$u['id']]);
    } elseif($page==='catalog_delete') {
        admin_only();$type=(string)($_POST['type']??'');$id=(int)($_POST['id']??0);
        $tables=['center'=>'ba_centers','pattern'=>'ba_patterns'];if(!isset($tables[$type])||$id<1)throw new InvalidArgumentException('Onbekend item.');
        if($type==='pattern')stmt('UPDATE ba_sessions SET pattern_id=NULL WHERE pattern_id=?',[$id]);
        stmt('DELETE FROM '.$tables[$type].' WHERE id=?',[$id]);
    } elseif($page==='activity_save') {
        admin_only();$id=(int)($_POST['id']??0);$name=validated_catalog_name($_POST['name']??null,100);$weight=validated_ratio($_POST['weight']??'');if($weight===null)throw new InvalidArgumentException('Gewicht is verplicht.');
        if($id){if(!one('SELECT id FROM ba_activities WHERE id=?',[$id]))throw new InvalidArgumentException('Onbekende activiteit.');stmt('UPDATE ba_activities SET name=?,weight=? WHERE id=?',[$name,$weight,$id]);}
        else stmt('INSERT INTO ba_activities (name,weight) VALUES (?,?)',[$name,$weight]);
    } elseif($page==='activity_delete') {
        admin_only();$id=(int)($_POST['id']??0);if($id<1)throw new InvalidArgumentException('Onbekende activiteit.');
        if((int)(one('SELECT COUNT(*) AS n FROM ba_activities')['n']??0)<=1)throw new InvalidArgumentException('Er moet minstens één activiteit blijven bestaan.');
        if(one('SELECT id FROM ba_sessions WHERE activity_id=? LIMIT 1',[$id]))throw new InvalidArgumentException('Activiteit is gekoppeld aan scores. Wijzig het gewicht of de naam in plaats van verwijderen.');
        stmt('DELETE FROM ba_activities WHERE id=?',[$id]);
    } elseif($page==='ratio_save') {
        admin_only();$sport=validated_ratio($_POST['sport_limit']??'');$challenge=validated_ratio($_POST['challenge_limit']??'');
        if($sport===null||$challenge===null||$sport<=0||$challenge<=$sport)throw new InvalidArgumentException('De challenge-grens moet groter zijn dan de sportgrens, beide positief.');
        stmt("UPDATE ba_settings SET numeric_value=? WHERE setting_key='sport_limit'",[$sport]);stmt("UPDATE ba_settings SET numeric_value=? WHERE setting_key='challenge_limit'",[$challenge]);
    } else throw new InvalidArgumentException('Onbekende catalogusactie.');
    flash('Wijziging opgeslagen.');go(in_array($page,['center_save','pattern_save'],true)?($id?'admin_catalog':'catalog'):($page==='catalog_delete'?'admin_catalog':'admin'));
}
