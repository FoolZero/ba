<?php
declare(strict_types=1);
function stats(int $uid, ?int $season=null): array {
    $filter=$season ? ' AND s.season_id=?' : '';
    $params=$season ? [$uid,$season] : [$uid];
    $rows=all('SELECT g.score,g.position,s.id AS sid,s.played_on,s.kind,c.name AS center,COALESCE(a.weight,CASE WHEN s.kind=\'training\' THEN 0 ELSE 1 END) AS weight FROM ba_games g JOIN ba_sessions s ON s.id=g.session_id LEFT JOIN ba_centers c ON c.id=s.center_id LEFT JOIN ba_activities a ON a.id=s.activity_id WHERE s.user_id=?'.$filter.' ORDER BY s.played_on,s.id,g.position',$params);
    $scores=array_map('intval',array_column($rows,'score'));$count=count($scores);
    $weightSum=0.;$weightedPins=0.;$running=[];$total=0.;$wTotal=0.;$wPins=0.;
    foreach($rows as $r) {
        $w=(float)$r['weight'];$v=(int)$r['score'];$total+=$v;$wTotal+=$w;$wPins+=$v*$w;
        $weightSum+=$w;$weightedPins+=$v*$w;
        $running[]=['score'=>$v,'raw'=>null, 'weighted'=>$wTotal>0?$wPins/$wTotal:null];
        $running[count($running)-1]['raw']=$total/count($running);
    }
    $result=['count'=>$count,'pins'=>array_sum($scores),'avg'=>$count?array_sum($scores)/$count:null,'weighted_avg'=>$weightSum>0?$weightedPins/$weightSum:null,'max'=>$count?max($scores):null,'min'=>$count?min($scores):null,'over200'=>count(array_filter($scores,fn($n)=>$n>=200)), 'series'=>[], 'rows'=>$rows, 'running'=>$running];
    $bySession=[]; foreach($rows as $r)$bySession[$r['sid']][]=(int)$r['score'];
    foreach([3,4,5,6] as $n) {$best=null;foreach($bySession as $games)for($i=0;$i+$n<=count($games);$i++)$best=max($best??0,array_sum(array_slice($games,$i,$n)));$result['series'][$n]=$best;}
    return $result;
}
function trend(array $running): string {
    if(!$running)return '<p>Er zijn nog geen scores geregistreerd.</p>';
    $n=count($running);$lines=['score'=>[],'raw'=>[],'weighted'=>[]];
    foreach($running as $i=>$r){$x=$n===1?400:30+$i*740/($n-1);foreach($lines as $key=>&$line){if($r[$key]===null)continue;$y=220-((float)$r[$key]/300)*180;$line[]=sprintf('%.1f,%.1f',$x,$y);}unset($line);}
    $colors=['score'=>'#51d4b1','raw'=>'#ffd27a','weighted'=>'#ff82bd'];$labels=['score'=>'Game score','raw'=>'Voortschrijdend ongewogen','weighted'=>'Voortschrijdend gewogen'];
    $out='<div class="legend">';foreach($labels as $k=>$label)$out.='<span><i style="background:'.$colors[$k].'"></i>'.h($label).'</span>';$out.='</div>';
    $out.='<svg class="trend" role="img" aria-label="Scores en voortschrijdend ongewogen en gewogen gemiddelde" viewBox="0 0 800 260"><path d="M30 40V220H770" stroke="#8193ac" fill="none"/><text x="5" y="43">300</text><text x="12" y="218">0</text>';
    foreach($lines as $k=>$points)if($points){$out.='<polyline points="'.implode(' ',$points).'" fill="none" stroke="'.$colors[$k].'" stroke-width="'.($k==='score'?2:3).'" stroke-linecap="round" stroke-linejoin="round"/>';if(count($points)===1)$out.='<circle cx="'.explode(',',$points[0])[0].'" cy="'.explode(',',$points[0])[1].'" r="4" fill="'.$colors[$k].'"/>';}
    return $out.'</svg><p>Gewogen gemiddelde = som(score × activiteitgewicht) / som(activiteitgewichten); 0× telt niet mee. Waarden worden berekend met de huidige beheerinstellingen.</p>';
}
