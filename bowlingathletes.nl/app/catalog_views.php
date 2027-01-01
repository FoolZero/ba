<?php
declare(strict_types=1);
function center_form(?array $item=null): void {
 echo '<form class="panel" method="post" action="'.url('center_save').'">'.csrf_field().'<h3>'.($item?'Centrum aanpassen':'Bowlingcentrum toevoegen').'</h3><input type="hidden" name="id" value="'.(int)($item['id']??0).'"><div class="grid">';
 field('name','Naam','text',$item['name']??'','required maxlength="160"');field('city','Plaats','text',$item['city']??'','required maxlength="120"');field('country','Landcode (NL, BE, DE, …)','text',$item['country']??'NL','required minlength="2" maxlength="2"');field('source_url','Bronwebsite (optioneel)','url',$item['source_url']??'','maxlength="500"');
 echo '</div><button>Opslaan</button></form>';
}
function pattern_form(?array $item=null): void {
 echo '<form class="panel" method="post" action="'.url('pattern_save').'">'.csrf_field().'<h3>'.($item?'Patroon aanpassen':'Oliepatroon toevoegen').'</h3><input type="hidden" name="id" value="'.(int)($item['id']??0).'"><div class="grid">';
 field('name','Patroonnaam','text',$item['name']??'','required maxlength="180"');
 echo '<label>Fabrikant<select name="brand">';foreach(['Kegel','Brunswick','Overig'] as $b)echo '<option value="'.$b.'" '.(($item['brand']??'Overig')===$b?'selected':'').'>'.$b.'</option>';echo '</select></label>';
 field('length_ft','Lengte (feet)','number',isset($item['length_ft'])?(string)$item['length_ft']:'','min="1" max="100" step="0.1"');field('ratio','Ratio (bijv. 4.5 voor 4,5:1)','number',isset($item['ratio'])?(string)$item['ratio']:'','min="0" max="999.99" step="0.01"');field('source_url','Bronwebsite (optioneel)','url',$item['source_url']??'','maxlength="500"');
 echo '</div><label class="check"><input type="checkbox" name="training_override" value="1" '.(!empty($item['training_override'])?'checked':'').'> Handmatige classificatie: Training (overrulet de ratio)</label><button>Opslaan</button></form>';
}
/** Server-side independent pages for centers and patterns, bounded to 100 rows. */
function catalog_paging(string $key, string $table, string $order): array {
 $raw=$_GET[$key.'_per_page']??'10';
 $size=is_string($raw) && in_array($raw,['10','20','50','100'],true) ? (int)$raw : 10;
 $rawPage=$_GET[$key.'_page']??'1';
 $page=is_string($rawPage) && ctype_digit($rawPage) && strlen($rawPage)<10 ? max(1,(int)$rawPage) : 1;
 $count=(int)(one('SELECT COUNT(*) AS n FROM '.$table)['n']??0);
 $pages=max(1,(int)ceil($count/$size));$page=min($page,$pages);
 $rows=all('SELECT * FROM '.$table.' ORDER BY '.$order.' LIMIT '.$size.' OFFSET '.(($page-1)*$size));
 return [$rows,$count,$page,$pages,$size];
}
function catalog_controls(string $key, int $page, int $pages, int $size): void {
 echo '<div class="catalog-paging"><form method="get" class="inline" action="'.url('admin_catalog').'"><input type="hidden" name="p" value="admin_catalog">';
 // Preserve the other table's independent selection.
 $other=$key==='center'?'pattern':'center';
 foreach([$other.'_page',$other.'_per_page'] as $param) {
  $value=$_GET[$param]??null;
  if(is_string($value) && ctype_digit($value) && strlen($value)<10) echo '<input type="hidden" name="'.h($param).'" value="'.h($value).'">';
 }
 echo '<label>Per pagina <select name="'.h($key).'_per_page">';
 foreach([10,20,50,100] as $option) echo '<option value="'.$option.'"'.($size===$option?' selected':'').'>'.$option.'</option>';
 echo '</select></label><button type="submit" class="subtle">Toepassen</button></form>';
 $link=function(int $target) use($key,$size):string {
  $params=[$key.'_page'=>$target,$key.'_per_page'=>$size];
  $other=$key==='center'?'pattern':'center';
  foreach([$other.'_page',$other.'_per_page'] as $param) if(isset($_GET[$param]) && is_string($_GET[$param]) && ctype_digit($_GET[$param]) && strlen($_GET[$param])<10) $params[$param]=$_GET[$param];
  return url('admin_catalog',$params);
 };
 echo '<nav aria-label="'.($key==='center'?'Pagina’s bowlingcentra':'Pagina’s oliepatronen').'" class="catalog-pages">';
 if($page>1)echo '<a href="'.h($link($page-1)).'">← Vorige</a>';
 echo '<span>Pagina '.$page.' van '.$pages.'</span>';
 if($page<$pages)echo '<a href="'.h($link($page+1)).'">Volgende →</a>';
 echo '</nav></div>';
}
function catalog_view(bool $admin=false): void {
 $u=current_user();
 if($admin){
  [$centers,$centerCount,$centerPage,$centerPages,$centerSize]=catalog_paging('center','ba_centers','country,city,name,id');
  [$patterns,$patternCount,$patternPage,$patternPages,$patternSize]=catalog_paging('pattern','ba_patterns','name,brand,id');
 }else{
  $centers=all('SELECT * FROM ba_centers ORDER BY country,city,name');$patterns=all('SELECT * FROM ba_patterns ORDER BY name,brand');
  $centerCount=count($centers);$patternCount=count($patterns);
 }
 echo '<p>Zoek snel op naam. Buitenlandse centra zijn toegestaan. De oliecategorie wordt automatisch op basis van de actuele ratio bepaald; een beheerder kan de grenzen wijzigen.</p>';
 if($u){echo '<div class="cards"><div>';center_form();echo '</div><div>';pattern_form();echo '</div></div>';}else echo '<p><a class="button" href="'.url('login').'">Inloggen om iets toe te voegen</a></p>';
 echo '<section class="panel"><h2>Bowlingcentra ('.$centerCount.')</h2><label>Zoek centrum <input type="search" class="catalog-search" data-target="center-list" placeholder="Typ een naam of plaats"></label>';
 if($admin)echo '<p class="catalog-page-hint">Zoekfunctie filtert de huidige pagina. Gebruik de paginaknoppen voor overige centra.</p>';
 echo '<div class="table-scroll"><table id="center-list"><thead><tr><th>Naam</th><th>Plaats</th><th>Land</th>'.($admin?'<th>Acties</th>':'').'</tr></thead><tbody>';
 foreach($centers as $c){echo '<tr><td>'.h($c['name']).'</td><td>'.h($c['city']).'</td><td>'.h($c['country']).'</td>';if($admin)echo '<td><a href="'.url('admin_catalog',['edit_center'=>$c['id']]).'">Aanpassen</a> '.delete_form('center',(int)$c['id']).'</td>';echo '</tr>';}
 echo '</tbody></table></div>';if($admin)catalog_controls('center',$centerPage,$centerPages,$centerSize);
 echo '</section><section class="panel"><h2>Oliepatronen ('.$patternCount.')</h2><label>Zoek oliepatroon <input type="search" class="catalog-search" data-target="pattern-list" placeholder="Typ patroon of fabrikant"></label>';
 if($admin)echo '<p class="catalog-page-hint">Zoekfunctie filtert de huidige pagina. Gebruik de paginaknoppen voor overige patronen.</p>';
 echo '<div class="table-scroll"><table id="pattern-list"><thead><tr><th>Naam</th><th>Merk</th><th>Lengte</th><th>Ratio</th><th>Klasse</th>'.($admin?'<th>Acties</th>':'').'</tr></thead><tbody>';
 [$sport,$challenge]=ratio_limits();foreach($patterns as $p){$kind=ratio_class($p['ratio']===null?null:(float)$p['ratio'],(bool)$p['training_override'],$sport,$challenge);echo '<tr><td>'.h($p['name']).'</td><td>'.h($p['brand']).'</td><td>'.($p['length_ft']===null?'–':h((string)$p['length_ft']).' ft').'</td><td>'.($p['ratio']===null?'–':h((string)$p['ratio']).':1').'</td><td>'.h($kind).'</td>';if($admin)echo '<td><a href="'.url('admin_catalog',['edit_pattern'=>$p['id']]).'">Aanpassen</a> '.delete_form('pattern',(int)$p['id']).'</td>';echo '</tr>';}
 echo '</tbody></table></div>';if($admin)catalog_controls('pattern',$patternPage,$patternPages,$patternSize);
 echo '</section><script src="'.h(asset_url('catalog.js')).'" defer></script>';
}
function delete_form(string $type,int $id): string {return '<form class="inline" method="post" action="'.url('catalog_delete').'" onsubmit="return confirm(\'Dit item verwijderen? Gekoppelde scores blijven bewaard.\')">'.csrf_field().'<input type="hidden" name="type" value="'.h($type).'"><input type="hidden" name="id" value="'.$id.'"><button class="danger">Verwijderen</button></form>';}
