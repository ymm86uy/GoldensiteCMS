<?php
// Native HTTP authorization plus a deterministic provider transport; no real charges.
$paymentScreen=installRequest('/admin/marketplace');$paymentCsrf=installCsrf($paymentScreen);
$paymentPost=static fn(array $fields)=>installRequest('/admin/marketplace',['csrf_token'=>$paymentCsrf,'current_password'=>$password]+$fields);
$bankSettings=['action'=>'save_payment_settings','payment_provider'=>'bank_transfer','payment_mode'=>'test','bank_instructions'=>"Cuenta bancaria de prueba\nUsa tu reserva como referencia"];
checkInstall($paymentPost($bankSettings)['status']===303,'Configuración válida autorizada');
checkInstall(installRequest('/admin/marketplace',['csrf_token'=>$paymentCsrf,'current_password'=>'wrong']+$bankSettings)['status']===422,'Contraseña incorrecta no cambia configuración');
checkInstall(installRequest('/admin/marketplace',['csrf_token'=>'wrong','current_password'=>$password]+$bankSettings)['status']===403,'CSRF requerido para configurar pagos');
$cookie=$members['bob']['cookie'];
$deniedSettings=installRequest('/admin/marketplace',['csrf_token'=>installCsrf(installRequest('/marketplace')),'current_password'=>$memberPassword]+$bankSettings);
checkInstall(in_array($deniedSettings['status'],[302,403],true),'Un comprador no configura la pasarela HTTP '.$deniedSettings['status']);
$cookie=$adminCookie;
checkInstall($marketPost('save_product',['product_id'=>0,'vendor_id'=>$marketVendor,'title'=>'Producto de pago','description'=>'Prueba aislada','category'=>'Tecnología de prueba','image_url'=>'','price'=>'10.00','stock'=>20,'status'=>'published'])['status']===303,'Producto para flujo de pago');
$paymentProduct=(int)$db->query("SELECT id FROM goldensite_marketplace_products WHERE title='Producto de pago'")->fetchColumn();
foreach(file($fixture.'/.env',FILE_IGNORE_NEW_LINES) as $envLine)if(preg_match('/^APP_KEY=(.*)$/D',$envLine,$envMatch)){
 $fixtureKey=json_decode($envMatch[1],true);putenv('APP_KEY='.(is_string($fixtureKey)?$fixtureKey:trim($envMatch[1],"'\"")));
}
putenv('APP_URL='.$fixtureOrigin);App\Core\Settings::reset();
$buyerId=(int)$admin[0]['id'];$bankId=App\Core\MarketplaceReservations::reserve($buyerId,$paymentProduct,1,bin2hex(random_bytes(16)));
checkInstall(App\Core\MarketplacePayments::start($bankId,$buyerId)===null,'Transferencia no simula cobro automático');
$paymentRow=static fn(int $id)=>$db->query('SELECT * FROM goldensite_marketplace_reservations WHERE id='.$id)->fetch();
checkInstall($paymentRow($bankId)['payment_status']==='pending','Transferencia espera confirmación');
$blocked=false;try{App\Core\MarketplaceReservations::resolve($bankId,'cancelled',$buyerId);}catch(\InvalidArgumentException){$blocked=true;}checkInstall($blocked,'No devuelve stock de un pago abierto');
checkInstall($paymentPost(['action'=>'confirm_bank','reservation_id'=>$bankId,'payment_reference'=>'BANK-FIXTURE-1'])['status']===303,'Admin verifica ingreso bancario con contraseña');
App\Core\MarketplacePayments::confirmDelivery($bankId,$buyerId);checkInstall($paymentRow($bankId)['delivery_confirmed_at']===null,'No confirma entrega antes de atender');
App\Core\MarketplaceReservations::resolve($bankId,'fulfilled');
App\Core\MarketplacePayments::confirmDelivery($bankId,$members['bob']['user']);checkInstall($paymentRow($bankId)['delivery_confirmed_at']===null,'Otra cuenta no confirma entrega');
checkInstall(installRequest('/marketplace',['csrf_token'=>$paymentCsrf,'action'=>'confirm_delivery','reservation_id'=>$bankId])['status']===303,'Comprador confirma entrega por HTTP');
checkInstall($paymentRow($bankId)['settlement_status']==='ready','Entrega pagada habilita liquidación');
checkInstall($paymentPost(['action'=>'record_settlement','reservation_id'=>$bankId,'payment_reference'=>'PAYOUT-FIXTURE-1'])['status']===303,'Registra transferencia al vendedor');
checkInstall($paymentPost(['action'=>'record_settlement','reservation_id'=>$bankId,'payment_reference'=>'PAYOUT-FIXTURE-2'])['status']===422,'Evita liquidación duplicada');

$stripeSecret='sk_test_'.bin2hex(random_bytes(24));$webhookSecret='whsec_'.bin2hex(random_bytes(24));
$stripeSettings=['action'=>'save_payment_settings','payment_provider'=>'stripe','payment_mode'=>'test','stripe_3ds'=>'challenge','stripe_secret'=>$stripeSecret,'stripe_webhook'=>$webhookSecret,'bank_instructions'=>$bankSettings['bank_instructions']];
checkInstall($paymentPost(array_replace($stripeSettings,['stripe_3ds'=>'disabled']))['status']===422,'No admite desactivar la autenticación bancaria');
checkInstall($paymentPost($stripeSettings)['status']===303,'Guarda Stripe en entorno de pruebas');
$cipher=$db->query("SELECT setting_value FROM settings WHERE setting_key='marketplace_stripe_secret'")->fetchColumn();
checkInstall(str_starts_with($cipher,'enc:v1:')&&!str_contains($cipher,$stripeSecret),'Clave cifrada en almacenamiento');
$screen=installRequest('/admin/marketplace');checkInstall(!str_contains($screen['body'],$stripeSecret)&&!str_contains($screen['body'],$webhookSecret),'Backend no refleja secretos');
App\Core\Settings::reset();
$stripeId=App\Core\MarketplaceReservations::reserve($buyerId,$paymentProduct,1,bin2hex(random_bytes(16)));
$calls=0;$captured=[];
$gateway=new App\Core\StripeCheckout(static function($url,$fields,$headers)use(&$calls,&$captured){
 $calls++;$captured=[$url,$fields,$headers];
 return ['status'=>200,'body'=>json_encode(['id'=>'cs_test_fixture12345','url'=>'https://checkout.stripe.com/c/pay/cs_test_fixture12345','client_reference_id'=>$fields['client_reference_id'],'amount_total'=>$fields['line_items'][0]['price_data']['unit_amount'],'currency'=>'usd','livemode'=>false])];
});
$stripeUrl=App\Core\MarketplacePayments::start($stripeId,$buyerId,$gateway);
checkInstall($stripeUrl==='https://checkout.stripe.com/c/pay/cs_test_fixture12345'&&$calls===1,'Checkout usa transporte de proveedor sin cargo real en prueba');
checkInstall($captured[0]==='https://api.stripe.com/v1/checkout/sessions'&&$captured[1]['line_items'][0]['price_data']['unit_amount']===1000,'Importe y endpoint calculados en servidor');
checkInstall($captured[1]['payment_method_options']['card']['request_three_d_secure']==='challenge','Solicita preferencia de desafío 3DS en la API del proveedor');
checkInstall($paymentPost(['action'=>'save_payment_settings','payment_provider'=>'stripe','payment_mode'=>'test','bank_instructions'=>$bankSettings['bank_instructions'],'stripe_3ds'=>'automatic'])['status']===422,'Conserva la política 3DS mientras el intento está abierto');
checkInstall(App\Core\MarketplacePayments::start($stripeId,$buyerId,$gateway)===$stripeUrl&&$calls===1,'Doble clic reutiliza sesión sin otro cargo');
$stripeRow=$paymentRow($stripeId);checkInstall((int)$stripeRow['platform_commission_cents']===125&&(int)$stripeRow['vendor_earnings_cents']===875,'Snapshot de comisión e ingreso exactos');
App\Core\Settings::set('marketplace_commission_percent','20.00');checkInstall((int)$paymentRow($stripeId)['platform_commission_cents']===125,'Cambio de porcentaje no reescribe un pago iniciado');
checkInstall($paymentPost($bankSettings)['status']===422,'Bloquea cambio de proveedor mientras hay pagos abiertos');
$return=installRequest('/marketplace?tab=orders&payment_return=1');checkInstall($return['status']===200&&$paymentRow($stripeId)['payment_status']==='pending','La URL de retorno no acredita pago');
$object=['id'=>'cs_test_fixture12345','client_reference_id'=>(string)$stripeId,'metadata'=>['reservation_id'=>(string)$stripeId,'payment_token'=>$stripeRow['payment_token']],'amount_total'=>1000,'currency'=>'usd','payment_status'=>'paid','payment_intent'=>'pi_fixture123456789'];
$sendPayment=static function(array $object,string $type='checkout.session.completed',bool $live=false,?int $at=null)use($webhookSecret){
 $body=json_encode(['id'=>'evt_'.bin2hex(random_bytes(8)),'type'=>$type,'livemode'=>$live,'data'=>['object'=>$object]],JSON_THROW_ON_ERROR);$at??=time();
 return installRequest(App\Core\MarketplacePayments::WEBHOOK,$body,['Content-Type: application/json','Stripe-Signature: t='.$at.',v1='.hash_hmac('sha256',$at.'.'.$body,$webhookSecret)]);
};
checkInstall(installRequest(App\Core\MarketplacePayments::WEBHOOK,'{}',['Content-Type: application/json'])['status']===400,'Webhook sin firma no omite autenticación');
checkInstall($sendPayment($object,'checkout.session.completed',false,time()-301)['status']===400,'Rechaza firma vencida');
checkInstall($sendPayment(array_replace($object,['amount_total'=>999]))['status']===400,'Rechaza total distinto');
checkInstall($sendPayment($object,'checkout.session.completed',true)['status']===400,'Rechaza evento de otro entorno');
checkInstall($paymentRow($stripeId)['payment_status']==='pending','Eventos falsos no confirman pago');
checkInstall($sendPayment($object)['status']===200&&$paymentRow($stripeId)['payment_status']==='paid','Firma e importe válidos confirman pago');
$stamp=$paymentRow($stripeId)['payment_verified_at'];checkInstall($sendPayment($object)['status']===200&&$paymentRow($stripeId)['payment_verified_at']===$stamp,'Evento repetido es idempotente');
checkInstall($sendPayment(array_replace($object,['payment_status'=>'unpaid']),'checkout.session.expired')['status']===200&&$paymentRow($stripeId)['payment_status']==='paid','Evento vencido fuera de orden no deshace pago');
$set=$db->prepare('INSERT INTO settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');$set->execute(['maintenance_mode','1']);
checkInstall($sendPayment($object)['status']===200,'Webhook firmado funciona durante mantenimiento');$set->execute(['maintenance_mode','0']);
checkInstall($sendPayment(['payment_intent'=>$object['payment_intent']],'charge.refunded')['status']===200&&$paymentRow($stripeId)['payment_status']==='review','Reembolso detiene liquidación');
checkInstall($sendPayment($object)['status']===200&&$paymentRow($stripeId)['payment_status']==='review','Repetir éxito no elimina revisión de reembolso');
$row2=App\Core\MarketplaceReservations::reserve($buyerId,$paymentProduct,1,bin2hex(random_bytes(16)));
$gateway2=new App\Core\StripeCheckout(static function($url,$fields,$headers){return ['status'=>200,'body'=>json_encode(['id'=>'cs_test_second12345','url'=>'https://checkout.stripe.com/c/pay/cs_test_second12345','client_reference_id'=>$fields['client_reference_id'],'amount_total'=>1000,'currency'=>'usd','livemode'=>false])];});
App\Core\MarketplacePayments::start($row2,$buyerId,$gateway2);$second=$paymentRow($row2);
checkInstall($sendPayment(['payment_intent'=>'pi_second123456789'],'charge.dispute.created')['status']===200,'Retiene disputa recibida antes del pago');
$object2=array_replace($object,['id'=>'cs_test_second12345','client_reference_id'=>(string)$row2,'metadata'=>['reservation_id'=>(string)$row2,'payment_token'=>$second['payment_token']],'payment_intent'=>'pi_second123456789']);
checkInstall($sendPayment($object2)['status']===200&&$paymentRow($row2)['payment_status']==='review','Éxito tardío no ignora disputa anterior');
App\Core\Settings::reset();
$recoveryId=App\Core\MarketplaceReservations::reserve($buyerId,$paymentProduct,1,bin2hex(random_bytes(16)));
$lostToken='';$lostHeaders=[];
$lostGateway=new App\Core\StripeCheckout(static function($url,$fields,$headers)use(&$lostToken,&$lostHeaders){$lostToken=$fields['metadata']['payment_token'];$lostHeaders=$headers;throw new \RuntimeException('Fixture: respuesta perdida');});
$lost=false;try{App\Core\MarketplacePayments::start($recoveryId,$buyerId,$lostGateway);}catch(\RuntimeException){$lost=true;}
checkInstall($lost&&$paymentRow($recoveryId)['payment_status']==='preparing','Conserva intento incierto sin liberar inventario');
$sessionFor=static function(int $id,string $sid)use($paymentRow){$r=$paymentRow($id);return ['id'=>$sid,'object'=>'checkout.session','client_reference_id'=>(string)$id,'metadata'=>['reservation_id'=>(string)$id,'payment_token'=>$r['payment_token']],'amount_total'=>(int)$r['total_cents'],'currency'=>'usd','payment_status'=>'unpaid','payment_intent'=>null,'status'=>'open','livemode'=>false,'url'=>'https://checkout.stripe.com/c/pay/'.$sid];};
$openSession=$sessionFor($recoveryId,'cs_test_recovery12345');$readCalls=0;$readMethod='';
$readGateway=new App\Core\StripeCheckout(static function($url,$fields,$headers,$method='POST')use(&$readCalls,&$readMethod,$openSession){$readCalls++;$readMethod=$method;return ['status'=>200,'body'=>json_encode($openSession)];});
App\Core\MarketplacePayments::reconcile($recoveryId,$openSession['id'],$readGateway);
checkInstall($readCalls===1&&$readMethod==='GET'&&$paymentRow($recoveryId)['payment_status']==='pending','Conciliación consulta sesión sin crear cargos');
checkInstall($paymentRow($recoveryId)['payment_token']===$lostToken&&$paymentRow($recoveryId)['payment_reference']===$openSession['id'],'Recupera sesión del mismo intento');
checkInstall(App\Core\MarketplacePayments::start($recoveryId,$buyerId,$lostGateway)===$openSession['url'],'Reanuda sesión recuperada sin volver a crearla');
$otherBefore=$paymentRow($stripeId);$crossSession=array_replace($openSession,['client_reference_id'=>(string)$stripeId]);
$crossGateway=new App\Core\StripeCheckout(static fn()=>['status'=>200,'body'=>json_encode($crossSession)]);
$crossBlocked=false;try{App\Core\MarketplacePayments::reconcile($recoveryId,$openSession['id'],$crossGateway);}catch(\InvalidArgumentException){$crossBlocked=true;}
checkInstall($crossBlocked&&$paymentRow($stripeId)===$otherBefore&&$paymentRow($recoveryId)['payment_status']==='pending','Impide conciliar otra reserva desde el formulario seleccionado');
$paidSession=array_replace($openSession,['status'=>'complete','payment_status'=>'paid','url'=>null,'payment_intent'=>['id'=>'pi_recovery123456789','latest_charge'=>['amount_refunded'=>0,'disputed'=>false]]]);
$paidGateway=new App\Core\StripeCheckout(static fn()=>['status'=>200,'body'=>json_encode($paidSession)]);
App\Core\MarketplacePayments::reconcile($recoveryId,$openSession['id'],$paidGateway);
checkInstall($paymentRow($recoveryId)['payment_status']==='paid','Conciliación verifica cobro actual sin reembolso ni disputa');
$refundSession=$paidSession;$refundSession['payment_intent']['latest_charge']['amount_refunded']=100;
App\Core\MarketplacePayments::reconcile($recoveryId,$openSession['id'],new App\Core\StripeCheckout(static fn()=>['status'=>200,'body'=>json_encode($refundSession)]));
checkInstall($paymentRow($recoveryId)['payment_status']==='review','Consulta detecta reembolso aunque no haya llegado el webhook');
$expiredId=App\Core\MarketplaceReservations::reserve($buyerId,$paymentProduct,1,bin2hex(random_bytes(16)));
try{App\Core\MarketplacePayments::start($expiredId,$buyerId,$lostGateway);}catch(\RuntimeException){}
$db->exec("UPDATE goldensite_marketplace_reservations SET payment_started_at=UTC_TIMESTAMP()-INTERVAL 23 HOUR WHERE id=".$expiredId);
$staleBlocked=false;try{App\Core\MarketplacePayments::start($expiredId,$buyerId,$lostGateway);}catch(\InvalidArgumentException){$staleBlocked=true;}
checkInstall($staleBlocked,'No reutiliza una clave idempotente antigua para crear otro pago');
$expiredSession=array_replace($sessionFor($expiredId,'cs_test_expired12345'),['status'=>'expired','url'=>null]);
App\Core\MarketplacePayments::reconcile($expiredId,$expiredSession['id'],new App\Core\StripeCheckout(static fn()=>['status'=>200,'body'=>json_encode($expiredSession)]));
checkInstall($paymentRow($expiredId)['payment_status']==='unpaid'&&$paymentRow($expiredId)['payment_token']===null,'Solo una sesión vencida verificada libera el intento');
App\Core\MarketplaceReservations::resolve($expiredId,'cancelled',$buyerId);
checkInstall($paymentRow($expiredId)['status']==='cancelled','Permite cancelar tras comprobar vencimiento');
$badIdBlocked=false;try{App\Core\MarketplacePayments::reconcile($recoveryId,'https://127.0.0.1/private',$readGateway);}catch(\InvalidArgumentException){$badIdBlocked=true;}
checkInstall($badIdBlocked&&$readCalls===1,'Identificador estricto impide URLs de consulta arbitrarias');
checkInstall(installRequest('/admin/marketplace',['csrf_token'=>$paymentCsrf,'current_password'=>'wrong','action'=>'reconcile_payment','reservation_id'=>$recoveryId,'stripe_session'=>$openSession['id']])['status']===422,'Conciliación del panel exige contraseña');
