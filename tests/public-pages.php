<?php
// Only the isolated installer harness includes this file. No production requests.
$owner=trim(file_get_contents($fixture.'/release-edition.txt'))==='owner';
if ($owner) throw new RuntimeException('Esta suite pertenece a Comercial.');
require __DIR__.'/studio-guided.php';
$csrf=installCsrf(installRequest('/admin/pages'));
$db->exec("INSERT INTO goldensite_active_modules(module_id,is_active) VALUES ('blog',1) ON DUPLICATE KEY UPDATE is_active=1");
checkInstall(installRequest('/admin/pages',['csrf_token'=>$csrf,'action'=>'create','title'=>'Audit public page','slug'=>'audit-public-page','content'=>'<p>Published audit page content</p>','status'=>'published'])['status']===302,'No se guarda la página de prueba.');
checkInstall(installRequest('/admin/posts',['csrf_token'=>$csrf,'action'=>'create','title'=>'Audit public article','slug'=>'audit-public-article','content'=>'<p>Published audit article content</p>','status'=>'published'])['status']===302,'No se guarda el artículo de prueba.');
foreach(['booking','academy','events'] as $moduleId)checkInstall(installRequest('/admin/plugins',['csrf_token'=>$csrf,'action_toggle_module'=>1,'module_id'=>$moduleId,'toggle_state'=>1])['status']===200,'No se activa el módulo público '.$moduleId);
$paths=['/contacto','/faq','/blog','/blog/audit-public-article','/page/audit-public-page','/forms/studio-contact','/reservas','/academia','/eventos'];
if ($owner) $paths=array_merge($paths,['/modulos','/extension-catalog/']);
// Every shipped traditional palette renders the real public routes, not just its preview.
foreach(App\Core\ThemeCatalog::all() as $theme) {
    $screen=installRequest('/admin/themes');
    checkInstall(installRequest('/admin/themes',['csrf_token'=>installCsrf($screen),'theme_folder'=>$theme['folder'],'layout_mode'=>'theme'])['status']===302,'No se activa el tema '.$theme['folder']);
    foreach($paths as $path) {
        $r=installRequest($path);
        checkInstall($r['status']===200&&str_contains($r['body'],'data-theme="'.$theme['folder'].'"')&&!preg_match('/Fatal error|SQLSTATE|Warning:/',$r['body']),'Falla '.$path.' con '.$theme['folder']);
    }
}
if ($owner) {
    $form=ownerDesignForm(['action'=>'publish_guided','palette'=>'orbita','colors'=>array_intersect_key(App\Core\OwnerFrontpage::PALETTES['orbita'],App\Core\OwnerFrontpage::COLORS),'fields'=>['f168'=>'Published FAQ audit question','f169'=>'Published FAQ audit answer'],'current_password'=>$password]);
    checkInstall(installRequest('/admin/ai-builder?mode=owner',$form)['status']===302,'No se publica el marco Owner.');
    $marker='data-owner-palette="orbita"';
    checkInstall(str_contains(installRequest('/faq')['body'],'Published FAQ audit answer'),'FAQ no reutiliza su contenido editable publicado.');
    checkInstall(installRequest('/admin/ai-builder?mode=owner',ownerDesignForm(['action'=>'save_guided','fields'=>['f169'=>'PRIVATE_DRAFT_FAQ_NOT_PUBLIC']]))['status']===302,'No se guarda el borrador de FAQ.');
    checkInstall(!str_contains(installRequest('/faq')['body'],'PRIVATE_DRAFT_FAQ_NOT_PUBLIC'),'FAQ expone un borrador.');
    $catalog=installRequest('/modulos');
    $moduleCount=count(App\Core\ModuleCatalog::all());
    checkInstall(substr_count($catalog['body'],'data-module-card ')===$moduleCount,'El catálogo público omite o duplica módulos.');
    checkInstall(str_contains($catalog['body'],'href="/extension-catalog/"')&&str_contains(installRequest('/')['body'],'href="/modulos"'),'Falta la navegación entre portada, módulos y descargas.');
    checkInstall(!str_contains($catalog['body'],'action_toggle_module')&&!str_contains($catalog['body'],'current_password')&&!str_contains($catalog['body'],'/admin/plugins'),'El catálogo expone controles administrativos.');
    $db->exec("INSERT INTO goldensite_module_prices(module_id,price_text) VALUES('security-audit','AuditPrice43.21') ON DUPLICATE KEY UPDATE price_text=VALUES(price_text)");
    checkInstall(str_contains(installRequest('/modulos')['body'],'AuditPrice43.21'),'El catálogo no refleja el precio central vigente.');
    $db->exec("UPDATE goldensite_module_prices SET price_text='<script>untrustedPrice()</script>' WHERE module_id='security-audit'");
    $escaped=installRequest('/modulos')['body'];
    checkInstall(!str_contains($escaped,'<script>untrustedPrice()')&&str_contains($escaped,'&lt;script&gt;untrustedPrice()'),'Un precio del catálogo permite HTML ejecutable.');
    $db->exec("DELETE FROM goldensite_module_prices WHERE module_id='security-audit'");
    $hidden=ownerDesignForm(['action'=>'publish_guided','palette'=>'orbita','colors'=>array_intersect_key(App\Core\OwnerFrontpage::PALETTES['orbita'],App\Core\OwnerFrontpage::COLORS),'current_password'=>$password]);$hidden['blocks']=['hero'];
    checkInstall(installRequest('/admin/ai-builder?mode=owner',$hidden)['status']===302&&!str_contains(installRequest('/faq')['body'],'Published FAQ audit answer'),'FAQ publica un bloque desactivado.');
} else {
    checkInstall(installRequest('/modulos')['status']===404,'Comercial expone el catálogo comercial de Owner.');
    checkInstall(installRequest('/extension-catalog/')['status']===404,'Comercial publica paquetes de Owner.');
    checkInstall(installRequest('/admin/ai-builder',studioForm(['action'=>'publish_guided','current_password'=>$password,'replace_draft'=>'1']))['status']===302,'No se publica el marco Comercial.');
    $marker='gs-site';
}
foreach($paths as $path) {
    $r=installRequest($path);
    checkInstall($r['status']===200&&str_contains($r['body'],$marker)&&!str_contains($r['body'],'class="navbar"'),'El marco publicado no se hereda en '.$path);
    checkInstall(substr_count(strtolower($r['body']),'<html ')===1,'Se anidan documentos en '.$path);
    checkInstall(preg_match('~href="#([^"]+)" class="nx-skip-link"~',$r['body'],$skip)===1&&str_contains($r['body'],'id="'.rawurldecode($skip[1]).'"'),'El enlace de accesibilidad no tiene destino en '.$path);
}
checkInstall(str_contains(installRequest('/page/audit-public-page')['body'],'Published audit page content')&&str_contains(installRequest('/blog/audit-public-article')['body'],'Published audit article content'),'La herencia pierde contenido editorial.');
$missing=installRequest('/audit-missing-page');checkInstall($missing['status']===404&&str_contains($missing['body'],$marker),'El 404 pierde el marco publicado.');
checkInstall(!preg_match('/PHP (?:Warning|Fatal error)|PDOException|Deprecated:/',file_get_contents($log)),'Hay avisos PHP durante la revisión pública: '.$log);
echo "OK: $checks comprobaciones acumuladas de temas, páginas públicas y catálogo.\n";
