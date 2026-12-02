<?php
require __DIR__.'/studio-guided.php';
$contact=installRequest('/contacto');
checkInstall($contact['status']===200&&str_contains($contact['body'],'gs-site'),'Contacto no hereda el diseño guiado publicado.');
checkInstall(str_contains($contact['body'],'name="contact_nonce"')&&str_contains($contact['body'],'name="csrf_token"'),'Contacto pierde sus controles de seguridad.');
checkInstall(!str_contains($contact['body'],'data-owner-palette='),'Comercial recibe la plantilla exclusiva Owner.');
$themes=installRequest('/admin/themes');$keep=installRequest('/admin/themes',['csrf_token'=>installCsrf($themes),'theme_folder'=>'cyberpunk-cyan','layout_mode'=>'composition']);
checkInstall($keep['status']===422,'Comercial permite solicitar la composición exclusiva Owner.');
checkInstall(str_contains(installRequest('/contacto')['body'],'gs-site'),'El intento rechazado cambia el tema de Contacto.');
$themes=installRequest('/admin/themes');
checkInstall(installRequest('/admin/themes',['csrf_token'=>installCsrf($themes),'theme_folder'=>'goldensite-orbita','layout_mode'=>'theme'])['status']===302,'No se activa el tema tradicional en Comercial.');
$contact=installRequest('/contacto');checkInstall(str_contains($contact['body'],'data-theme="goldensite-orbita"')&&!str_contains($contact['body'],'gs-site'),'Contacto no vuelve al tema tradicional activo.');
echo "OK: $checks comprobaciones acumuladas de Estudio y herencia de Contacto Comercial.\n";
