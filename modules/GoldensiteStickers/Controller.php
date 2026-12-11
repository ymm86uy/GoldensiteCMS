<?php
declare(strict_types=1);
namespace Modules\GoldensiteStickers;

use App\Core\{AdminPath,Auth,CacheStore,ConsoleView,Database,IdentityAccess,RateLimiter,RequestGuard,Settings};

final class Controller
{
    private function admin(): void{Auth::requireAdmin();if(!IdentityAccess::superuser()){http_response_code(403);exit('Solo la administración completa gestiona stickers.');}header('Cache-Control: no-store, private');}
    public function index(): void
    {
        $this->admin();$notice=null;$db=Database::getInstance();
        if($_SERVER['REQUEST_METHOD']==='POST'){
            RequestGuard::post();
            try{
                if(!RateLimiter::consume('sticker-admin:'.Auth::id(),30,300))throw new \InvalidArgumentException('Espera antes de repetir la operación.');
                $action=is_string($_POST['action']??null)?$_POST['action']:'';$id=filter_var($_POST['id']??0,FILTER_VALIDATE_INT)?:0;
                switch($action){
                    case 'bundled':Catalog::bundled();$notice='Paquete incluido instalado sin duplicar stickers.';break;
                    case 'import':Catalog::import($_FILES['pack']??[]);$notice='Paquete importado y optimizado.';break;
                    case 'pack':$db->execute('UPDATE goldensite_sticker_packs SET name=?,active=? WHERE id=?',[Catalog::text($_POST['name']??null),isset($_POST['active'])?1:0,$id]);$notice='Paquete actualizado. Retirarlo conserva las reacciones anteriores.';break;
                    case 'item':$db->execute('UPDATE goldensite_stickers SET label=?,active=?,sort_order=? WHERE id=?',[Catalog::text($_POST['label']??null),isset($_POST['active'])?1:0,max(0,min(1000,(int)($_POST['sort_order']??0))),$id]);$notice='Sticker actualizado.';break;
                    case 'settings':
                        $size=filter_var($_POST['size']??null,FILTER_VALIDATE_INT);$side=filter_var($_POST['side']??null,FILTER_VALIDATE_INT);$quality=filter_var($_POST['quality']??null,FILTER_VALIDATE_INT);
                        if(!in_array($size,[40,56,72,88],true)||!in_array($side,[256,512],true)||$quality===false||$quality<60||$quality>92)throw new \InvalidArgumentException('Revisa tamaño y calidad.');
                        Settings::writeMany(['stickers_display_size'=>(string)$size,'stickers_max_side'=>(string)$side,'stickers_quality'=>(string)$quality]);$notice='Presentación y optimización guardadas.';break;
                    case 'optimize':
                        Catalog::optimize($id);$notice='Paquete optimizado desde su original oficial, conservando identificaciones y reacciones.';break;
                    default:throw new \InvalidArgumentException('Acción inválida.');
                }
                CacheStore::clear();ConsoleView::audit('stickers_'.$action);
            }catch(\InvalidArgumentException|\JsonException $error){http_response_code(422);$notice=$error->getMessage();}
        }
        ConsoleView::render('../../modules/GoldensiteStickers/Views/admin',['packs'=>Catalog::packs(),'items'=>Catalog::items(false),'notice'=>$notice],'Goldensite Stickers');
    }
    public function export(string $id): void
    {
        $this->admin();$pack=Database::getInstance()->fetch('SELECT * FROM goldensite_sticker_packs WHERE id=?',[(int)$id]);if(!$pack){http_response_code(404);return;}
        $source=$pack['source_archive']??'';
        if($source!=='bundled'){
            $path=OfficialPack::archivePath($source);if(!is_file($path)||!hash_equals($source,hash_file('sha256',$path)))throw new \InvalidArgumentException('El paquete oficial original no está disponible.');OfficialPack::inspect($path);
            header('Content-Type: application/zip');header('Content-Disposition: attachment; filename="'.$pack['slug'].'.zip"');header('X-Content-Type-Options: nosniff');readfile($path);return;
        }
        $json=(string)file_get_contents(__DIR__.'/pack.json');$code=(string)file_get_contents(__DIR__.'/pack.nfx');$manifest=OfficialPack::manifest($json,$code);
        $path=dirname(__DIR__,2).'/storage/stickers-'.bin2hex(random_bytes(12)).'.zip';$zip=new \ZipArchive();if($zip->open($path,\ZipArchive::CREATE|\ZipArchive::EXCL)!==true)throw new \RuntimeException('No se pudo crear el paquete.');
        try{$zip->addFromString('pack.json',$json);$zip->addFromString('pack.nfx',$code);foreach($manifest['stickers'] as $item){$asset=Images::path('/assets/stickers/emociones-3d/'.$item['file']);if(!hash_equals($item['sha256'],hash_file('sha256',$asset)))throw new \InvalidArgumentException('Imagen oficial modificada.');$zip->addFile($asset,$item['file']);}$zip->close();OfficialPack::inspect($path);header('Content-Type: application/zip');header('Content-Disposition: attachment; filename="goldensite-emociones-3d.zip"');header('X-Content-Type-Options: nosniff');readfile($path);}finally{if(is_file($path))unlink($path);}
    }
    public function catalog(): void
    {
        header('Cache-Control: no-store, private');if(!Catalog::enabled()){self::json(['error'=>'Stickers desactivados.'],404);return;}
        if(!RateLimiter::consume('sticker-catalog:'.($_SERVER['REMOTE_ADDR']??''),120,60)){self::json(['error'=>'Espera antes de consultar de nuevo.'],429);return;}
        self::json(['items'=>array_map(static fn($s)=>array_intersect_key($s,array_flip(['id','label','image_url','pack_id','pack_name'])),Catalog::items()),'size'=>Catalog::size()]);
    }
    public function summary(): void
    {
        if(!Catalog::enabled()){self::json(['error'=>'Stickers desactivados.'],404);return;}
        $kind=is_string($_GET['kind']??null)?$_GET['kind']:'';$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);
        try{if(!$id||!RateLimiter::consume('sticker-read:'.($_SERVER['REMOTE_ADDR']??''),180,60))throw new \InvalidArgumentException('Espera antes de continuar.');self::json(Reactions::summary($kind,$id,(int)Auth::id()));}catch(\InvalidArgumentException $e){self::json(['error'=>$e->getMessage()],422);}
    }
    public function react(): void
    {
        RequestGuard::post();$actor=(int)Auth::id();if(!$actor){self::json(['error'=>'Inicia sesión para reaccionar.'],401);return;}
        try{if(!RateLimiter::consume('sticker-write:'.$actor,30,60)||!RateLimiter::consume('sticker-write-ip:'.($_SERVER['REMOTE_ADDR']??''),120,60))throw new \InvalidArgumentException('Espera un minuto antes de continuar.');
            $kind=is_string($_POST['kind']??null)?$_POST['kind']:'';$id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT);$sticker=filter_var($_POST['sticker']??null,FILTER_VALIDATE_INT);
            if(!$id||$sticker===false||$sticker===null||$sticker<0)throw new \InvalidArgumentException('Reacción inválida.');Reactions::set($kind,$id,$actor,$sticker);self::json(Reactions::summary($kind,$id,$actor));
        }catch(\InvalidArgumentException $e){self::json(['error'=>$e->getMessage()],422);}
    }
    private static function json(array $data,int $status=200): void{http_response_code($status);header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');echo json_encode($data,JSON_THROW_ON_ERROR);}
}
