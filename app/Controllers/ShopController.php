<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\{CommerceCatalog,Database,FrontendEngine};
class ShopController
{
    public static function isSalesLicenseValid(): bool { return FrontendEngine::isModuleActive('commerce-sales'); }
    public function index(): void
    {
        if(!CommerceCatalog::available())return;
        $page=max(1,min(10000,filter_var($_GET['page']??1,FILTER_VALIDATE_INT)?:1));
        $db=Database::getInstance()->getConnection();$rows=$db->query("SELECT * FROM goldensite_products WHERE status='active' ORDER BY id DESC LIMIT 21 OFFSET ".(($page-1)*20))->fetchAll(\PDO::FETCH_ASSOC);
        $hasNext=count($rows)>20;$products=array_slice($rows,0,20);
        CommerceCatalog::view('shop',compact('products','page','hasNext'),'Tienda');
    }
}
