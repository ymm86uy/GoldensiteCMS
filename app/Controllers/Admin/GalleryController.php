<?php
declare(strict_types=1);
namespace App\Controllers\Admin;
use App\Core\{AdminPath,AssetLibrary,Auth,CacheStore,ConsoleView,Database,GalleryCarousel,RequestGuard,Settings};
class GalleryController
{
    public function index(): void
    {
        Auth::requireAdmin();$db=Database::getInstance()->getConnection();$base=AdminPath::url('/admin/gallery');
        $page=max(1,min(10000,(int)($_GET['page']??1)));$galleries=$db->query('SELECT * FROM goldensite_galleries ORDER BY id DESC LIMIT 21 OFFSET '.(($page-1)*20))->fetchAll();$more=count($galleries)>20;$galleries=array_slice($galleries,0,20);
        $id=filter_var($_GET['id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$edit=null;
        if($id){$q=$db->prepare('SELECT * FROM goldensite_galleries WHERE id=?');$q->execute([$id]);$edit=$q->fetch()?:null;}
        $cards=$edit?GalleryCarousel::cards(json_decode($edit['images_json'],true)):[];$options=$edit?GalleryCarousel::options((int)$edit['id']):GalleryCarousel::DEFAULTS;
        $revision=$edit?hash('sha256',json_encode([$edit,$options])):'';$media=array_filter(AssetLibrary::items(),static fn($a)=>$a['image']);
        $notice=$_SESSION['gallery_notice']??'';unset($_SESSION['gallery_notice']);
        ConsoleView::render('gallery',compact('base','galleries','edit','cards','options','revision','media','notice','page','more'),'Gallery & Motion FX');
    }
    public function save(): void
    {
        Auth::requireAdmin();RequestGuard::post();$db=Database::getInstance()->getConnection();
        try{
            $title=ConsoleView::field($_POST,'title',255);$layout=ConsoleView::field($_POST,'layout_type',50)?:'masonry';$animation=ConsoleView::field($_POST,'animation_fx',50)?:'zoom-fade';
            if($title===''||!in_array($layout,['masonry','carousel','slider','grid'],true)||!in_array($animation,GalleryCarousel::EFFECTS,true))throw new \InvalidArgumentException('Escribe un título y elige un diseño y una transición disponibles.');
            $images=[];
            if(isset($_POST['cards'])){
                if(!is_array($_POST['cards'])||count($_POST['cards'])>40)throw new \InvalidArgumentException('Admite hasta 40 tarjetas.');
                foreach($_POST['cards'] as $entry){if(!is_array($entry))throw new \InvalidArgumentException('Tarjeta inválida.');$card=GalleryCarousel::card([$entry['image']??null,$entry['title']??'',$entry['link']??'']);if(!$card)throw new \InvalidArgumentException('Revisa las imágenes y los enlaces HTTPS o locales.');$images[]=$layout==='carousel'?$card:$card[0];}
            }else{
                $legacy=$_POST['images']??[];if(!is_array($legacy))throw new \InvalidArgumentException('Imágenes inválidas.');
                foreach($legacy as $entry){if(!is_string($entry))throw new \InvalidArgumentException('Imágenes inválidas.');foreach(preg_split('/\R/',$entry) as $line){$line=trim($line);if($line==='')continue;$card=GalleryCarousel::card($layout==='carousel'?array_map('trim',explode('|',$line,3)):[$line]);if(!$card||count($images)>=40)throw new \InvalidArgumentException('Admite hasta 40 imágenes HTTPS o locales con enlaces seguros.');$images[]=$layout==='carousel'?$card:$card[0];}}
            }
            if(!$images)throw new \InvalidArgumentException('Agrega al menos una tarjeta con imagen.');
            $id=filter_var($_POST['gallery_id']??'0',FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);if($id===false)throw new \InvalidArgumentException('Galería inválida.');
            $options=isset($_POST['carousel_settings'])?GalleryCarousel::validateOptions($_POST):null;
            $db->beginTransaction();
            if($id){$q=$db->prepare('SELECT * FROM goldensite_galleries WHERE id=? FOR UPDATE');$q->execute([$id]);$current=$q->fetch();$currentOptions=GalleryCarousel::options($id,true);if(!$current||!hash_equals(hash('sha256',json_encode([$current,$currentOptions])),ConsoleView::field($_POST,'revision',64)))throw new \InvalidArgumentException('La galería cambió. Recarga antes de guardar.');$db->prepare('UPDATE goldensite_galleries SET title=?,layout_type=?,animation_fx=?,images_json=? WHERE id=?')->execute([$title,$layout,$animation,json_encode($images,JSON_THROW_ON_ERROR),$id]);}
            else{$db->prepare('INSERT INTO goldensite_galleries (title,layout_type,animation_fx,images_json) VALUES (?,?,?,?)')->execute([$title,$layout,$animation,json_encode($images,JSON_THROW_ON_ERROR)]);$id=(int)$db->lastInsertId();}
            if($options!==null)Settings::writeMany(['gallery_options_'.$id=>json_encode($options,JSON_THROW_ON_ERROR)]);
            $db->commit();CacheStore::clear();ConsoleView::audit('gallery_saved','Galería '.$id);$_SESSION['gallery_notice']='Galería guardada. Las páginas que la usan muestran esta misma colección.';
            header('Location: '.AdminPath::url('/admin/gallery').'?id='.$id,true,302);
        }catch(\InvalidArgumentException $error){if($db->inTransaction())$db->rollBack();http_response_code(422);echo ConsoleView::escape($error->getMessage());}
    }
}
