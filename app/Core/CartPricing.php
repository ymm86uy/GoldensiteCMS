<?php
declare(strict_types=1);
namespace App\Core;

final class CartPricing
{
    public static function quote(\PDO $db,array $cart,bool $lock=false): array
    {
        if(count($cart)>100)throw new \InvalidArgumentException('El carrito admite hasta 100 productos distintos.');
        $quantities=[];
        foreach($cart as $item){
            if(!is_array($item))throw new \InvalidArgumentException('Revisa el carrito.');
            $id=filter_var($item['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$quantity=filter_var($item['quantity']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100]]);
            if(!$id||!$quantity||isset($quantities[$id]))throw new \InvalidArgumentException('Producto o cantidad inválidos.');$quantities[$id]=$quantity;
        }
        ksort($quantities);$items=[];$cents=0;
        if($quantities){
            $query=$db->prepare('SELECT id,name,price,image_url,status,stock FROM goldensite_products WHERE id IN ('.implode(',',array_fill(0,count($quantities),'?')).') ORDER BY id'.($lock?' FOR UPDATE':''));$query->execute(array_keys($quantities));
            foreach($query->fetchAll(\PDO::FETCH_ASSOC) as $row){
                if($row['status']!=='active')throw new \InvalidArgumentException('Un producto ya no está disponible. Retíralo del carrito.');
                $qty=$quantities[(int)$row['id']];if($row['stock']!==null&&(int)$row['stock']<$qty)throw new \InvalidArgumentException('No hay existencias suficientes de '.$row['name'].'. Revisa la cantidad.');
                $unit=Money::cents((string)$row['price'],9999999999);$subtotal=$unit*$qty;$cents+=$subtotal;if($cents>9999999999)throw new \InvalidArgumentException('Importe fuera de rango.');
                $items[]=['id'=>(int)$row['id'],'name'=>$row['name'],'price'=>Money::decimal($unit),'unit_cents'=>$unit,'image_url'=>$row['image_url']??'','quantity'=>$qty,'subtotal'=>Money::decimal($subtotal),'stock_reserved'=>$row['stock']!==null];
            }
            if(count($items)!==count($quantities))throw new \InvalidArgumentException('Un producto ya no existe. Retíralo del carrito.');
        }
        $fingerprint=array_map(static fn($item)=>[$item['id'],$item['quantity'],$item['unit_cents']],$items);
        return ['items'=>$items,'total_cents'=>$cents,'total'=>Money::decimal($cents),'hash'=>hash('sha256',json_encode($fingerprint,JSON_THROW_ON_ERROR))];
    }
    public static function total(\PDO $db,array $cart): string { return self::quote($db,$cart)['total']; }
    public static function placeOrder(\PDO $db,array $cart,string $name,string $email,string $token,string $expectedHash): int
    {
        if($name===''||mb_strlen($name)>150||mb_strlen($email)>150||!filter_var($email,FILTER_VALIDATE_EMAIL)||!preg_match('/^[a-f0-9]{64}$/D',$token)||!preg_match('/^[a-f0-9]{64}$/D',$expectedHash))throw new \InvalidArgumentException('Revisa tus datos y vuelve a abrir el formulario.');
        $db->beginTransaction();
        try{
            $db->prepare('INSERT INTO goldensite_commerce_checkouts (request_token,cart_hash) VALUES (?,?) ON DUPLICATE KEY UPDATE request_token=VALUES(request_token)')->execute([$token,$expectedHash]);
            $query=$db->prepare('SELECT * FROM goldensite_commerce_checkouts WHERE request_token=? FOR UPDATE');$query->execute([$token]);$attempt=$query->fetch(\PDO::FETCH_ASSOC);
            if(!hash_equals($attempt['cart_hash'],$expectedHash))throw new \InvalidArgumentException('Abre de nuevo el resumen del pedido.');
            if($attempt['order_id']!==null){$db->commit();return (int)$attempt['order_id'];}
            $quote=self::quote($db,$cart,true);
            if(!$quote['items']||!hash_equals($expectedHash,$quote['hash']))throw new \InvalidArgumentException('El carrito o los precios cambiaron. Revisa el resumen antes de confirmar.');
            $db->prepare("INSERT INTO orders (customer_name,customer_email,total,status) VALUES (?,?,?,'pending')")->execute([$name,$email,$quote['total']]);$id=(int)$db->lastInsertId();
            $line=$db->prepare('INSERT INTO goldensite_commerce_order_items (order_id,product_id,product_name,unit_cents,quantity,stock_reserved) VALUES (?,?,?,?,?,?)');$stock=$db->prepare('UPDATE goldensite_products SET stock=stock-? WHERE id=?');
            foreach($quote['items'] as $item){$line->execute([$id,$item['id'],$item['name'],$item['unit_cents'],$item['quantity'],(int)$item['stock_reserved']]);if($item['stock_reserved'])$stock->execute([$item['quantity'],$item['id']]);}
            $db->prepare('UPDATE goldensite_commerce_checkouts SET order_id=? WHERE request_token=?')->execute([$id,$token]);$db->commit();return $id;
        }catch(\Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}
    }
    public static function resolveOrder(\PDO $db,int $id,string $state): void
    {
        if(!in_array($state,['pending','completed','cancelled'],true))throw new \InvalidArgumentException('Estado inválido.');
        $db->beginTransaction();
        try{
            $query=$db->prepare('SELECT status FROM orders WHERE id=? FOR UPDATE');$query->execute([$id]);$current=$query->fetchColumn();if($current===false)throw new \InvalidArgumentException('Pedido inexistente.');
            $query=$db->prepare('SELECT * FROM goldensite_commerce_order_items WHERE order_id=? ORDER BY product_id');$query->execute([$id]);$lines=$query->fetchAll(\PDO::FETCH_ASSOC);
            if($current!==$state){
                if($lines&&$current!=='pending')throw new \InvalidArgumentException('El pedido ya fue resuelto. No se reabre automáticamente.');
                if($lines&&$state==='cancelled'){$stock=$db->prepare('UPDATE goldensite_products SET stock=stock+? WHERE id=? AND stock IS NOT NULL');foreach($lines as $line)if($line['stock_reserved'])$stock->execute([$line['quantity'],$line['product_id']]);}
                $db->prepare('UPDATE orders SET status=? WHERE id=?')->execute([$state,$id]);
            }
            $db->commit();
        }catch(\Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}
    }
}
