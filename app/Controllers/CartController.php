<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\{CartPricing,CommerceCatalog,Database,RequestGuard};
class CartController
{
    public static function isSalesLicenseValid(): bool { return ShopController::isSalesLicenseValid(); }
    private function database(): \PDO { $db=Database::getInstance()->getConnection();CommerceCatalog::initializeCart($db);return $db; }
    public function index(): void
    {
        if(!CommerceCatalog::available())return;$db=$this->database();$error='';$quote=null;
        $notice=$_SESSION['commerce_notice']??'';unset($_SESSION['commerce_notice']);
        try{$quote=CartPricing::quote($db,$_SESSION['cart']??[]);$cart=$quote['items'];}
        catch(\InvalidArgumentException $exception){$error=$exception->getMessage();$cart=[];foreach($_SESSION['cart']??[] as $item)if(is_array($item))$cart[]=['id'=>(int)($item['id']??0),'name'=>'Producto #'.(int)($item['id']??0),'quantity'=>(int)($item['quantity']??0)];}
        CommerceCatalog::view('cart',compact('cart','quote','notice','error'),'Tu carrito');
    }
    public function add(): void
    {
        RequestGuard::post();if(!CommerceCatalog::available())return;$db=$this->database();
        try{
            $id=filter_var($_POST['product_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$quantity=filter_var($_POST['quantity']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100]]);
            if(!$id||!$quantity)throw new \InvalidArgumentException('Selecciona un producto y una cantidad válida.');
            $next=$_SESSION['cart']??[];$qty=($_POST['replace']??'')==='1'?$quantity:(int)($next[$id]['quantity']??0)+$quantity;
            $next[$id]=['id'=>$id,'quantity'=>$qty];CartPricing::quote($db,$next);$_SESSION['cart']=$next;unset($_SESSION['commerce_checkout']);$_SESSION['commerce_notice']='Carrito actualizado.';
        }catch(\InvalidArgumentException $error){$_SESSION['commerce_notice']=$error->getMessage();}
        header('Location: /cart',true,303);
    }
    public function remove(): void
    {
        RequestGuard::post();if(!CommerceCatalog::available())return;$this->database();
        if(($_POST['clear_cart']??'')==='1')$_SESSION['cart']=[];
        else{$id=filter_var($_POST['id']??$_POST['product_id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($id)unset($_SESSION['cart'][$id]);}
        unset($_SESSION['commerce_checkout']);header('Location: /cart',true,303);
    }
    public function checkout(): void
    {
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST')RequestGuard::post();
        if(!CommerceCatalog::available())return;$db=$this->database();$error='';$quote=null;$receipt=null;
        $token=is_string($_POST['request_token']??null)?$_POST['request_token']:'';
        if($_SERVER['REQUEST_METHOD']==='POST'&&isset($_SESSION['commerce_receipts'][$token])){header('Location: /checkout?pedido='.(int)$_SESSION['commerce_receipts'][$token],true,303);return;}
        $receiptId=filter_var($_GET['pedido']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if($receiptId&&in_array($receiptId,$_SESSION['commerce_receipts']??[],true)){
            $query=$db->prepare('SELECT id,total,status FROM orders WHERE id=?');$query->execute([$receiptId]);$receipt=$query->fetch(\PDO::FETCH_ASSOC);
            if($receipt){CommerceCatalog::view('checkout',compact('receipt','quote','error'),'Estado del pedido');return;}
        }
        $cart=$_SESSION['cart']??[];if(!$cart){header('Location: /cart',true,303);return;}
        try{
            $quote=CartPricing::quote($db,$cart);
            if($_SERVER['REQUEST_METHOD']==='POST'){
                $attempt=$_SESSION['commerce_checkout']??[];
                if(!isset($attempt['token'])||!hash_equals($attempt['token'],$token))throw new \InvalidArgumentException('Vuelve a abrir el resumen del pedido.');
                $name=is_string($_POST['customer_name']??null)?trim($_POST['customer_name']):'';$email=is_string($_POST['customer_email']??null)?trim($_POST['customer_email']):'';
                $id=CartPricing::placeOrder($db,$cart,$name,$email,$token,$attempt['hash']);
                $_SESSION['commerce_receipts'][$token]=$id;$_SESSION['commerce_receipts']=array_slice($_SESSION['commerce_receipts'],-10,null,true);$_SESSION['cart']=[];unset($_SESSION['commerce_checkout']);
                header('Location: /checkout?pedido='.$id,true,303);return;
            }
        }catch(\InvalidArgumentException $exception){$error=$exception->getMessage();}
        if($quote&&(!isset($_SESSION['commerce_checkout'])||!hash_equals($_SESSION['commerce_checkout']['hash'],$quote['hash'])))$_SESSION['commerce_checkout']=['token'=>bin2hex(random_bytes(32)),'hash'=>$quote['hash']];
        $requestToken=$_SESSION['commerce_checkout']['token']??'';
        CommerceCatalog::view('checkout',compact('receipt','quote','error','requestToken'),'Revisar pedido',$error!==''?422:200);
    }
}
