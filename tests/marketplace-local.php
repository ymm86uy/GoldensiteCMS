<?php
// Reuses tests/marketplace.php against an isolated native Commercial installation.
$dependenciesCurrent=is_file($fixture.'/composer.lock')&&hash_file('sha256',$fixture.'/composer.lock')===hash_file('sha256',$root.'/composer.lock')&&is_file($fixture.'/vendor/dompdf/dompdf/src/Dompdf.php');
foreach(['composer.json','composer.lock','app/Core/MarketplaceInvoices.php','app/Core/MailTransport.php','views/marketplace/invoice.php','app/Core/MarketplaceCommission.php','app/Core/MarketplacePayments.php','app/Core/MarketplaceSettlements.php','app/Core/ModuleJobs.php','app/Core/StripeCheckout.php','app/Core/MarketplaceReservations.php','app/Core/SafeHttp.php','app/Core/Router.php','app/Middleware/MaintenanceMiddleware.php','routes/modules.php','modules/GoldensiteMarketplace/Controllers/MarketplaceController.php','public/assets/marketplace.css','views/marketplace/store.php','views/admin/marketplace.php'] as $path)checkInstall(copy($root.'/'.$path,$fixture.'/'.$path),'Marketplace existente: '.$path);
if (!$dependenciesCurrent) {
    $composer=getenv('GOLDENSITE_TEST_COMPOSER');if (!is_string($composer)||!is_file($composer)) throw new RuntimeException('El paquete de ensayo tiene dependencias antiguas: indica GOLDENSITE_TEST_COMPOSER o usa una copia de pruebas actual.');
    $dependencyProcess=proc_open([PHP_BINARY,$composer,'install','--no-dev','--no-interaction','--no-progress','--no-scripts'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$dependencyPipes,$fixture);if(!is_resource($dependencyProcess))throw new RuntimeException('Composer no disponible');fclose($dependencyPipes[0]);$dependencyOut=stream_get_contents($dependencyPipes[1]);$dependencyErr=stream_get_contents($dependencyPipes[2]);fclose($dependencyPipes[1]);fclose($dependencyPipes[2]);checkInstall(proc_close($dependencyProcess)===0,'Dependencias PDF verificadas: '.$dependencyErr);
} else checkInstall(true,'Se reutilizan las dependencias verificadas del paquete actual');
$marketTables=['goldensite_marketplace_products','goldensite_marketplace_reservations','goldensite_marketplace_payment_checks','goldensite_marketplace_reversals','goldensite_marketplace_invoices'];
App\Core\SchemaMigrator::migrate($db,file_get_contents($root.'/database/schema.sql'),$marketTables);
checkInstall(App\Core\SchemaMigrator::migrate($db,file_get_contents($root.'/database/schema.sql'),$marketTables)===[],'Migración de pagos repetible sin duplicar columnas');
installRequest('/login',['csrf_token'=>installCsrf(installRequest('/login')),'email'=>'owner@example.test','password'=>$password]);
checkInstall(installRequest('/admin/marketplace')['status']===403,'Marketplace exige su licencia');
$opts=['private_key_type'=>OPENSSL_KEYTYPE_EC,'curve_name'=>'prime256v1'];if(is_file($ssl=dirname(PHP_BINARY).'/extras/ssl/openssl.cnf'))$opts['config']=$ssl;$key=openssl_pkey_new($opts);if(!$key||!openssl_pkey_export($key,$private,null,$opts))throw new RuntimeException('No se pudo preparar la identidad temporal');file_put_contents($fixture.'/config/license-public.pem',openssl_pkey_get_details($key)['key']);if(is_file($fixture.'/config/catalog-policy.nfx'))unlink($fixture.'/config/catalog-policy.nfx');
$license=App\Core\LicenseCode::sign(['v'=>1,'id'=>bin2hex(random_bytes(16)),'m'=>'marketplace','d'=>'127.0.0.1','iat'=>time(),'exp'=>time()+3600],$private);$csrf=installCsrf(installRequest('/admin/plugins'));checkInstall(installRequest('/admin/plugins',['csrf_token'=>$csrf,'action_save_license'=>1,'module_id'=>'marketplace','license_key'=>$license])['status']===200,'Activación nativa con firma temporal válida');
$adminCookie=$cookie;$cookie=$fixture.'/storage/marketplace-other.cookie';$memberPassword='Fixture_'.bin2hex(random_bytes(12));$db->prepare("INSERT INTO users (username,email,password,role,role_id,status) VALUES ('marketplace_other','other@marketplace.example.test',?,'user',2,'active')")->execute([password_hash($memberPassword,PASSWORD_BCRYPT)]);$members=['bob'=>['user'=>(int)$db->lastInsertId(),'cookie'=>$cookie]];checkInstall(installRequest('/login',['csrf_token'=>installCsrf(installRequest('/login')),'email'=>'other@marketplace.example.test','password'=>$memberPassword])['status']===302,'Segunda cuenta separada');$cookie=$adminCookie;
$commerceBefore=$db->query('SELECT * FROM goldensite_products')->fetchAll();
require __DIR__.'/marketplace.php';
$beforeCommission=$db->query('SELECT * FROM goldensite_marketplace_reservations ORDER BY id')->fetchAll();
$cookie=$adminCookie;
$commissionScreen=installRequest('/admin/marketplace');$commissionCsrf=installCsrf($commissionScreen);
checkInstall(installRequest('/admin/marketplace',['csrf_token'=>$commissionCsrf,'action'=>'save_commission_policy','commission_percent'=>'12.50'])['status']===303,'Guarda comisión con autorización y CSRF');
$commissionScreen=installRequest('/admin/marketplace');
checkInstall(str_contains($commissionScreen['body'],'USD 12.50')&&str_contains($commissionScreen['body'],'USD 87.50'),'Desglose de comisión y vendedor');
foreach(['100.01','-1','1e2','12.345'] as $bad){
 $invalid=installRequest('/admin/marketplace',['csrf_token'=>$commissionCsrf,'action'=>'save_commission_policy','commission_percent'=>$bad]);
 checkInstall($invalid['status']===422,'Rechaza comisión inválida '.$bad.' HTTP '.$invalid['status']);
}
foreach(['<script>',[],null] as $bad){
 $rejected=false;try{App\Core\MarketplaceCommission::rate($bad);}catch(\InvalidArgumentException){$rejected=true;}
 checkInstall($rejected,'El cálculo rechaza valores no numéricos');
}
checkInstall($db->query("SELECT setting_value FROM settings WHERE setting_key='marketplace_commission_percent'")->fetchColumn()==='12.50','Los rechazos conservan la comisión válida');
checkInstall(installRequest('/admin/marketplace',['csrf_token'=>'invalid','action'=>'save_commission_policy','commission_percent'=>'5'])['status']!==303,'CSRF inválido no guarda comisión');
checkInstall($beforeCommission===$db->query('SELECT * FROM goldensite_marketplace_reservations ORDER BY id')->fetchAll(),'Configurar comisión conserva reservas históricas');
foreach([[1,5000,1],[10000,1250,1250],[1999999980,10000,1999999980],[12345,0,0]] as [$amount,$rate,$expected]){
 $quote=App\Core\MarketplaceCommission::quote($amount,$rate);
 checkInstall($quote['platform_commission_cents']===$expected&&$quote['vendor_earnings_cents']+$expected===$amount,'Redondeo y conservación exacta de importes');
}
$design=App\Core\CompositionStudio::defaults();$design['name']='Marca Marketplace de prueba';$design['follow_theme']='1';$design['html_sha256']=hash('sha256','');
$set=$db->prepare('INSERT INTO settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');foreach(['builder_published_spec'=>json_encode($design),'use_ai_frontend'=>'1'] as $key=>$value)$set->execute([$key,$value]);
$composed=installRequest('/marketplace');checkInstall($composed['status']===200&&str_contains($composed['body'],'gs-site')&&str_contains($composed['body'],'Marca Marketplace de prueba'),'Marketplace reutiliza la composición y marca publicadas');
checkInstall(preg_match_all('~<header\b[^>]*class="[^"]*\bgs-header\b~',$composed['body'])===1&&substr_count($composed['body'],'/assets/marketplace.css')===1,'Encabezado y recursos sin duplicación');
require __DIR__.'/marketplace-payments.php';
$payoutProcess=proc_open([PHP_BINARY,__DIR__.'/marketplace-settlements.php',$fixture],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$payoutPipes,$fixture);
if(!is_resource($payoutProcess))throw new RuntimeException('No se pudo iniciar la prueba aislada de liquidaciones');
fclose($payoutPipes[0]);$payoutResult=stream_get_contents($payoutPipes[1]);$payoutErrors=stream_get_contents($payoutPipes[2]);fclose($payoutPipes[1]);fclose($payoutPipes[2]);$payoutExit=proc_close($payoutProcess);
checkInstall($payoutExit===0&&preg_match('/SETTLEMENT_CHECKS=([0-9]+)/',$payoutResult,$payoutMatch)===1,'Liquidaciones aisladas: '.$payoutErrors);
$checks+=(int)$payoutMatch[1];
$invoiceId=(int)$db->query('SELECT reservation_id FROM goldensite_marketplace_invoices ORDER BY reservation_id DESC LIMIT 1')->fetchColumn();
$cookie=$adminCookie;$pdfResponse=installRequest('/marketplace?invoice='.$invoiceId);
checkInstall($pdfResponse['status']===200&&str_starts_with($pdfResponse['body'],'%PDF-')&&stripos($pdfResponse['headers'],'application/pdf')!==false,'Factura PDF disponible para su comprador');
checkInstall(str_contains(installRequest('/marketplace?tab=orders')['body'],'Descargar factura PDF'),'Historial de compras enlaza el PDF');
$invoiceSettings=['action'=>'save_invoice_policy','invoice_enabled'=>'1','tax_country'=>'UY','tax_mode'=>'added','tax_rate'=>'22.00','invoice_issuer'=>'Emisor de prueba','invoice_document'=>'DEMO','invoice_address'=>'Prueba','current_password'=>$password];
checkInstall(installRequest('/admin/marketplace',['csrf_token'=>'invalid']+$invoiceSettings)['status']===403,'Facturación requiere CSRF');
$cookie=$members['bob']['cookie'];checkInstall(installRequest('/marketplace?invoice='.$invoiceId)['status']===404,'Otra cuenta no puede descargar documento ajeno');
$deniedInvoice=installRequest('/admin/marketplace',['csrf_token'=>installCsrf(installRequest('/marketplace'))]+$invoiceSettings);
checkInstall(in_array($deniedInvoice['status'],[302,403],true),'Cliente no configura facturación HTTP '.$deniedInvoice['status']);
checkInstall($db->query("SELECT setting_value FROM settings WHERE setting_key='marketplace_tax_rate'")->fetchColumn()==='5.00','Acceso denegado conserva configuración de IVA');
$cookie=$fixture.'/storage/invoice-guest.cookie';checkInstall(installRequest('/marketplace?invoice='.$invoiceId)['status']===302,'Visitante sin sesión no accede a factura');$cookie=$adminCookie;
checkInstall($commerceBefore===$db->query('SELECT * FROM goldensite_products')->fetchAll(),'Marketplace no modifica el catálogo de Commerce');
checkInstall(!preg_match('/PHP (?:Warning|Fatal error)|PDOException|Deprecated:/',file_get_contents($log)),'Registro de Marketplace sin errores');
