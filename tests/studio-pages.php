<?php
// Continues the existing guided-studio suite in an isolated installation.
$multi=['site_mode'=>'multipage','services_slug'=>'estudio-servicios','about_slug'=>'estudio-nosotros','contact_slug'=>'estudio-contacto','name'=>'Marca compartida','font'=>'editorial','accent'=>'#ad4f32','form_id'=>(string)$formId];
$pagesBefore=(int)$db->query('SELECT COUNT(*) FROM goldensite_pages')->fetchColumn();
$menusBefore=(int)$db->query('SELECT COUNT(*) FROM goldensite_menus')->fetchColumn();
$beforeHome=$db->query("SELECT setting_value FROM settings WHERE setting_key='custom_ai_frontend'")->fetchColumn();
$preview=installRequest('/admin/ai-builder',studioForm($multi+['action'=>'preview_guided','preview_page'=>'about']));
$html=json_decode($preview['body'],true)['html']??'';
checkInstall($preview['status']===200&&str_contains($html,'gs-page-title')&&str_contains($html,'Marca compartida'),'La vista previa no muestra una página con la marca.');
checkInstall((int)$db->query('SELECT COUNT(*) FROM goldensite_pages')->fetchColumn()===$pagesBefore,'La vista previa crea páginas.');
checkInstall(installRequest('/admin/ai-builder',studioForm($multi+['action'=>'save_guided']))['status']===302,'No se guarda el sitio multipágina como borrador.');
checkInstall((int)$db->query('SELECT COUNT(*) FROM goldensite_pages')->fetchColumn()===$pagesBefore&&$db->query("SELECT setting_value FROM settings WHERE setting_key='custom_ai_frontend'")->fetchColumn()===$beforeHome,'Guardar un borrador altera contenido público.');
$single=array_merge($multi,['site_mode'=>'single','action'=>'save_guided']);
checkInstall(installRequest('/admin/ai-builder',studioForm($single))['status']===302,'No se puede preparar una portada única.');
$staleMetadata=studioForm($single);$metadataHtml=$db->query("SELECT setting_value FROM settings WHERE setting_key='builder_draft_html'")->fetchColumn();
checkInstall(installRequest('/admin/ai-builder',studioForm(array_merge($single,['services_slug'=>'otra-direccion'])))['status']===302&&$db->query("SELECT setting_value FROM settings WHERE setting_key='builder_draft_html'")->fetchColumn()===$metadataHtml,'La prueba de revisión no conserva el mismo HTML.');
checkInstall(installRequest('/admin/ai-builder',$staleMetadata)['status']===422,'Una pestaña antigua sobrescribe ajustes que no cambian el HTML.');
checkInstall(installRequest('/admin/ai-builder',studioForm($multi+['action'=>'save_guided']))['status']===302,'No se recupera el borrador multipágina tras el conflicto.');
foreach ([['site_mode'=>['bad']],['site_mode'=>'other'],['about_slug'=>'../private'],['about_slug'=>$multi['services_slug']]] as $bad) {
    checkInstall(in_array(installRequest('/admin/ai-builder',studioForm(array_merge($multi,['action'=>'save_guided'],$bad)))['status'],[403,422],true),'Se permite una estructura o dirección inválida.');
}
checkInstall(installRequest('/admin/ai-builder',studioForm($multi+['action'=>'publish_guided','current_password'=>'incorrecta']))['status']===422,'Se publican páginas sin contraseña correcta.');
// Collision in the second page must roll back the first insert and its menu/history.
$db->prepare("INSERT INTO goldensite_pages (title,slug,content,status,is_published) VALUES (?,?,?,'published',1)")->execute(['Página existente','estudio-nosotros','<p>Contenido anterior que se conserva.</p>']);$existingId=(int)$db->lastInsertId();
checkInstall(installRequest('/admin/ai-builder',studioForm($multi+['action'=>'publish_guided','current_password'=>$password]))['status']===422,'Se sustituye una página ajena por coincidencia de dirección.');
checkInstall((int)$db->query('SELECT COUNT(*) FROM goldensite_pages')->fetchColumn()===$pagesBefore+1&&(int)$db->query('SELECT COUNT(*) FROM goldensite_menus')->fetchColumn()===$menusBefore,'Una colisión deja una publicación parcial.');
checkInstall($db->query("SELECT content FROM goldensite_pages WHERE id=$existingId")->fetchColumn()==='<p>Contenido anterior que se conserva.</p>','Se alteró la página existente.');
checkInstall($db->query("SELECT setting_value FROM settings WHERE setting_key='custom_ai_frontend'")->fetchColumn()===$beforeHome,'Una colisión cambió la portada.');
$multi['about_slug']='estudio-equipo';
checkInstall(installRequest('/admin/ai-builder',studioForm($multi+['action'=>'publish_guided','current_password'=>$password]))['status']===302,'No se publica el sitio multipágina.');
$map=json_decode($db->query("SELECT setting_value FROM settings WHERE setting_key='builder_site_pages'")->fetchColumn(),true);
checkInstall(count($map)===3&&(int)$db->query('SELECT COUNT(*) FROM goldensite_pages')->fetchColumn()===$pagesBefore+4,'No se reutiliza el almacén de páginas.');
checkInstall((int)$db->query('SELECT COUNT(*) FROM goldensite_menus')->fetchColumn()===$menusBefore+3,'No se crean enlaces vinculados a páginas.');
foreach ($map as $section=>$entry) {
    $page=$db->query('SELECT * FROM goldensite_pages WHERE id='.(int)$entry['id'])->fetch();
    checkInstall($page['status']==='published'&&(int)$page['is_published']===1,'No se publica una página seleccionada.');
    checkInstall(!str_contains($page['content'],'<html')&&!str_contains($page['content'],'csrf_token'),'La página duplica el documento o guarda tokens.');
    checkInstall((int)$db->query("SELECT COUNT(*) FROM goldensite_editorial_history WHERE entity='page' AND document_id=".(int)$page['id'])->fetchColumn()>=1,'Falta historial editorial nativo.');
    $response=installRequest('/page/'.$page['slug']);
    checkInstall($response['status']===200&&str_contains($response['body'],'gs-page-title')&&str_contains($response['body'],'--gs-accent:#ad4f32')&&str_contains($response['body'],'Georgia'),'La página no comparte la identidad visual.');
    checkInstall(str_contains(html_entity_decode($response['body'],ENT_QUOTES|ENT_HTML5,'UTF-8'),'<title>'.$page['title'].' · Marca compartida</title>'),'La página no comparte la marca en su título SEO.');
    checkInstall(str_contains($response['headers'],"script-src 'self';"),'La página guiada pierde la política de scripts restringida.');
    if ($section==='contact') checkInstall(str_contains($page['content'],'[goldensite_form id="')&&str_contains($response['body'],'/forms/studio-contact'),'La página de contacto no reutiliza Form Builder.');
}
checkInstall(installRequest('/admin/plugins',['csrf_token'=>installCsrf(installRequest('/admin/plugins')),'action_toggle_module'=>'1','module_id'=>'form-builder','toggle_state'=>'0'])['status']===200,'No se puede desactivar el formulario nativo.');
checkInstall(installRequest('/page/estudio-contacto')['status']===200,'Desactivar un formulario rompe la página de contacto.');
installRequest('/admin/plugins',['csrf_token'=>installCsrf(installRequest('/admin/plugins')),'action_toggle_module'=>'1','module_id'=>'form-builder','toggle_state'=>'1']);
// Public headers reuse menu visibility and never recreate a manually hidden link.
$servicesId=(int)$map['services']['id'];
$db->exec("UPDATE goldensite_menus SET is_active=0 WHERE page_id=$servicesId");
checkInstall(!str_contains(installRequest('/')['body'],'href="/page/estudio-servicios"'),'La cabecera ignora un enlace desactivado en Navegación.');
$db->exec("UPDATE goldensite_menus SET is_active=1 WHERE page_id=$servicesId");
checkInstall(str_contains(installRequest('/')['body'],'/page/estudio-equipo'),'La portada no enlaza las páginas creadas.');
$independentPage=installRequest('/page/estudio-nosotros');
checkInstall($independentPage['status']===200&&str_contains($independentPage['body'],'Contenido anterior que se conserva.')&&str_contains($independentPage['body'],'Marca compartida'),'La página independiente debe conservar su contenido y compartir la marca publicada.');
checkInstall($db->query("SELECT content FROM goldensite_pages WHERE id=$existingId")->fetchColumn()==='<p>Contenido anterior que se conserva.</p>','El marco compartido modifica contenido independiente.');
checkInstall(installRequest('/admin/ai-builder',studioForm($multi+['action'=>'publish_guided','current_password'=>$password]))['status']===302,'No se puede volver a publicar.');
checkInstall((int)$db->query('SELECT COUNT(*) FROM goldensite_pages')->fetchColumn()===$pagesBefore+4&&(int)$db->query('SELECT COUNT(*) FROM goldensite_menus')->fetchColumn()===$menusBefore+3,'Volver a publicar duplica páginas o menús.');
$aboutId=(int)$map['about']['id'];$about=$db->query("SELECT * FROM goldensite_pages WHERE id=$aboutId")->fetch();
$manual=['action'=>'save','page_id'=>$aboutId,'title'=>'Equipo editado','slug'=>'equipo-personalizado','content'=>'<p>Edición manual conservada 48152.</p>','status'=>'published','revision'=>App\Core\EditorialHistory::fingerprint($about),'csrf_token'=>installCsrf(installRequest('/admin/pages'))];
checkInstall(installRequest('/admin/pages',$manual)['status']===302,'No se edita la página desde el editor existente.');
checkInstall(str_contains(installRequest('/')['body'],'/page/equipo-personalizado')&&!str_contains(installRequest('/')['body'],'href="/page/estudio-equipo"'),'La portada no sigue el cambio de dirección.');
$multi['accent']='#386a57';$multi['services_title']='Servicios actualizados';
checkInstall(installRequest('/admin/ai-builder',studioForm($multi+['action'=>'publish_guided','current_password'=>$password]))['status']===302,'La marca no puede actualizarse tras una edición independiente.');
checkInstall($db->query("SELECT content FROM goldensite_pages WHERE id=$aboutId")->fetchColumn()===$manual['content'],'El Estudio sobrescribe una edición manual.');
$public=installRequest('/page/equipo-personalizado');
checkInstall(str_contains($public['body'],'Edición manual conservada 48152.')&&str_contains($public['body'],'--gs-accent:#386a57'),'La edición manual no conserva la marca compartida.');
checkInstall(str_contains(html_entity_decode(installRequest('/admin/ai-builder')['body'],ENT_QUOTES|ENT_HTML5,'UTF-8'),'Edición independiente conservada'),'No se informa la independencia de la página editada.');
$about=$db->query("SELECT * FROM goldensite_pages WHERE id=$aboutId")->fetch();$manual['status']='draft';$manual['revision']=App\Core\EditorialHistory::fingerprint($about);
checkInstall(installRequest('/admin/pages',$manual)['status']===302,'No se retira la publicación desde Páginas.');
checkInstall(installRequest('/page/equipo-personalizado')['status']===404&&!str_contains(installRequest('/')['body'],'href="/page/equipo-personalizado"'),'La portada expone una página retirada.');
checkInstall(installRequest('/admin/ai-builder',studioForm($multi+['action'=>'publish_guided','current_password'=>$password]))['status']===302&&$db->query("SELECT status FROM goldensite_pages WHERE id=$aboutId")->fetchColumn()==='draft','Volver a publicar reactiva una página retirada.');
$contactId=(int)$map['contact']['id'];
checkInstall(installRequest('/admin/pages',['csrf_token'=>installCsrf(installRequest('/admin/pages')),'action'=>'delete','page_id'=>$contactId])['status']===302,'No se elimina una página desde el editor nativo.');
checkInstall(installRequest('/admin/ai-builder',studioForm($multi+['action'=>'publish_guided','current_password'=>$password]))['status']===302&&!$db->query("SELECT id FROM goldensite_pages WHERE id=$contactId")->fetchColumn(),'El Estudio recrea una página eliminada.');
checkInstall(!str_contains(installRequest('/')['body'],'href="/page/estudio-contacto"'),'La portada conserva un enlace a una página eliminada.');
$before=(int)$db->query('SELECT COUNT(*) FROM goldensite_pages')->fetchColumn();
checkInstall(installRequest('/admin/ai-builder',studioForm(array_merge($multi,['site_mode'=>'single','action'=>'publish_guided','current_password'=>$password])))['status']===302&&(int)$db->query('SELECT COUNT(*) FROM goldensite_pages')->fetchColumn()===$before,'Volver a una portada elimina páginas.');
$currentHome=$db->query("SELECT setting_value FROM settings WHERE setting_key='custom_ai_frontend'")->fetchColumn();
$version=$db->query("SELECT id FROM goldensite_builder_versions WHERE composition_json LIKE '%\"site_mode\":\"multipage\"%' ORDER BY id DESC LIMIT 1")->fetchColumn();
checkInstall((int)$version>0,'Falta la composición multipágina en el historial existente.');
checkInstall(installRequest('/admin/ai-builder',studioForm(['action'=>'restore_version','version_id'=>$version,'current_password'=>$password]))['status']===302,'No se recupera el diseño multipágina como borrador.');
$restored=json_decode($db->query("SELECT setting_value FROM settings WHERE setting_key='builder_draft_spec'")->fetchColumn(),true);
checkInstall(($restored['site_mode']??'')==='multipage'&&$db->query("SELECT setting_value FROM settings WHERE setting_key='custom_ai_frontend'")->fetchColumn()===$currentHome&&(int)$db->query('SELECT COUNT(*) FROM goldensite_pages')->fetchColumn()===$before,'Recuperar un diseño publica o modifica páginas de forma implícita.');
checkInstall(!preg_match('/PHP (?:Warning|Fatal error)|PDOException|Deprecated:/',file_get_contents($log)),'Hay errores de ejecución en el sitio multipágina.');
echo "OK: $checks comprobaciones acumuladas de estudio, páginas, marca y conservación de contenido.\n";
