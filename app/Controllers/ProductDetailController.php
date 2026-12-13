<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\{CommerceCatalog,Database};
class ProductDetailController
{
    public function show(string $id): void
    {
        if(!CommerceCatalog::available())return;
        $id=filter_var($id,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $product=$id?CommerceCatalog::product(Database::getInstance()->getConnection(),$id):null;
        if(!$product){CommerceCatalog::page('Producto no encontrado','<h1>Producto no disponible</h1><a href="/tienda">Volver a la tienda</a>',404);return;}
        CommerceCatalog::view('product',compact('product'),$product['name']);
    }
}
