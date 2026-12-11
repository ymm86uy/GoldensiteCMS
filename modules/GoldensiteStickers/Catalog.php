<?php
declare(strict_types=1);
namespace Modules\GoldensiteStickers;

use App\Core\{Database,FrontendEngine,Settings};

final class Catalog
{
    public static function enabled(): bool{return FrontendEngine::isModuleActive('stickers');}
    public static function text(mixed $value,int $max=100): string
    {
        if(!is_string($value)||!mb_check_encoding($value,'UTF-8')||mb_strlen($value)>$max||trim($value)===''||preg_match('/[<>\x00-\x1f]/',$value))throw new \InvalidArgumentException('Usa un nombre sin código y respeta su longitud.');return trim($value);
    }
    public static function key(mixed $value): string
    {
        if(!is_string($value)||!preg_match('/^[a-z0-9][a-z0-9-]{0,79}$/D',$value))throw new \InvalidArgumentException('La identificación admite letras minúsculas, números y guiones.');return $value;
    }
    public static function packs(): array{return Database::getInstance()->fetchAll('SELECT p.*,(SELECT COUNT(*) FROM goldensite_stickers s WHERE s.pack_id=p.id) stickers FROM goldensite_sticker_packs p ORDER BY p.id');}
    public static function items(bool $active=true): array
    {
        return Database::getInstance()->fetchAll('SELECT s.*,p.name pack_name FROM goldensite_stickers s JOIN goldensite_sticker_packs p ON p.id=s.pack_id'.($active?" WHERE s.active=1 AND p.active=1 AND p.source_archive<>''":'').' ORDER BY p.id,s.sort_order,s.id LIMIT 500');
    }
    public static function find(int $id,bool $active=true,bool $lock=false): ?array
    {
        return Database::getInstance()->fetch('SELECT s.*,p.name pack_name FROM goldensite_stickers s JOIN goldensite_sticker_packs p ON p.id=s.pack_id WHERE s.id=?'.($active?" AND s.active=1 AND p.active=1 AND p.source_archive<>''":'').($lock?' FOR UPDATE':''),[$id]);
    }
    /** Only the two verified entry points below may install rows. */
    private static function install(array $manifest,callable $image,callable $source): int
    {
        $db=Database::getInstance();$pdo=$db->getConnection();$pdo->beginTransaction();
        try{
            if(count(self::packs())>=40||count(self::items(false))+count($manifest['stickers'])>500)throw new \InvalidArgumentException('El catálogo admite 40 paquetes y 500 stickers.');
            if($db->fetch('SELECT id FROM goldensite_sticker_packs WHERE slug=?',[$manifest['id']]))throw new \InvalidArgumentException('Ese paquete ya existe; no se importa otra copia.');
            $db->execute('INSERT INTO goldensite_sticker_packs (slug,name,source_archive) VALUES (?,?,?)',[$manifest['id'],$manifest['name'],$source()]);$id=(int)$db->lastInsertId();
            foreach($manifest['stickers'] as $order=>$item){$asset=$image($item);Images::path($asset['url']);$db->execute('INSERT INTO goldensite_stickers (pack_id,sticker_key,label,image_url,sha256,sort_order) VALUES (?,?,?,?,?,?)',[$id,$item['key'],$item['label'],$asset['url'],$asset['sha256'],$order]);}
            $pdo->commit();return $id;
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    public static function bundled(): int
    {
        $json=(string)file_get_contents(__DIR__.'/pack.json');$signature=(string)file_get_contents(__DIR__.'/pack.nfx');$manifest=OfficialPack::manifest($json,$signature);
        return self::install($manifest,static function(array $item):array{$url='/assets/stickers/emociones-3d/'.$item['file'];$path=Images::path($url);if(!hash_equals($item['sha256'],hash_file('sha256',$path)))throw new \InvalidArgumentException('Una imagen incluida no coincide con su firma.');return ['url'=>$url,'sha256'=>$item['sha256']];},static fn()=>'bundled');
    }
    public static function import(array $file): int
    {
        if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name']))throw new \InvalidArgumentException('Selecciona un ZIP oficial firmado de hasta 20 MB.');
        [$manifest,$images]=OfficialPack::inspect($file['tmp_name']);
        return self::install($manifest,static fn(array $item)=>Images::optimize($images[$item['file']]),static fn()=>OfficialPack::retain($file['tmp_name']));
    }
    public static function optimize(int $id): void
    {
        $db=Database::getInstance();$pack=$db->fetch('SELECT * FROM goldensite_sticker_packs WHERE id=?',[$id]);if(!$pack)throw new \InvalidArgumentException('Paquete no disponible.');
        [$manifest,$original]=OfficialPack::original($pack);$pdo=$db->getConnection();$pdo->beginTransaction();
        try{foreach(self::items(false) as $item)if((int)$item['pack_id']===$id){$file=$item['sticker_key'].'.webp';if(!isset($original[$file]))throw new \InvalidArgumentException('Sticker ajeno al paquete oficial.');$asset=Images::optimize($original[$file]);$db->execute('UPDATE goldensite_stickers SET image_url=?,sha256=? WHERE id=?',[$asset['url'],$asset['sha256'],$item['id']]);}$pdo->commit();}
        catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    public static function size(): int{$size=(int)Settings::get('stickers_display_size','56');return in_array($size,[40,56,72,88],true)?$size:56;}
}
