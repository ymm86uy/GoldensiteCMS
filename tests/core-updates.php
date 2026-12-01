<?php
// Executed only by the isolated installation harness; never against a user's site.
checkInstall(installRequest('/admin/backups')['status']===302,'El instalador se abrió sin sesión.');
checkInstall(installRequest('/login',['csrf_token'=>installCsrf(installRequest('/login')),'email'=>'owner@example.test','password'=>$password])['status']===302,'No se pudo iniciar la sesión de prueba.');
$screen=installRequest('/admin/backups');
$csrf=installCsrf($screen);
checkInstall($screen['status']===200 && str_contains($screen['body'],'Verificar y preparar ZIP'),'Las actualizaciones exigen licencia PRO.');
checkInstall(installRequest('/admin/release-backup')['status']===200,'El acceso compatible no abre actualizaciones.');
checkInstall(str_contains($screen['body'],'Actualizaciones y respaldos'),'Falta el acceso permanente en la navegación.');
checkInstall(installRequest('/admin/backups',['check_updates'=>'1'])['status']===403,'La consulta de actualizaciones omite CSRF.');
foreach (['apply-update','install-prepared'] as $action) {
    checkInstall(installRequest('/admin/release-backup/'.$action,[])['status']===403,'La actualización omite CSRF: '.$action);
    checkInstall(installRequest('/admin/release-backup/'.$action)['status']===404,'Una actualización permite GET: '.$action);
}
checkInstall(installRequest('/admin/release-backup/apply-update',['csrf_token'=>$csrf,'current_password'=>'incorrecta'])['status']===303,'La preparación no devuelve un resultado al panel.');
$wrong=installRequest('/admin/backups');
checkInstall(str_contains(html_entity_decode($wrong['body'],ENT_QUOTES|ENT_HTML5,'UTF-8'),'Confirma tu contraseña actual.') && !str_contains($wrong['body'],'name="prepared_id"'),'Una contraseña incorrecta prepara una actualización.');
checkInstall(installRequest('/admin/release-backup/install-prepared',['csrf_token'=>$csrf,'current_password'=>$password,'prepared_id'=>str_repeat('0',32)])['status']===303,'La instalación no gestiona identificadores desconocidos.');
checkInstall(str_contains(installRequest('/admin/backups')['body'],'Verifica de nuevo el ZIP'),'Se admite una preparación desconocida.');
if (trim(file_get_contents($fixture.'/release-edition.txt'))==='commercial') {
    checkInstall(!str_contains($screen['body'],'PRO LICENCIADO') && !str_contains($screen['body'],'name="release_tag"'),'Se ofrecen respaldos PRO sin licencia.');
    checkInstall(!str_contains($screen['body'],'Descargar respaldo privado'),'Se revela el historial privado sin licencia.');
    foreach (['/admin/release-backup/create','/admin/release-backup/download/release_fixture.zip','/admin/release-backup/sql/pre-update-'.str_repeat('a',32),'/admin/release-backup/apply-update/extra'] as $path) {
        $response=installRequest($path, str_ends_with($path,'/create')?['csrf_token'=>$csrf,'release_tag'=>'denied']:null);
        checkInstall($response['status']===403,'La excepción permite otra operación PRO: '.$path);
    }
    // A legitimate license must still expose the existing advanced tools.
    $db->exec("INSERT INTO goldensite_module_offers (module_id,tier,amount_cents,currency,period) VALUES ('release-backup','free',0,'USD','once') ON DUPLICATE KEY UPDATE tier='free'");
    checkInstall(str_contains(installRequest('/admin/backups')['body'],'name="release_tag"'),'Se perdió el respaldo cuando el catálogo autoriza su uso.');
    $db->exec("DELETE FROM goldensite_module_offers WHERE module_id='release-backup'");
}
// A delegated editor cannot acquire installation privileges by knowing the new link.
$db->prepare('INSERT INTO goldensite_access_roles (name,permissions_json) VALUES (?,?)')->execute(['Updates reader fixture','["builder.read"]']);$roleId=(int)$db->lastInsertId();
$db->prepare("INSERT INTO users (username,email,password,role,role_id,status) VALUES (?,?,?,'user',2,'active')")->execute(['updates_fixture','updates@example.test',password_hash($password,PASSWORD_DEFAULT)]);$userId=(int)$db->lastInsertId();
$db->prepare('INSERT INTO goldensite_access_members (user_id,role_id) VALUES (?,?)')->execute([$userId,$roleId]);
$adminCookie=$cookie;$cookie=$fixture.'/storage/updates-delegate.cookie';
try {
    checkInstall(installRequest('/login',['csrf_token'=>installCsrf(installRequest('/login')),'email'=>'updates@example.test','password'=>$password])['status']===302,'No se pudo probar el usuario delegado.');
    foreach (['/admin/backups','/admin/release-backup'] as $path) checkInstall(installRequest($path)['status']===403,'Un editor obtiene acceso al instalador.');
    $token=installCsrf(installRequest('/admin/ai-builder'));
    foreach (['apply-update','install-prepared'] as $action) checkInstall(installRequest('/admin/release-backup/'.$action,['csrf_token'=>$token,'current_password'=>$password])['status']===403,'Un editor ejecuta una actualización.');
} finally { $cookie=$adminCookie; }
checkInstall(!preg_match('/PHP (?:Warning|Fatal error)|PDOException|Deprecated:/',file_get_contents($log)),'Hay errores de ejecución en las pruebas de actualización.');
echo "OK: $checks comprobaciones de acceso a actualizaciones, permisos y licencia de respaldos.\n";
