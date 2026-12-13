<?php
// Included only by tests/install.php, on a new, disposable database and HTTP fixture.
use App\Core\{CartPricing,CommerceCatalog,SchemaMigrator};
$paths=['app/Core/CommerceCatalog.php','app/Core/CartPricing.php','app/Controllers/ShopController.php','app/Controllers/ProductDetailController.php','app/Controllers/CartController.php','app/Controllers/Admin/SalesController.php','views/admin/commerce.php','views/frontend/shop.php','views/frontend/product.php','views/frontend/cart.php','views/frontend/checkout.php','public/assets/commerce.css'];
foreach($paths as $path)checkInstall(copy($root.'/'.$path,$fixture.'/'.$path),'Código Commerce copiado: '.$path);
SchemaMigrator::migrate($db,file_get_contents($root.'/database/schema.sql'),['goldensite_products','goldensite_commerce_legacy_products','goldensite_commerce_order_items','goldensite_commerce_checkouts','orders']);
SchemaMigrator::migrate($db,file_get_contents($root.'/database/schema.sql'),['goldensite_products','goldensite_commerce_legacy_products','goldensite_commerce_order_items','goldensite_commerce_checkouts','orders']);
$marketBefore=[];foreach($db->query("SHOW TABLES LIKE 'goldensite_marketplace_%'")->fetchAll(PDO::FETCH_COLUMN) as $table)$marketBefore[$table]=$db->query('SELECT * FROM `'.$table.'`')->fetchAll();
checkInstall(installRequest('/tienda')['status']===403,'Catálogo desactivado protegido');
checkInstall(installRequest('/login',['csrf_token'=>installCsrf(installRequest('/login')),'email'=>'owner@example.test','password'=>$password])['status']===302,'Acceso administrador');
// Test-only identity lives in this disposable fixture. Never modifies the real issuer.
$keyOptions=['private_key_type'=>OPENSSL_KEYTYPE_EC,'curve_name'=>'prime256v1'];
$opensslConfig=dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';if(is_file($opensslConfig))$keyOptions['config']=$opensslConfig;
$key=openssl_pkey_new($keyOptions);if(!$key||!openssl_pkey_export($key,$private,null,$keyOptions))throw new RuntimeException('No se pudo crear la identidad temporal de pruebas.');
file_put_contents($fixture.'/config/license-public.pem',openssl_pkey_get_details($key)['key']);
if(is_file($fixture.'/config/catalog-policy.nfx'))unlink($fixture.'/config/catalog-policy.nfx');
$license=App\Core\LicenseCode::sign(['v'=>1,'id'=>bin2hex(random_bytes(16)),'m'=>'commerce-sales','d'=>'127.0.0.1','iat'=>time(),'exp'=>time()+3600],$private);
$csrf=installCsrf(installRequest('/admin/plugins'));
checkInstall(installRequest('/admin/plugins',['csrf_token'=>$csrf,'action_save_license'=>1,'module_id'=>'commerce-sales','license_key'=>$license])['status']===200,'Activación con firma de prueba válida');
$screen=installRequest('/admin/commerce');checkInstall($screen['status']===200&&str_contains($screen['body'],'Crear producto'),'Panel nativo');$csrf=installCsrf($screen);
$design=App\Core\CompositionStudio::defaults();$design['follow_theme']='1';$design['html_sha256']=hash('sha256','');
$setting=$db->prepare('INSERT INTO settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
foreach(['builder_published_spec'=>json_encode($design),'use_ai_frontend'=>'1'] as $key=>$value)$setting->execute([$key,$value]);
$form=['csrf_token'=>$csrf,'action'=>'save_product','product_id'=>'0','name'=>"Diseño d'autor",'price'=>'12.34','stock'=>'3','description'=>'Producto de prueba','status'=>'active','image_url'=>''];
checkInstall(installRequest('/admin/commerce',array_diff_key($form,['csrf_token'=>1]))['status']===403,'CSRF al crear producto');
checkInstall(installRequest('/admin/commerce',$form)['status']===303,'Creación de producto');$id=(int)$db->query('SELECT MAX(id) FROM goldensite_products')->fetchColumn();
$catalogue=installRequest('/tienda');checkInstall($catalogue['status']===200&&str_contains(html_entity_decode($catalogue['body']),"Diseño d'autor"),'Catálogo usa el producto administrado');
checkInstall(str_contains($catalogue['body'],'gs-site')&&str_contains($catalogue['body'],'commerce.css')&&str_contains($catalogue['body'],'Política y preferencias de cookies'),'Tienda integrada con composición, estilos y pie sin fallo de buffers');
checkInstall(installRequest('/producto/'.$id)['status']===200&&str_contains(installRequest('/producto/'.$id)['body'],'12.34'),'Detalle usa el mismo precio');
checkInstall(installRequest('/producto/999999')['status']===404,'Detalle inexistente');
$db->exec("UPDATE goldensite_products SET status='draft' WHERE id=$id");checkInstall(installRequest('/producto/'.$id)['status']===404,'Producto borrador no es público');
$db->exec("UPDATE goldensite_products SET status='archived' WHERE id=$id");checkInstall(installRequest('/producto/'.$id)['status']===404,'Producto retirado no es público');
$db->exec("UPDATE goldensite_products SET status='active' WHERE id=$id");
checkInstall(installRequest('/cart/add',['product_id'=>$id,'quantity'=>1])['status']===403,'CSRF del carrito');
$add=static fn($qty,$extra=[])=>installRequest('/cart/add',array_replace(['csrf_token'=>$csrf,'product_id'=>$id,'quantity'=>$qty],$extra));
checkInstall($add(2,['price'=>'0.01'])['status']===303,'Añadir al carrito');
checkInstall(str_contains(installRequest('/cart')['body'],'24.68'),'Precio manipulado ignorado');
foreach([0,-1,101,4] as $invalid){$add($invalid,['replace'=>'1']);checkInstall(str_contains(installRequest('/cart')['body'],'24.68'),'Cantidad inválida conserva carrito: '.$invalid);}
$checkout=installRequest('/checkout');preg_match('/name="request_token" value="([a-f0-9]{64})"/',$checkout['body'],$token);checkInstall(isset($token[1]),'Token idempotente de pedido');
$db->exec('UPDATE goldensite_products SET price=13.00 WHERE id='.$id);
$submit=['csrf_token'=>$csrf,'request_token'=>$token[1],'customer_name'=>'Cliente local','customer_email'=>'customer@example.test'];
checkInstall(installRequest('/checkout',$submit)['status']===422,'Precio actualizado exige nueva revisión');checkInstall((int)$db->query('SELECT COUNT(*) FROM orders')->fetchColumn()===0,'Cambio de precio no crea pedido');
$checkout=installRequest('/checkout');preg_match('/name="request_token" value="([a-f0-9]{64})"/',$checkout['body'],$token);$submit['request_token']=$token[1];
$placed=installRequest('/checkout',$submit);checkInstall($placed['status']===303,'Pedido confirmado pendiente');$order=(int)$db->query('SELECT MAX(id) FROM orders')->fetchColumn();
checkInstall(installRequest('/checkout',$submit)['status']===303&&(int)$db->query('SELECT COUNT(*) FROM orders')->fetchColumn()===1,'Reintento HTTP no duplica pedido');
checkInstall((int)$db->query('SELECT stock FROM goldensite_products WHERE id='.$id)->fetchColumn()===1,'Stock descontado una sola vez');
checkInstall($db->query('SELECT total FROM orders WHERE id='.$order)->fetchColumn()==='26.00','Total persistido correcto');
checkInstall((int)$db->query('SELECT quantity FROM goldensite_commerce_order_items WHERE order_id='.$order)->fetchColumn()===2,'Detalle de pedido persistido');
$resolve=['csrf_token'=>$csrf,'action'=>'resolve_order','order_id'=>$order,'status'=>'cancelled'];
checkInstall(installRequest('/admin/commerce',$resolve)['status']===303,'Cancelación administrativa');installRequest('/admin/commerce',$resolve);
checkInstall((int)$db->query('SELECT stock FROM goldensite_products WHERE id='.$id)->fetchColumn()===3,'Cancelar dos veces devuelve inventario una vez');
$resolve['status']='pending';checkInstall(installRequest('/admin/commerce',$resolve)['status']===422,'Pedido cancelado no se reabre');
// Concurrency: two processes attempt the same last unit under transaction locks.
$db->exec('UPDATE goldensite_products SET stock=1 WHERE id='.$id);
$cart=[['id'=>$id,'quantity'=>1]];$quote=CartPricing::quote($db,$cart);$dsn='mysql:host='.$config['db_host'].';port='.$config['db_port'].';dbname='.$database.';charset=utf8mb4';
$job=['dsn'=>$dsn,'user'=>$config['db_user'],'pass'=>$config['db_pass'],'cart'=>$cart,'hash'=>$quote['hash']];
file_put_contents($fixture.'/storage/commerce-job.json',json_encode($job));
$worker=<<<'PHP'
<?php
require $argv[1].'/vendor/autoload.php';$j=json_decode(file_get_contents($argv[1].'/storage/commerce-job.json'),true);$db=new PDO($j['dsn'],$j['user'],$j['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);try{echo App\Core\CartPricing::placeOrder($db,$j['cart'],'Concurrent buyer','buyer@example.test',$argv[2],$j['hash']);}catch(InvalidArgumentException){echo 'unavailable';}
PHP;
file_put_contents($fixture.'/storage/commerce-worker.php',$worker);
$run=static function(string $token)use($fixture){$p=proc_open([PHP_BINARY,$fixture.'/storage/commerce-worker.php',$fixture,$token],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);fclose($pipes[0]);return [$p,$pipes];};
$a=$run(bin2hex(random_bytes(32)));$b=$run(bin2hex(random_bytes(32)));$results=[];foreach([$a,$b] as [$p,$pipes]){$results[]=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);checkInstall(proc_close($p)===0&&$err==='','Proceso concurrente sin errores');}
checkInstall(count(array_filter($results,'ctype_digit'))===1&&count(array_filter($results,static fn($v)=>$v==='unavailable'))===1,'La última unidad se asigna a un solo comprador');
checkInstall((int)$db->query('SELECT stock FROM goldensite_products WHERE id='.$id)->fetchColumn()===0,'Inventario concurrente nunca negativo');
$db->exec('UPDATE goldensite_products SET stock=5 WHERE id='.$id);$job['hash']=CartPricing::quote($db,$cart)['hash'];file_put_contents($fixture.'/storage/commerce-job.json',json_encode($job));$same=bin2hex(random_bytes(32));$before=(int)$db->query('SELECT COUNT(*) FROM orders')->fetchColumn();
$a=$run($same);$b=$run($same);$results=[];foreach([$a,$b] as [$p,$pipes]){$results[]=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);checkInstall(proc_close($p)===0&&$err==='','Reintentos concurrentes sin errores');}
checkInstall($results[0]===$results[1]&&ctype_digit($results[0])&&(int)$db->query('SELECT COUNT(*) FROM orders')->fetchColumn()===$before+1,'Mismo token concurrente produce un único pedido');
checkInstall((int)$db->query('SELECT stock FROM goldensite_products WHERE id='.$id)->fetchColumn()===4,'Idempotencia concurrente descuenta una vez');
// Explicit migration preserves original products and handles colliding numeric IDs.
$db->exec("INSERT INTO products (id,name,price,stock) VALUES ($id,'Catálogo anterior',7.20,9)");
$legacyBefore=$db->query('SELECT * FROM products')->fetchAll();checkInstall(CommerceCatalog::importLegacy($db)===1&&CommerceCatalog::importLegacy($db)===0,'Importación repetible sin duplicados');
$mapped=(int)$db->query('SELECT product_id FROM goldensite_commerce_legacy_products WHERE legacy_id='.$id)->fetchColumn();checkInstall($mapped!==$id&&CommerceCatalog::product($db,$mapped)===null,'IDs antiguos vinculados sin publicar borrador');checkInstall($legacyBefore===$db->query('SELECT * FROM products')->fetchAll(),'Productos anteriores intactos');
$_SESSION=['cart'=>[['id'=>$id,'quantity'=>2,'price'=>'0.01']]];CommerceCatalog::initializeCart($db);checkInstall($_SESSION['cart'][$mapped]['quantity']===2&&!isset($_SESSION['cart'][$mapped]['price']),'Carrito anterior remapeado sin precio del cliente');
$db->exec("INSERT INTO goldensite_products (name,price,status) VALUES ('Sin inventario limitado',1.00,'active')");$unlimited=(int)$db->lastInsertId();checkInstall(CartPricing::quote($db,[['id'=>$unlimited,'quantity'=>100]])['total']==='100.00','Productos anteriores sin inventario siguen disponibles');
// Stale edit cannot overwrite inventory changed after loading the admin form.
$edit=installRequest('/admin/commerce?id='.$id);preg_match('/name="revision" value="([a-f0-9]{64})"/',$edit['body'],$rev);$db->exec('UPDATE goldensite_products SET stock=7 WHERE id='.$id);
checkInstall(installRequest('/admin/commerce',array_replace($form,['product_id'=>$id,'revision'=>$rev[1]]))['status']===422,'Edición desactualizada no sobrescribe inventario');
checkInstall((int)$db->query('SELECT stock FROM goldensite_products WHERE id='.$id)->fetchColumn()===7,'Inventario nuevo conservado');
$fresh=installRequest('/admin/commerce?id='.$id);preg_match('/name="revision" value="([a-f0-9]{64})"/',$fresh['body'],$rev);
checkInstall(installRequest('/admin/commerce',array_replace($form,['product_id'=>$id,'revision'=>$rev[1],'stock'=>'']))['status']===422,'Pedidos pendientes impiden cambiar a inventario sin límite');
$add(1,['replace'=>'1']);checkInstall(installRequest('/cart/remove',['csrf_token'=>$csrf,'id'=>$id])['status']===303&&str_contains(installRequest('/cart')['body'],'vacío'),'Retirar producto');
$add(1);installRequest('/cart/remove',['csrf_token'=>$csrf,'clear_cart'=>'1']);checkInstall(str_contains(installRequest('/cart')['body'],'vacío'),'Vaciar carrito');
$otherCookie=$cookie;$cookie=$fixture.'/storage/other-buyer.cookie';checkInstall(installRequest('/checkout?pedido='.$order)['status']===303,'Otro visitante no accede al comprobante');$cookie=$otherCookie;
foreach($marketBefore as $table=>$rows)checkInstall($db->query('SELECT * FROM `'.$table.'`')->fetchAll()===$rows,'Marketplace intacto: '.$table);
checkInstall(!preg_match('/PHP (?:Warning|Fatal error)|PDOException|Deprecated:/',file_get_contents($log)),'Registro HTTP sin avisos ni errores');
