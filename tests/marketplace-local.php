<?php
// Reuses tests/marketplace.php against an isolated native Commercial installation.
foreach(['app/Core/MarketplaceCommission.php','app/Core/MarketplacePayments.php','app/Core/MarketplaceSettlements.php','app/Core/ModuleJobs.php','app/Core/StripeCheckout.php','app/Core/MarketplaceReservations.php','app/Core/SafeHttp.php','app/Core/Router.php','app/Middleware/MaintenanceMiddleware.php','routes/modules.php','modules/GoldensiteMarketplace/Controllers/MarketplaceController.php','public/assets/marketplace.css','views/marketplace/store.php','views/admin/marketplace.php'] as $path)checkInstall(copy($root.'/'.$path,$fixture.'/'.$path),'Marketplace existente: '.$path);
App\Core\SchemaMigrator::migrate($db,file_get_contents($root.'/database/schema.sql'),['goldensite_marketplace_reservations','goldensite_marketplace_payment_checks']);
checkInstall(App\Core\SchemaMigrator::migrate($db,file_get_contents($root.'/database/schema.sql'),['goldensite_marketplace_reservations','goldensite_marketplace_payment_checks'])===[],'Migración de pagos repetible sin duplicar columnas');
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
checkInstall($commerceBefore===$db->query('SELECT * FROM goldensite_products')->fetchAll(),'Marketplace no modifica el catálogo de Commerce');
checkInstall(!preg_match('/PHP (?:Warning|Fatal error)|PDOException|Deprecated:/',file_get_contents($log)),'Registro de Marketplace sin errores');
