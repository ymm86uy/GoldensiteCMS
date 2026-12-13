<?php
$commercialCsrf = installCsrf(installRequest('/admin/plugins'));
checkInstall(installRequest('/admin/owner')['status']===404 && installRequest('/admin/owner',['csrf_token'=>$commercialCsrf])['status']===404,'La edición comercial expone Owner.');
foreach (['app/Controllers/Admin/OwnerController.php','app/Controllers/Admin/OwnerSecurityController.php','app/Core/OwnerAccess.php','app/Core/OwnerLicenseService.php','app/Core/OwnerCatalog.php','tools/configure-owner.php','tools/build-update.php','tools/sign-update.php','views/admin/owner.php','storage/owner/license-private.pem','tests/owner.php'] as $exclusive) {
    checkInstall(!file_exists($fixture.'/'.$exclusive),'El paquete comercial contiene '.$exclusive);
}
checkInstall(!$db->query("SHOW TABLES LIKE 'goldensite_license_orders'")->fetchColumn(),'El esquema comercial incluye el registro de emisión.');
$db->exec("INSERT INTO settings (setting_key, setting_value) VALUES ('header_scripts', '<script>window.commercialCookieFixture=true</script>') ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)");
try {
    $firstVisit = installRequest('/');
    checkInstall(str_contains($firstVisit['body'], 'id="goldensite-gdpr-banner"')
        && str_contains($firstVisit['body'], 'href="/politica-cookies"')
        && !str_contains($firstVisit['body'], 'commercialCookieFixture'), 'Primera visita comercial sin consentimiento.');
    $policy = installRequest('/politica-cookies');
    checkInstall($policy['status'] === 200 && str_contains($policy['body'], 'Tus preferencias')
        && !str_contains($policy['body'], 'goldensitecms@google.com'), 'Política comercial personalizable.');
    checkInstall(installRequest('/politica-cookies', ['choice'=>'all'])['status'] === 403, 'La elección debe verificar CSRF.');
    $choice = ['csrf_token'=>installCsrf($policy), 'return_to'=>'/'];
    $accepted = installRequest('/politica-cookies', $choice+['choice'=>'all']);
    checkInstall($accepted['status'] === 303 && stripos($accepted['headers'], 'goldensite_gdpr_consent=all') !== false
        && stripos($accepted['headers'], 'HttpOnly') !== false, 'Guardar consentimiento.');
    $withConsent = installRequest('/');
    checkInstall(str_contains($withConsent['body'], 'commercialCookieFixture')
        && !str_contains($withConsent['body'], 'id="goldensite-gdpr-banner"')
        && str_contains($withConsent['body'], 'href="/politica-cookies"'), 'Aplicar consentimiento y conservar acceso a las preferencias.');
    checkInstall(!str_contains(installRequest('/politica-cookies')['body'], 'commercialCookieFixture'), 'La política no carga scripts opcionales.');
    $withdrawn = installRequest('/politica-cookies', ['csrf_token'=>$choice['csrf_token'], 'return_to'=>'//example.test', 'choice'=>'essential']);
    checkInstall($withdrawn['status'] === 303 && str_contains($withdrawn['headers'], 'Location: /politica-cookies'), 'Retirar consentimiento sin redirección externa.');
    checkInstall(!str_contains(installRequest('/')['body'], 'commercialCookieFixture'), 'Se bloquean los scripts después de retirar consentimiento.');
} finally {
    $db->exec("DELETE FROM settings WHERE setting_key='header_scripts'");
}
foreach (App\Core\ModuleCatalog::definitions() as $definition) {
    $path = $definition['url'];
    if (!str_starts_with($path, '/admin/')) continue;
    $moduleResponse = installRequest($path);
    // The community tests leave Forum/Social disabled; Deploy Manager is Owner-only.
    $expectedStatuses=in_array($definition['id'],['forum','social-network','deploy-manager'],true)?[404]:[200,302,403];
    checkInstall(in_array($moduleResponse['status'],$expectedStatuses,true),'Pantalla comercial: '.$path.' HTTP '.$moduleResponse['status']);
}
checkInstall(installRequest('/restore.php')['status']===302 && installRequest('/restore.php',['csrf_token'=>$commercialCsrf])['status']===405,'El restaurador anterior no conduce a la ruta protegida.');
$commercialKeyConfig = $fixture.'/storage/licensing-test.cnf';
file_put_contents($commercialKeyConfig,"[req]\ndistinguished_name=dn\n[dn]\ncommonName=Name\n");
$commercialKey = openssl_pkey_new(['config'=>$commercialKeyConfig,'private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
checkInstall($commercialKey!==false,'No se genera clave efímera para probar licencias comerciales.');
openssl_pkey_export($commercialKey,$commercialPrivate,null,['config'=>$commercialKeyConfig]);
file_put_contents($fixture.'/config/license-public.pem',openssl_pkey_get_details($commercialKey)['key']);
if (isset($packageClaims)) {
    file_put_contents($fixture.'/config/catalog-policy.nfx',App\Core\LicenseCode::sign($packageClaims,$commercialPrivate,'NFXC1'));
}
$commercialLicense = App\Core\LicenseCode::sign(['v'=>1,'id'=>bin2hex(random_bytes(16)),'m'=>'sso','d'=>'127.0.0.1','iat'=>time(),'exp'=>time()+86400],$commercialPrivate);
checkInstall(installRequest('/admin/plugins',['csrf_token'=>$commercialCsrf,'action_save_license'=>1,'module_id'=>'sso','license_key'=>$commercialLicense])['status']===200 && installRequest('/admin/sso')['status']===200,'El cliente no puede activar un módulo con firma oficial.');
