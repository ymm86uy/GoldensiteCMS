<?php
declare(strict_types=1);
namespace Modules\GoldensiteStickers;

use App\Core\{ExtensionPackages,LicenseCode};

/** Reuses the CMS public key; sticker packs cannot contain executable code. */
final class OfficialPack
{
    public const PREFIX='NFXS1';
    public static function manifest(string $json,string $signature): array
    {
        if(strlen($json)>65536)throw new \InvalidArgumentException('Manifiesto demasiado grande.');
        $claim=LicenseCode::open(trim($signature),self::PREFIX,2048);
        if(($claim['v']??null)!==1||($claim['type']??'')!=='sticker-pack'||!is_string($claim['sha256']??null)||!hash_equals(hash('sha256',$json),$claim['sha256']))throw new \InvalidArgumentException('El paquete no coincide con la firma oficial de GoldenSiteCMS.');
        $data=json_decode($json,true,16,JSON_THROW_ON_ERROR);
        if(!is_array($data)||($data['format']??'')!=='goldensite-stickers-1'||!is_array($data['stickers']??null)||!array_is_list($data['stickers'])||count($data['stickers'])<1||count($data['stickers'])>100)throw new \InvalidArgumentException('Manifiesto de stickers inválido.');
        Catalog::key($data['id']??null);Catalog::text($data['name']??null);$seen=[];
        foreach($data['stickers'] as $item){if(!is_array($item))throw new \InvalidArgumentException('Sticker inválido.');$key=Catalog::key($item['key']??null);Catalog::text($item['label']??null);if(isset($seen[$key])||($item['file']??'')!==$key.'.webp'||!is_string($item['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$item['sha256']))throw new \InvalidArgumentException('Contenido de sticker inválido o duplicado.');$seen[$key]=true;}
        return $data;
    }
    public static function inspect(string $path): array
    {
        if(!is_file($path)||is_link($path)||filesize($path)>20971520)throw new \InvalidArgumentException('El paquete admite hasta 20 MB.');
        $zip=new \ZipArchive();if($zip->open($path,\ZipArchive::RDONLY)!==true)throw new \InvalidArgumentException('ZIP inválido.');
        try{
            if($zip->numFiles<3||$zip->numFiles>102)throw new \InvalidArgumentException('Cantidad de archivos no permitida.');$names=[];$total=0;
            for($i=0;$i<$zip->numFiles;$i++){$entry=$zip->statIndex($i);$name=$entry['name'];$zip->getExternalAttributesIndex($i,$os,$attrs);if(isset($names[$name])||!preg_match('/^(?:pack\.(?:json|nfx)|[a-z0-9][a-z0-9-]{0,79}\.webp)$/D',$name)||(($attrs>>16)&0170000)===0120000||$entry['size']>5242880||($total+=$entry['size'])>20971520)throw new \InvalidArgumentException('El paquete contiene archivos, rutas o tamaños no permitidos.');$names[$name]=true;}
            $json=$zip->getFromName('pack.json');$signature=$zip->getFromName('pack.nfx');
            if(!is_string($json)||!is_string($signature))throw new \InvalidArgumentException('Se requiere un paquete oficial con su firma pack.nfx.');
            $manifest=self::manifest($json,$signature);
            if(count($manifest['stickers'])!==$zip->numFiles-2)throw new \InvalidArgumentException('Hay archivos ajenos al manifiesto oficial.');
            $images=[];foreach($manifest['stickers'] as $item){$bytes=$zip->getFromName($item['file']);if(!is_string($bytes)||!hash_equals($item['sha256'],hash('sha256',$bytes)))throw new \InvalidArgumentException('Una imagen no coincide con su firma.');$info=@getimagesizefromstring($bytes);if(!$info||$info[2]!==IMAGETYPE_WEBP||max($info[0],$info[1])>512||str_contains(substr($bytes,0,128),'ANIM'))throw new \InvalidArgumentException('Se requieren imágenes WebP estáticas de hasta 512 píxeles.');$images[$item['file']]=$bytes;}
            return [$manifest,$images];
        }finally{$zip->close();}
    }
    public static function archivePath(string $hash,bool $create=false): string
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$hash))throw new \InvalidArgumentException('Referencia de paquete inválida.');
        $directory=ExtensionPackages::directory($create).'/sticker-packs';
        if(is_link($directory)||($create&&!is_dir($directory)&&!mkdir($directory,0700)))throw new \RuntimeException('Almacén privado no disponible.');
        $path=$directory.'/'.$hash.'.zip';if(is_link($path))throw new \RuntimeException('Ruta de paquete inválida.');return $path;
    }
    public static function original(array $pack): array
    {
        $source=$pack['source_archive']??'';
        if($source!=='bundled'){$path=self::archivePath($source);if(!is_file($path)||!hash_equals($source,hash_file('sha256',$path)))throw new \InvalidArgumentException('El paquete oficial original no coincide.');return self::inspect($path);}
        $manifest=self::manifest((string)file_get_contents(__DIR__.'/pack.json'),(string)file_get_contents(__DIR__.'/pack.nfx'));$images=[];
        foreach($manifest['stickers'] as $item){$bytes=(string)file_get_contents(Images::path('/assets/stickers/emociones-3d/'.$item['file']));if(!hash_equals($item['sha256'],hash('sha256',$bytes)))throw new \InvalidArgumentException('Imagen oficial modificada.');$images[$item['file']]=$bytes;}
        return [$manifest,$images];
    }
    public static function retain(string $path): string
    {
        $hash=hash_file('sha256',$path);$destination=self::archivePath($hash,true);
        if(!is_file($destination)){$out=@fopen($destination,'xb');if(!$out)throw new \RuntimeException('No se pudo conservar el paquete oficial.');$source=fopen($path,'rb');$complete=false;try{$complete=stream_copy_to_stream($source,$out)===filesize($path);if(!$complete)throw new \RuntimeException('Copia incompleta.');}finally{fclose($source);fclose($out);if(!$complete&&is_file($destination))unlink($destination);}chmod($destination,0600);}
        if(!hash_equals($hash,hash_file('sha256',$destination)))throw new \RuntimeException('El paquete conservado no coincide.');return $hash;
    }
}
