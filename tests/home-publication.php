<?php
$initialChecks=$checks;
$login=installRequest('/login');
checkInstall(installRequest('/login',['csrf_token'=>installCsrf($login),'email'=>'owner@example.test','password'=>$password])['status']===302,'Falló el acceso administrativo de prueba.');
$settings=installRequest('/admin/settings');
$token=installCsrf($settings);
checkInstall(installRequest('/admin/settings',['csrf_token'=>$token,'admin_custom_slug'=>'oficina_central'])['status']===302,'No se pudo configurar el alias.');
$settings=installRequest('/oficina_central/settings');
checkInstall(str_contains($settings['body'],'action="/oficina_central/settings"')
    && substr_count($settings['body'],'name="maintenance_mode"')===1
    && substr_count($settings['body'],'name="enable_security_headers"')===1,'El formulario muestra controles duplicados o envía al destino incorrecto.');
$token=installCsrf($settings);
$publication=['action'=>'save_publication','csrf_token'=>$token];
$on=installRequest('/oficina_central/settings',$publication+[
    'maintenance_mode'=>'1','enable_security_headers'=>'0','maintenance_message'=>'Mantenimiento público de prueba.',
]);
checkInstall($on['status']===303 && str_contains($on['headers'],'/oficina_central/settings#seguridad'),'No se guardó publicación por el alias.');
$settings=installRequest('/oficina_central/settings');
checkInstall(str_contains(html_entity_decode($settings['body'],ENT_QUOTES|ENT_HTML5,'UTF-8'),'Mantenimiento público activado')
    && str_contains($settings['body'],'name="maintenance_mode" value="1" checked')
    && str_contains($settings['body'],'name="enable_security_headers" value="1" checked'),'No se conservaron ambas casillas.');
checkInstall(installRequest('/')['status']===200,'Se bloqueó la vista del administrador durante mantenimiento.');
$adminCookie=$cookie;
$cookie=$fixture.'/storage/home-guest.cookie';
$guestHome=installRequest('/');
checkInstall($guestHome['status']===503 && str_contains($guestHome['body'],'Mantenimiento público de prueba.')
    && stripos($guestHome['headers'],'Retry-After:')!==false
    && stripos($guestHome['headers'],'Cross-Origin-Opener-Policy: same-origin')!==false,'El visitante no recibe el aviso 503 protegido.');
checkInstall(installRequest('/login')['status']===200,'El mantenimiento impide iniciar sesión.');
$cookie=$adminCookie;
checkInstall(installRequest('/oficina_central/settings',$publication)['status']===303,'No se desactivaron las casillas al desmarcarlas.');
$pages=installRequest('/oficina_central/pages');
checkInstall(str_contains($pages['body'],'Editar portada') && str_contains($pages['body'],'/oficina_central/pages/home'),'La portada no aparece en Páginas.');
$editor=installRequest('/oficina_central/pages/home');
checkInstall(str_contains($editor['body'],'Construye Experiencias Digitales'),'No se cargó el texto actual de la portada en el editor.');
$home=['csrf_token'=>installCsrf($editor),'headline'=>'Portada personalizada de prueba','highlight'=>'Sitio editorial',
    'primary_label'=>'Contacto','primary_link'=>'/contacto','layout'=>'split','image_alt'=>'Paisaje de portada'];
checkInstall(installRequest('/oficina_central/pages/home',array_replace($home,['primary_link'=>'//external.example.test']))['status']===422,'Se guardó una ruta externa.');
$png=$fixture.'/storage/home-cover-fixture.png';
imagepng(imagecreatetruecolor(24,24),$png);
$save=installRequest('/oficina_central/pages/home',$home+['home_image'=>new CURLFile($png,'image/png','cover.png')],[],true);
checkInstall($save['status']===303 && str_contains($save['headers'],'/oficina_central/pages/home'),'No se guardó la portada con su imagen.');
$cookie=$fixture.'/storage/home-guest.cookie';
$public=installRequest('/');
checkInstall($public['status']===200 && stripos($public['headers'],'Cross-Origin-Opener-Policy:')===false
    && str_contains($public['body'],'Portada personalizada de prueba') && str_contains($public['body'],'hero-container hero-split')
    && str_contains($public['body'],'alt="Paisaje de portada"'),'La portada personalizada o las cabeceras son incorrectas.');
checkInstall(preg_match('~src="(/uploads/home/[a-f0-9]{32}\.jpg)"~',$public['body'],$imagePath)===1
    && installRequest($imagePath[1])['status']===200,'La imagen optimizada no está disponible.');
$cookie=$adminCookie;
checkInstall(installRequest('/oficina_central/pages/home',$home+['remove_image'=>'1'])['status']===303
    && !str_contains(installRequest('/')['body'],$imagePath[1]),'No se pudo retirar la imagen.');
$maintenance=installRequest('/oficina_central/maintenance');
$maintenanceData=['csrf_token'=>installCsrf($maintenance),'maintenance_message'=>"Mantenimiento de prueba.\nVolvemos pronto.",'retry_after'=>'120'];
checkInstall(installRequest('/oficina_central/maintenance',$maintenanceData+['maintenance_enabled'=>'1'])['status']===302,'El módulo no guarda un mensaje de varias líneas.');
$cookie=$fixture.'/storage/maintenance-guest.cookie';
$paused=installRequest('/');
checkInstall($paused['status']===503 && str_contains($paused['body'],'Volvemos pronto.')
    && stripos($paused['headers'],'Retry-After: 120')!==false
    && stripos($paused['headers'],'Cross-Origin-Opener-Policy: same-origin')!==false,'El módulo no aplica el aviso y las cabeceras al visitante.');
$cookie=$adminCookie;
checkInstall(installRequest('/oficina_central/maintenance')['status']===200,'El módulo bloquea al administrador.');
checkInstall(installRequest('/oficina_central/maintenance',$maintenanceData)['status']===302,'No se desactiva el mantenimiento desde el módulo.');
$cookie=$fixture.'/storage/maintenance-guest.cookie';
checkInstall(installRequest('/')['status']===200,'El sitio no vuelve a estar disponible.');
$cookie=$adminCookie;
$db->exec("DELETE FROM settings WHERE setting_key IN ('theme_homepage','admin_custom_slug','enable_security_headers','maintenance_enabled','maintenance_mode','maintenance_retry_after','maintenance_message')");
installRequest('/logout',['csrf_token'=>$token]);
echo 'Portada, mantenimiento y cabeceras: '.($checks-$initialChecks)." comprobaciones.\n";
