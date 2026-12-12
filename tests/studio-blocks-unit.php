<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/vendor/autoload.php';
use App\Core\StudioBlocks;
$checks=0;$check=static function(bool $ok)use(&$checks){++$checks;if(!$ok)throw new RuntimeException('Bloques: comprobación '.$checks);};
$row=StudioBlocks::defaults();$row['title']='Nuestro equipo';$row['cells'][0]['title']='Dirección creativa';$row['cells'][0]['text']='Ideas & estrategia';
$clean=StudioBlocks::validate([$row],true);$check(count($clean)===1&&count($clean[0]['cells'])===4);
$html=StudioBlocks::render($clean);$check(str_contains($html,'Ideas &amp; estrategia'));$check(substr_count($html,'class="gs-block-cell"')===2);
$row['cells'][3]['title']='Columna conservada';$check(StudioBlocks::validate([$row])[0]['cells'][3]['title']==='Columna conservada');
$row['cells'][0]['cta']='Consultar';$check(StudioBlocks::validate([$row])[0]['cells'][0]['url']==='');
try{StudioBlocks::validate([$row],true);throw new LogicException('Publicación incompleta');}catch(InvalidArgumentException){$check(true);}
foreach(['columns'=>'99','effect'=>'url(evil)','hover'=>[],'align'=>'right;display:none','radius'=>'injected'] as $key=>$bad){$candidate=StudioBlocks::defaults();$candidate[$key]=$bad;try{StudioBlocks::validate([$candidate]);throw new LogicException('Valor no validado');}catch(InvalidArgumentException){$check(true);}}
foreach([['title'=>'<script>'],['cells'=>[['url'=>'javascript:alert(1)']]],['cells'=>[['text'=>str_repeat('a',1501)]]],['unknown'=>'field']] as $bad){try{StudioBlocks::validate([array_replace(StudioBlocks::defaults(),$bad)]);throw new LogicException('Contenido no validado');}catch(InvalidArgumentException){$check(true);}}
try{StudioBlocks::validate(array_fill(0,13,StudioBlocks::defaults()));throw new LogicException('Límite ignorado');}catch(InvalidArgumentException){$check(true);}
$check(StudioBlocks::validate([])===[]);
$legacy=StudioBlocks::defaults();foreach(['layout','image_ratio','image_fit','image_focus','tempo'] as $key)unset($legacy[$key]);
$check(StudioBlocks::validate([$legacy])[0]===StudioBlocks::defaults());
foreach(['layout'=>'poster','image_ratio'=>'portrait','image_fit'=>'contain','image_focus'=>'top','tempo'=>'gentle'] as $key=>$value){$candidate=StudioBlocks::defaults();$candidate[$key]=$value;$validated=StudioBlocks::validate([$candidate],true);$check($validated[0][$key]===$value);$check(str_contains(StudioBlocks::render($validated),'data-block-'.str_replace('_','-',$key).'="'.$value.'"'));}
foreach(['layout','image_ratio','image_fit','image_focus','tempo'] as $key){foreach(['url(javascript:evil)',[],"\" onclick=evil"] as $bad){$candidate=StudioBlocks::defaults();$candidate[$key]=$bad;try{StudioBlocks::validate([$candidate]);throw new LogicException('Control visual sin validar');}catch(InvalidArgumentException){$check(true);}}}
echo "OK: $checks comprobaciones de distribución, seguridad y conservación de columnas.\n";
