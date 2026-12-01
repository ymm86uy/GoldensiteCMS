<?php
// Runs exclusively in the disposable installation managed by tests/install.php.
$db->exec("DELETE FROM settings WHERE setting_key IN ('custom_ai_frontend','builder_draft_html','builder_draft_spec','builder_published_spec')");
$db->exec("UPDATE settings SET setting_value='0' WHERE setting_key='use_ai_frontend'");
checkInstall(installRequest('/admin/ai-builder',studioForm(['action'=>'save_guided','projects'=>'invalid']))['status']===422,'Un bloque malformado sin borrador provoca un error interno.');
$blocks=['sections'=>['projects','team','testimonials','faq'],'projects'=>[['title'=>'Proyecto editorial','text'=>'Un caso de prueba real del editor.','image'=>$uploaded,'image_alt'=>'Imagen de prueba del proyecto','url'=>'/contacto']],
 'team'=>[['name'=>'Persona de prueba','role'=>'Diseño','text'=>'Presentación del equipo de prueba.','image'=>'','image_alt'=>'']],
 'testimonials'=>[['quote'=>'Una opinión de prueba autorizada.','name'=>'Cliente de prueba','role'=>'Equipo de revisión']],
 'faq'=>[['question'=>'¿Cómo empezamos?','answer'=>"Primero conversamos.\nDespués preparamos una propuesta."]]];
$partial=$blocks;$partial['testimonials']=[['quote'=>'Opinión en borrador','name'=>'','role'=>'']];
checkInstall(installRequest('/admin/ai-builder',studioForm($partial+['action'=>'save_guided']))['status']===302,'No se permite guardar un bloque incompleto como borrador.');
checkInstall(installRequest('/admin/ai-builder',studioForm($partial+['action'=>'publish_guided','current_password'=>$password]))['status']===422,'Se publica un testimonio sin autor.');
checkInstall($db->query("SELECT setting_value FROM settings WHERE setting_key='use_ai_frontend'")->fetchColumn()==='0','Un bloque incompleto cambia el sitio público.');
$cases=[['projects'=>array_fill(0,4,['title'=>'Demasiados'])],['faq'=>array_fill(0,7,['question'=>'Q','answer'=>'A'])],['projects'=>['invalid'=>['title'=>'A']]],['team'=>[['name'=>['bad']]]],['projects'=>[['title'=>'<script>alert(1)</script>']]],['projects'=>[['title'=>'P','url'=>'javascript:alert(1)']]],['projects'=>[['title'=>'P','image'=>'https://external.example/image.png','image_alt'=>'Externa']]],['projects'=>[['title'=>'P','image'=>'/uploads/../../private.png','image_alt'=>'Privada']]],['projects'=>[['title'=>'P','image'=>$uploaded,'image_alt'=>'']]]];
foreach ($cases as $bad) checkInstall(in_array(installRequest('/admin/ai-builder',studioForm(array_merge($blocks,['action'=>'save_guided'],$bad)))['status'],[403,422],true),'Se admite un bloque, imagen o enlace inválido.');
$large=App\Core\CompositionStudio::defaults();$large['sections']=['faq'];$large['projects_text']=str_repeat('界',1200);$large['about_text']=str_repeat('界',1800);$large['faq']=array_fill(0,6,['question'=>str_repeat('界',200),'answer'=>str_repeat('界',1200)]);$sizeRejected=false;
try { App\Core\CompositionStudio::guided($large); } catch (InvalidArgumentException $error) { $sizeRejected=str_contains($error->getMessage(),'demasiado extensa'); }
checkInstall($sizeRejected,'La composición supera el tamaño recuperable por el historial.');
$preview=installRequest('/admin/ai-builder',studioForm($blocks+['action'=>'preview_guided']));$previewHtml=json_decode($preview['body'],true)['html']??'';
checkInstall($preview['status']===200&&str_contains($previewHtml,'gs-library-projects')&&str_contains($previewHtml,'gs-library-team')&&str_contains($previewHtml,'gs-quote')&&str_contains($previewHtml,'gs-faq'),'La vista previa no compone los nuevos bloques.');
checkInstall(str_contains($previewHtml,'loading="lazy"')&&str_contains($previewHtml,'<summary>¿Cómo empezamos?</summary>'),'Faltan imágenes diferidas o preguntas accesibles.');
checkInstall(installRequest('/admin/ai-builder',studioForm($blocks+['action'=>'publish_guided','current_password'=>$password]))['status']===302,'No se publican los bloques completos.');
$page=installRequest('/');$text=html_entity_decode($page['body'],ENT_QUOTES|ENT_HTML5,'UTF-8');
foreach (['Proyecto editorial','Persona de prueba','Cliente de prueba','¿Cómo empezamos?'] as $value) checkInstall(str_contains($text,$value),'La publicación pierde contenido del bloque: '.$value);
checkInstall(str_contains($page['headers'],"script-src 'self';"),'Los nuevos bloques debilitan la política de scripts.');
$before=(int)$db->query('SELECT COUNT(*) FROM goldensite_pages')->fetchColumn();
checkInstall(installRequest('/admin/ai-builder',studioForm($blocks+['action'=>'publish_guided','site_mode'=>'multipage','current_password'=>$password]))['status']===302,'No se crean páginas de los nuevos bloques.');
$map=json_decode($db->query("SELECT setting_value FROM settings WHERE setting_key='builder_site_pages'")->fetchColumn(),true);
checkInstall(count(array_intersect_key($map,array_flip($blocks['sections'])))===4&&(int)$db->query('SELECT COUNT(*) FROM goldensite_pages')->fetchColumn()===$before+4,'No se reutilizan las páginas editoriales para los bloques.');
foreach ($blocks['sections'] as $section) checkInstall(installRequest('/page/'.App\Core\CompositionStudio::SECTIONS[$section]['slug'])['status']===200,'No abre la página del bloque '.$section);
checkInstall(installRequest('/admin/ai-builder',studioForm($blocks+['action'=>'publish_guided','site_mode'=>'multipage','current_password'=>$password]))['status']===302&&(int)$db->query('SELECT COUNT(*) FROM goldensite_pages')->fetchColumn()===$before+4,'Republicar duplica páginas de biblioteca.');
checkInstall(installRequest('/admin/ai-builder',studioForm(['action'=>'publish_guided','sections'=>['gallery'],'gallery_id'=>'99999','current_password'=>$password]))['status']===422,'La galería omite su activación o licencia.');
checkInstall(installRequest('/admin/ai-builder',studioForm(['action'=>'publish_guided','sections'=>['booking'],'current_password'=>$password]))['status']===422,'Se publica Booking sin activar el módulo.');
// A free policy in this isolated fixture lets us exercise the canonical paid renderer.
$previousGalleryTier=$db->query("SELECT tier FROM goldensite_module_offers WHERE module_id='gallery'")->fetchColumn();
$db->exec("INSERT INTO goldensite_module_offers (module_id,tier,amount_cents,currency,period) VALUES ('gallery','free',0,'USD','once') ON DUPLICATE KEY UPDATE tier='free'");
try {
    $token=installCsrf(installRequest('/admin/plugins'));
    checkInstall(installRequest('/admin/plugins',['csrf_token'=>$token,'action_toggle_module'=>'1','module_id'=>'gallery','toggle_state'=>'1'])['status']===200,'No se habilita la galería de prueba.');
    checkInstall(installRequest('/admin/gallery')['status']===200,'No abre el módulo nativo de galería.');
    checkInstall(installRequest('/admin/gallery/save',['csrf_token'=>$token,'title'=>'Carrusel del Estudio','layout_type'=>'carousel','animation_fx'=>'zoom-fade','images'=>[$uploaded.'|Tarjeta de prueba|/contacto']])['status']===302,'No se crea el carrusel mediante Gallery.');
    $galleryId=(string)$db->query("SELECT id FROM goldensite_galleries WHERE title='Carrusel del Estudio' ORDER BY id DESC LIMIT 1")->fetchColumn();
    checkInstall(installRequest('/admin/ai-builder',studioForm(['action'=>'publish_guided','sections'=>['gallery'],'gallery_id'=>$galleryId,'current_password'=>$password]))['status']===302,'No se conecta la galería existente con el Estudio.');
    $galleryPage=installRequest('/');
    checkInstall(str_contains($galleryPage['body'],'class="gs-carousel"')&&str_contains($galleryPage['body'],'/assets/goldensite-carousel.js'),'No se reutiliza el motor y los controles del carrusel.');
    checkInstall(str_contains($galleryPage['body'],$uploaded)&&!str_contains($galleryPage['body'],'[goldensite_gallery'),'La galería no resuelve su código corto.');
    checkInstall(installRequest('/admin/ai-builder',studioForm(['action'=>'publish_guided','sections'=>['gallery'],'gallery_id'=>$galleryId,'site_mode'=>'multipage','current_password'=>$password]))['status']===302,'No se publica la galería como página independiente.');
    $galleryDocument=installRequest('/page/galeria');
    checkInstall($galleryDocument['status']===200&&str_contains($galleryDocument['body'],'class="gs-carousel"')&&str_contains($galleryDocument['headers'],"script-src 'self';"),'El carrusel no conserva sus controles y CSP en una página independiente.');
    installRequest('/admin/gallery/save',['csrf_token'=>$token,'title'=>'Galería clásica','layout_type'=>'grid','animation_fx'=>'zoom-fade','images'=>[$uploaded]]);
    $classicId=(string)$db->query("SELECT id FROM goldensite_galleries WHERE title='Galería clásica' ORDER BY id DESC LIMIT 1")->fetchColumn();
    checkInstall(installRequest('/admin/ai-builder',studioForm(['action'=>'publish_guided','sections'=>['gallery'],'gallery_id'=>$classicId,'current_password'=>$password]))['status']===422,'El Estudio permite un diseño de galería que requiere scripts inline.');
} finally {
    if ($previousGalleryTier===false) $db->exec("DELETE FROM goldensite_module_offers WHERE module_id='gallery'");else $db->prepare("UPDATE goldensite_module_offers SET tier=? WHERE module_id='gallery'")->execute([$previousGalleryTier]);
}
checkInstall(!str_contains(installRequest('/')['body'],'class="gs-carousel"'),'La publicación ignora la licencia de Gallery.');
checkInstall(!str_contains(installRequest('/page/galeria')['body'],'class="gs-carousel"'),'Una página independiente omite la licencia del carrusel.');
checkInstall(installRequest('/admin/plugins',['csrf_token'=>installCsrf(installRequest('/admin/plugins')),'action_toggle_module'=>'1','module_id'=>'booking','toggle_state'=>'1'])['status']===200,'No se activa Booking.');
checkInstall(installRequest('/admin/ai-builder',studioForm(['action'=>'publish_guided','sections'=>['booking'],'current_password'=>$password]))['status']===302,'No se conecta Booking al Estudio.');
checkInstall(str_contains(installRequest('/')['body'],'href="/reservas"'),'El bloque de reservas no abre el motor existente.');
installRequest('/admin/plugins',['csrf_token'=>installCsrf(installRequest('/admin/plugins')),'action_toggle_module'=>'1','module_id'=>'booking','toggle_state'=>'0']);
checkInstall(!str_contains(installRequest('/')['body'],'href="/reservas"'),'El bloque ignora la desactivación de Booking.');
checkInstall(!preg_match('/PHP (?:Warning|Fatal error)|PDOException|Deprecated:/',file_get_contents($log)),'Hay errores de ejecución en la biblioteca de secciones.');
echo "OK: $checks comprobaciones acumuladas de biblioteca, módulos y conservación del Estudio.\n";
