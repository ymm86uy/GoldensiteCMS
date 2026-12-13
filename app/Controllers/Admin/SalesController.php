<?php
declare(strict_types=1);
namespace App\Controllers\Admin;
use App\Core\{AdminPath,AssetLibrary,Auth,CartPricing,CommerceCatalog,CompositionStudio,ConsoleView,Database,LicenseEngine,Money,RequestGuard,Uploader};
class SalesController
{
    public function index(): void
    {
        Auth::requireAdmin();$base=AdminPath::url('/admin/commerce');
        if(!LicenseEngine::isLicenseActive('commerce-sales')){http_response_code(403);ConsoleView::render('commerce',['restricted'=>true],'Commerce & Sales');return;}
        $db=Database::getInstance()->getConnection();$error='';$notice=$_SESSION['commerce_admin_notice']??'';unset($_SESSION['commerce_admin_notice']);
        if($_SERVER['REQUEST_METHOD']==='POST'){
            RequestGuard::post();
            try{
                $action=ConsoleView::field($_POST,'action',30);
                if($action==='import_legacy')$notice=CommerceCatalog::importLegacy($db).' productos anteriores importados como borrador. Los originales se conservan.';
                elseif($action==='save_product'){$this->saveProduct($db);$notice='Producto guardado.';}
                elseif($action==='resolve_order'||($action===''&&isset($_POST['order_id']))){CartPricing::resolveOrder($db,(int)($_POST['order_id']??0),ConsoleView::field($_POST,'status',20));$notice='Pedido actualizado.';}
                else throw new \InvalidArgumentException('Operación no disponible.');
                ConsoleView::audit('commerce_'.$action);$_SESSION['commerce_admin_notice']=$notice;header('Location: '.$base,true,303);return;
            }catch(\InvalidArgumentException $exception){$error=$exception->getMessage();http_response_code(422);}
            catch(\Throwable $exception){if($db->inTransaction())$db->rollBack();error_log('Commerce administration failed: '.$exception->getMessage());$error='No se pudo completar la operación. Revisa el registro del servidor.';http_response_code(500);}
        }
        $id=filter_var($_GET['id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$query=$db->prepare('SELECT * FROM goldensite_products WHERE id=?');$query->execute([$id?:0]);$edit=$query->fetch(\PDO::FETCH_ASSOC)?:null;
        $page=max(1,min(10000,(int)($_GET['page']??1)));$orderPage=max(1,min(10000,(int)($_GET['orders_page']??1)));
        $products=$db->query('SELECT * FROM goldensite_products ORDER BY id DESC LIMIT 21 OFFSET '.(($page-1)*20))->fetchAll(\PDO::FETCH_ASSOC);$hasNext=count($products)>20;$products=array_slice($products,0,20);
        $orders=$db->query('SELECT * FROM orders ORDER BY id DESC LIMIT 21 OFFSET '.(($orderPage-1)*20))->fetchAll(\PDO::FETCH_ASSOC);$hasMoreOrders=count($orders)>20;$orders=array_slice($orders,0,20);
        $orderItems=[];
        if($orders){$query=$db->prepare('SELECT * FROM goldensite_commerce_order_items WHERE order_id IN ('.implode(',',array_fill(0,count($orders),'?')).') ORDER BY id');$query->execute(array_column($orders,'id'));foreach($query->fetchAll(\PDO::FETCH_ASSOC) as $line)$orderItems[(int)$line['order_id']][]=$line;}
        $legacyCount=(int)$db->query('SELECT COUNT(*) FROM products p LEFT JOIN goldensite_commerce_legacy_products m ON m.legacy_id=p.id WHERE m.legacy_id IS NULL')->fetchColumn();
        $media=array_values(array_filter(AssetLibrary::items(),static fn($item)=>$item['image']));$restricted=false;
        ConsoleView::render('commerce',compact('base','error','notice','edit','products','page','hasNext','orders','orderItems','orderPage','hasMoreOrders','legacyCount','media','restricted'),'Commerce & Sales');
    }
    private function saveProduct(\PDO $db): void
    {
        $id=filter_var($_POST['product_id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);$name=ConsoleView::field($_POST,'name',150);$description=ConsoleView::field($_POST,'description',4000);$status=ConsoleView::field($_POST,'status',20);$image=ConsoleView::field($_POST,'image_url',255);
        $price=Money::decimal(Money::cents($_POST['price']??null,9999999999));$rawStock=$_POST['stock']??'';$stock=$rawStock===''?null:filter_var($rawStock,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>1000000]]);
        if($id===false||$name===''||preg_match('/[<>]/',$name)||$stock===false||!in_array($status,['active','draft','archived'],true))throw new \InvalidArgumentException('Revisa nombre, precio, existencias y estado.');
        if($image!==''){
            if(str_starts_with($image,'https://')){$query=$db->prepare('SELECT image_url FROM goldensite_products WHERE id=?');$query->execute([$id]);if($image!==$query->fetchColumn()||CommerceCatalog::image($image)==='')throw new \InvalidArgumentException('Selecciona una imagen de la biblioteca o súbela.');}
            else CompositionStudio::imagePath($image);
        }
        $file=$_FILES['product_image']??[];
        if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){if(!is_string($file['name']??null)||!preg_match('/\.(?:png|jpe?g|webp|gif)$/iD',$file['name']))throw new \InvalidArgumentException('Selecciona una imagen compatible.');$image=(new Uploader())->upload($file);if($image===null)throw new \InvalidArgumentException('No se pudo validar la imagen.');}
        $db->beginTransaction();
        try{
            if($id){
                $query=$db->prepare('SELECT * FROM goldensite_products WHERE id=? FOR UPDATE');$query->execute([$id]);$current=$query->fetch(\PDO::FETCH_ASSOC);
                if(!$current||!hash_equals(hash('sha256',json_encode($current)),ConsoleView::field($_POST,'revision',64)))throw new \InvalidArgumentException('El producto o su inventario cambiaron. Recarga antes de guardar.');
                if(($stock===null)!==($current['stock']===null)){$query=$db->prepare("SELECT i.id FROM goldensite_commerce_order_items i JOIN orders o ON o.id=i.order_id WHERE i.product_id=? AND o.status='pending' LIMIT 1");$query->execute([$id]);if($query->fetchColumn())throw new \InvalidArgumentException('Resuelve los pedidos pendientes antes de cambiar el control de inventario.');}
                $db->prepare('UPDATE goldensite_products SET name=?,price=?,description=?,image_url=?,stock=?,status=? WHERE id=?')->execute([$name,$price,$description,$image,$stock,$status,$id]);
            }else $db->prepare('INSERT INTO goldensite_products (name,price,description,image_url,stock,status) VALUES (?,?,?,?,?,?)')->execute([$name,$price,$description,$image,$stock,$status]);
            $db->commit();
        }catch(\Throwable $error){$db->rollBack();throw $error;}
    }
}
