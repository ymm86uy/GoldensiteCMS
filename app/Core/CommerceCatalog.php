<?php
declare(strict_types=1);
namespace App\Core;

/** Single product source for Commerce & Sales. Marketplace remains independent. */
final class CommerceCatalog
{
    public static function product(\PDO $db,int $id): ?array
    {
        $query=$db->prepare("SELECT * FROM goldensite_products WHERE id=? AND status='active'");$query->execute([$id]);return $query->fetch(\PDO::FETCH_ASSOC)?:null;
    }
    public static function page(string $title,string $content,int $status=200): void
    {
        http_response_code($status);header('Cache-Control: private, no-store');
        $content='<link rel="stylesheet" href="/assets/commerce.css"><section class="gs-commerce">'.$content.'</section>';
        $document=CompositionStudio::publicDocument($title,$content);
        if($document!==null){echo FrontendRuntime::decorate($document);return;}
        $siteTitle=$title.' · '.Settings::get('site_title','GoldenSiteCMS');require dirname(__DIR__,2).'/views/layouts/main.php';
    }
    public static function view(string $view,array $values,string $title,int $status=200): void
    {
        if(!in_array($view,['shop','product','cart','checkout'],true))throw new \LogicException('Vista de Commerce desconocida.');
        $e=ConsoleView::escape(...);$csrfToken=Csrf::generate();extract($values,EXTR_SKIP);ob_start();require dirname(__DIR__,2).'/views/frontend/'.$view.'.php';self::page($title,ob_get_clean(),$status);
    }
    public static function available(): bool
    {
        if(FrontendEngine::isModuleActive('commerce-sales'))return true;
        self::page('Tienda no disponible','<h1>Tienda no disponible</h1><p>El catálogo de esta tienda no está habilitado.</p><a href="/">Volver al inicio</a>',403);return false;
    }
    public static function image(string $url): string
    {
        if(str_starts_with($url,'https://'))return Navigation::safeUrl($url)?$url:'';
        try{CompositionStudio::imagePath($url);return $url;}catch(\InvalidArgumentException){return '';}
    }
    public static function initializeCart(\PDO $db): void
    {
        if(($_SESSION['commerce_cart_schema']??'')==='goldensite-products-1')return;
        $old=$_SESSION['cart']??[];$_SESSION['cart']=[];
        if(is_array($old)&&$old){
            $_SESSION['commerce_previous_cart']=$old;$map=$db->prepare('SELECT product_id FROM goldensite_commerce_legacy_products WHERE legacy_id=?');
            foreach($old as $item){if(!is_array($item))continue;$map->execute([(int)($item['id']??0)]);$id=$map->fetchColumn();$qty=filter_var($item['quantity']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100]]);if($id&&$qty)$_SESSION['cart'][(int)$id]=['id'=>(int)$id,'quantity'=>$qty];}
            $_SESSION['commerce_notice']='Revisa el carrito después de actualizar el catálogo. Conservamos la selección anterior para su revisión.';
        }
        $_SESSION['commerce_cart_schema']='goldensite-products-1';
    }
    public static function importLegacy(\PDO $db): int
    {
        $db->beginTransaction();
        try{
            $rows=$db->query('SELECT p.* FROM products p LEFT JOIN goldensite_commerce_legacy_products m ON m.legacy_id=p.id WHERE m.legacy_id IS NULL ORDER BY p.id LIMIT 100 FOR UPDATE')->fetchAll(\PDO::FETCH_ASSOC);
            $insert=$db->prepare("INSERT INTO goldensite_products (name,price,description,image_url,stock,status) VALUES (?,?,?,?,?,'draft')");$map=$db->prepare('INSERT INTO goldensite_commerce_legacy_products (legacy_id,product_id) VALUES (?,?)');
            foreach($rows as $row){$price=Money::decimal(Money::cents((string)$row['price'],9999999999));$insert->execute([mb_substr($row['name'],0,150),$price,$row['description'],mb_substr($row['image_url']??'',0,255),max(0,(int)$row['stock'])]);$map->execute([$row['id'],(int)$db->lastInsertId()]);}
            $db->commit();return count($rows);
        }catch(\Throwable $error){$db->rollBack();throw $error;}
    }
}
