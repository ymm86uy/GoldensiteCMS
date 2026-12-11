<?php
declare(strict_types=1);
namespace Modules\GoldensiteStickers;

use App\Core\{AssetLibrary,Settings,Uploader};

final class Images
{
    public static function path(string $url): string
    {
        if(preg_match('~^/uploads/stickers/[a-f0-9]{64}\.webp$~D',$url))return AssetLibrary::path(substr($url,9));
        if(!preg_match('~^/assets/stickers/emociones-3d/[a-z0-9-]+\.webp$~D',$url))throw new \InvalidArgumentException('Imagen de sticker no permitida.');
        $base=realpath(dirname(__DIR__,2).'/public/assets/stickers/emociones-3d');$path=realpath(dirname(__DIR__,2).'/public'.$url);
        if(!$base||!$path||!str_starts_with($path,$base.DIRECTORY_SEPARATOR)||is_link(dirname(__DIR__,2).'/public'.$url)||!is_file($path))throw new \InvalidArgumentException('Imagen no disponible.');return $path;
    }
    public static function optimize(string $bytes): array
    {
        if(strlen($bytes)>5242880||!function_exists('imagewebp'))throw new \InvalidArgumentException('Se necesita GD con WebP e imágenes de hasta 5 MB.');
        $info=@getimagesizefromstring($bytes);
        if(!$info||!in_array($info[2],[IMAGETYPE_PNG,IMAGETYPE_JPEG,IMAGETYPE_WEBP],true)||$info[0]*$info[1]>4000000||max($info[0],$info[1])>4096)throw new \InvalidArgumentException('Imagen inválida o demasiado grande; máximo 4 millones de píxeles.');
        if($info[2]===IMAGETYPE_WEBP&&str_contains(substr($bytes,0,128),'ANIM'))throw new \InvalidArgumentException('Esta edición optimiza stickers estáticos.');
        $source=@imagecreatefromstring($bytes);if(!$source)throw new \InvalidArgumentException('No se pudo decodificar la imagen.');
        $max=(int)Settings::get('stickers_max_side','512');if(!in_array($max,[256,512],true))$max=512;
        $quality=max(60,min(92,(int)Settings::get('stickers_quality','84')));$scale=min(1,$max/max($info[0],$info[1]));$w=max(1,(int)round($info[0]*$scale));$h=max(1,(int)round($info[1]*$scale));
        $image=imagecreatetruecolor($w,$h);imagealphablending($image,false);imagesavealpha($image,true);imagefill($image,0,0,imagecolorallocatealpha($image,0,0,0,127));
        try{imagecopyresampled($image,$source,0,0,0,0,$w,$h,$info[0],$info[1]);ob_start();$ok=imagewebp($image,null,$quality);$encoded=ob_get_clean();if(!$ok||!is_string($encoded)||$encoded==='')throw new \RuntimeException('No se pudo optimizar la imagen.');}
        finally{imagedestroy($source);imagedestroy($image);}
        new Uploader('uploads/stickers');$hash=hash('sha256',$encoded);$url='/uploads/stickers/'.$hash.'.webp';$path=dirname(__DIR__,2).'/public'.$url;
        if(is_link($path))throw new \RuntimeException('Almacén no permitido.');
        if(!is_file($path)){$f=@fopen($path,'xb');if(!$f)throw new \RuntimeException('No se pudo guardar el sticker.');$complete=false;try{$complete=fwrite($f,$encoded)===strlen($encoded);if(!$complete)throw new \RuntimeException('Imagen incompleta.');}finally{fclose($f);if(!$complete&&is_file($path))unlink($path);}}
        if(!hash_equals($hash,hash_file('sha256',$path)))throw new \RuntimeException('La imagen guardada no coincide.');
        return ['url'=>$url,'sha256'=>$hash];
    }
}
