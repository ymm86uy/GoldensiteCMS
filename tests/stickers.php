<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/vendor/autoload.php';
use Modules\GoldensiteStickers\{Catalog,Images,OfficialPack};
$checks=0;
$reject=static function(callable $test)use(&$checks):void{try{$test();}catch(InvalidArgumentException|JsonException $expected){$checks++;return;}throw new RuntimeException('No se rechazó una entrada inválida.');};
foreach(['../file','x.php','Uppercase','<x>','',str_repeat('a',81)] as $key)$reject(fn()=>Catalog::key($key));
foreach(['<script>',"a\0b",[],str_repeat('a',101)] as $text)$reject(fn()=>Catalog::text($text));
foreach(['/uploads/stickers/../../.env','https://example.test/image.webp','/assets/stickers/emociones-3d/../file.webp','/uploads/stickers/x.php'] as $url)$reject(fn()=>Images::path($url));
foreach(['not an image','<svg xmlns="http://www.w3.org/2000/svg"></svg>',str_repeat('x',5242881)] as $bytes)$reject(fn()=>Images::optimize($bytes));
$root=dirname(__DIR__);$json=file_get_contents($root.'/modules/GoldensiteStickers/pack.json');$code=file_get_contents($root.'/modules/GoldensiteStickers/pack.nfx');OfficialPack::manifest($json,$code);$checks++;
$reject(fn()=>OfficialPack::manifest($json,''));$reject(fn()=>OfficialPack::manifest($json.' ',$code));$reject(fn()=>OfficialPack::manifest($json,str_replace('NFXS1','NFXU1',$code)));
$temp=$root.'/storage/stickers-test-'.bin2hex(random_bytes(8)).'.zip';
foreach([['pack.json'=>$json],['pack.json'=>$json,'pack.nfx'=>$code,'../file.webp'=>'x'],['pack.json'=>$json,'pack.nfx'=>$code,'code.php'=>'<?php echo 1;'],['pack.json'=>$json,'pack.nfx'=>$code,'unexpected.webp'=>'x'],['pack.json'=>$json,'pack.nfx'=>$code,'large.webp'=>str_repeat('a',5242881)]] as $entries){$zip=new ZipArchive();$zip->open($temp,ZipArchive::CREATE|ZipArchive::EXCL);foreach($entries as $name=>$bytes)$zip->addFromString($name,$bytes);$zip->close();try{$reject(fn()=>OfficialPack::inspect($temp));}finally{unlink($temp);}}
if((new ReflectionMethod(Catalog::class,'install'))->isPublic()||method_exists(Catalog::class,'create')||method_exists(Catalog::class,'add'))throw new RuntimeException('Existe un mecanismo público de instalación sin firma.');$checks++;
$manifest=json_decode(file_get_contents(dirname(__DIR__).'/modules/GoldensiteStickers/pack.json'),true,16,JSON_THROW_ON_ERROR);
if(count($manifest['stickers'])<25)throw new RuntimeException('Se necesitan al menos 25 stickers.');
$zip=new ZipArchive();$zip->open($temp,ZipArchive::CREATE|ZipArchive::EXCL);$zip->addFromString('pack.json',$json);$zip->addFromString('pack.nfx',$code);foreach($manifest['stickers'] as $item)$zip->addFile($root.'/public/assets/stickers/emociones-3d/'.$item['file'],$item['file']);$zip->close();
try{[$verified,$images]=OfficialPack::inspect($temp);if(count($images)!==25)throw new RuntimeException('El paquete oficial quedó incompleto.');$checks++;$first=$manifest['stickers'][0]['file'];$zip->open($temp);$zip->addFromString($first,$images[$first].'modified');$zip->close();$reject(fn()=>OfficialPack::inspect($temp));$zip->open($temp);$zip->addFromString($first,$images[$first]);$zip->setExternalAttributesName($first,ZipArchive::OPSYS_UNIX,0120777<<16);$zip->close();$reject(fn()=>OfficialPack::inspect($temp));}finally{if(is_file($temp))unlink($temp);}
$hashes=[];
foreach($manifest['stickers'] as $item){$path=Images::path('/assets/stickers/emociones-3d/'.$item['file']);$hash=hash_file('sha256',$path);if(isset($hashes[$hash])||!hash_equals($item['sha256'],$hash))throw new RuntimeException('Sticker duplicado o modificado.');$hashes[$hash]=true;$info=getimagesize($path);if($info[2]!==IMAGETYPE_WEBP||max($info[0],$info[1])>512)throw new RuntimeException('Imagen sin optimizar.');$img=imagecreatefromwebp($path);if((imagecolorat($img,0,0)>>24&127)!==127)throw new RuntimeException('El sticker no conserva la transparencia.');imagedestroy($img);$checks++;}
echo json_encode(['checks'=>$checks,'stickers'=>count($hashes),'result'=>'ok'],JSON_PRETTY_PRINT).PHP_EOL;
