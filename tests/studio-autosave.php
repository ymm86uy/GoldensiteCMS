<?php
// Runs only inside the dedicated installation fixture, after the Studio suites.
$screen=installRequest('/admin/ai-builder');
checkInstall(str_contains($screen['body'],'data-studio-autosave checked')&&str_contains($screen['body'],'data-autosave-status'),'No aparece el estado del autoguardado.');
$publishedBefore=$db->query("SELECT setting_value FROM settings WHERE setting_key='custom_ai_frontend'")->fetchColumn();
$pagesBefore=$db->query('SELECT COUNT(*) FROM goldensite_pages')->fetchColumn();
$historyBefore=$db->query('SELECT COUNT(*) FROM goldensite_builder_versions')->fetchColumn();
$auto=studioForm(['action'=>'autosave_guided','sections'=>['testimonials'],'testimonials'=>[['quote'=>'Borrador incompleto','name'=>'','role'=>'']],'site_mode'=>'multipage','headline'=>'Autoguardado de prueba']);
checkInstall(installRequest('/admin/ai-builder',array_diff_key($auto,['csrf_token'=>true]))['status']===403,'El autoguardado omite CSRF.');
checkInstall(installRequest('/admin/ai-builder',array_diff_key($auto,['revision'=>true]))['status']===422,'El autoguardado admite una revisión ausente.');
$saved=installRequest('/admin/ai-builder',$auto);$ack=json_decode($saved['body'],true);
checkInstall($saved['status']===200&&preg_match('/^[a-f0-9]{64}$/D',$ack['revision']??'')===1,'El autoguardado no confirma una revisión.');
checkInstall($ack['revision']!==$auto['revision'],'El guardado devuelve una revisión anterior.');
checkInstall(str_contains($db->query("SELECT setting_value FROM settings WHERE setting_key='builder_draft_spec'")->fetchColumn(),'Autoguardado de prueba'),'No se guarda el borrador incompleto.');
checkInstall($db->query("SELECT setting_value FROM settings WHERE setting_key='custom_ai_frontend'")->fetchColumn()===$publishedBefore,'El autoguardado modifica la publicación.');
checkInstall($db->query('SELECT COUNT(*) FROM goldensite_pages')->fetchColumn()===$pagesBefore&&$db->query('SELECT COUNT(*) FROM goldensite_builder_versions')->fetchColumn()===$historyBefore,'Autoguardar crea páginas o versiones publicadas.');
$other=studioForm(['action'=>'save_guided','headline'=>'Cambios de otra pestaña']);
checkInstall(installRequest('/admin/ai-builder',$other)['status']===302,'Falla el guardado manual concurrente.');
$stale=array_replace($auto,['revision'=>$ack['revision'],'headline'=>'Sobrescritura antigua']);
checkInstall(installRequest('/admin/ai-builder',$stale)['status']===409,'Una pestaña obsoleta sobrescribe el borrador.');
checkInstall((json_decode($db->query("SELECT setting_value FROM settings WHERE setting_key='builder_draft_spec'")->fetchColumn(),true)['headline']??'')==='Cambios de otra pestaña','El conflicto pierde el guardado anterior.');
$fresh=studioForm(['action'=>'autosave_guided','headline'=>'Nueva revisión confirmada']);
checkInstall(installRequest('/admin/ai-builder',$fresh)['status']===200,'Una revisión vigente no permite continuar.');
checkInstall(installRequest('/admin/ai-builder',studioForm(['action'=>'autosave_guided','headline'=>'<b>HTML no permitido</b>']))['status']===422,'El autoguardado omite validación de texto.');
$legacy='<!doctype html><html><head><title>Manual</title></head><body><h1>Documento avanzado</h1></body></html>';
checkInstall(installRequest('/admin/ai-builder',studioForm(['action'=>'save_draft','html_code'=>$legacy]))['status']===302,'No se conserva el editor avanzado.');
checkInstall(str_contains(installRequest('/admin/ai-builder')['body'],'data-studio-autosave disabled'),'El autoguardado arranca sobre un borrador avanzado.');
checkInstall(installRequest('/admin/ai-builder',studioForm(['action'=>'autosave_guided','replace_draft'=>'1']))['status']===409,'El autoguardado reemplaza un borrador avanzado.');
checkInstall($db->query("SELECT setting_value FROM settings WHERE setting_key='builder_draft_html'")->fetchColumn()===$legacy,'Se perdió el documento avanzado.');
checkInstall(installRequest('/admin/ai-builder',studioForm(['action'=>'save_guided','replace_draft'=>'1']))['status']===302,'No puede confirmarse la sustitución mediante guardado manual.');
$db->prepare('INSERT INTO goldensite_access_roles (name,permissions_json) VALUES (?,?)')->execute(['Autosave read role','["builder.read"]']);$role=(int)$db->lastInsertId();
$db->prepare("INSERT INTO users (username,email,password,role,role_id,status) VALUES (?,?,?,'user',2,'active')")->execute(['auto_reader','auto_reader@example.test',password_hash($password,PASSWORD_DEFAULT)]);$reader=(int)$db->lastInsertId();
$db->prepare('INSERT INTO goldensite_access_members (user_id,role_id) VALUES (?,?)')->execute([$reader,$role]);$oldCookie=$cookie;$cookie=$fixture.'/storage/autosave-read.cookie';
try{
 checkInstall(installRequest('/login',['csrf_token'=>installCsrf(installRequest('/login')),'email'=>'auto_reader@example.test','password'=>$password])['status']===302,'No se inicia la sesión de solo lectura.');
 checkInstall(installRequest('/admin/ai-builder',studioForm(['action'=>'autosave_guided']))['status']===403,'Una cuenta de solo lectura autoguarda.');
}finally{$cookie=$oldCookie;$db->prepare('DELETE FROM goldensite_access_members WHERE user_id=?')->execute([$reader]);$db->prepare('DELETE FROM users WHERE id=?')->execute([$reader]);$db->prepare('DELETE FROM goldensite_access_roles WHERE id=?')->execute([$role]);}
checkInstall(!preg_match('/PHP (?:Warning|Fatal error)|PDOException|Deprecated:/',file_get_contents($log)),'El autoguardado provoca errores internos.');
echo "OK: $checks comprobaciones acumuladas de Estudio, módulos y autoguardado.\n";
