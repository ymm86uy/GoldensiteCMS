<?php
$deleteCsrf=installCsrf(installRequest('/admin/dashboard'));
$adminId=(int)$db->query("SELECT id FROM users WHERE email='owner@example.test'")->fetchColumn();
$db->exec("INSERT INTO goldensite_messages (name,email,subject,message) VALUES ('Fixture','delete-message@example.test','Delete fixture','Disposable')");
$messageId=(int)$db->lastInsertId();
$messagePath='/admin/messages?id='.$messageId;
$messageDelete=['csrf_token'=>$deleteCsrf,'message_id'=>$messageId,'action'=>'delete','current_password'=>$password];
checkInstall(str_contains(installRequest($messagePath)['body'],'Eliminar conversaci'),'El detalle del mensaje no ofrece eliminación.');
checkInstall(installRequest($messagePath,array_replace($messageDelete,['current_password'=>'wrong']))['status']===422,'Se elimina un mensaje con contraseña incorrecta.');
checkInstall(installRequest($messagePath,array_replace($messageDelete,['csrf_token'=>'wrong']))['status']===403,'Se elimina un mensaje sin token válido.');
checkInstall(installRequest($messagePath,['csrf_token'=>$deleteCsrf,'message_id'=>$messageId,'action'=>'draft','reply_message'=>'Fixture'])['status']===302,'No se guardó el borrador de prueba.');
$db->prepare("INSERT INTO goldensite_ticket_history (message_id,actor_id,state,priority,note) VALUES (?,?,'open','normal','Fixture')")->execute([$messageId,$adminId]);
$response=installRequest($messagePath,$messageDelete);
checkInstall($response['status']===303 && preg_match('~^Location: /admin/messages\r?$~mi',$response['headers'])===1,'El borrado no regresa a la bandeja.');
foreach (['goldensite_messages'=>'id','goldensite_message_replies'=>'message_id','goldensite_ticket_history'=>'message_id'] as $table=>$field) {
    checkInstall((int)$db->query("SELECT COUNT(*) FROM $table WHERE $field=$messageId")->fetchColumn()===0,'Quedaron datos del mensaje en '.$table);
}
checkInstall(installRequest($messagePath,$messageDelete)['status']===422,'Se acepta el borrado repetido de un mensaje inexistente.');

$accountPassword='FixtureDelete_'.bin2hex(random_bytes(8));
$manage='/admin/users/manage';
$accountEmail='delete-account@example.test';
$create=['csrf_token'=>$deleteCsrf,'action'=>'create','username'=>'deletefixture','email'=>$accountEmail,'new_password'=>$accountPassword,'current_password'=>$password];
checkInstall(installRequest($manage,$create)['status']===302,'No se pudo crear la cuenta desechable.');
$accountId=(int)$db->query("SELECT id FROM users WHERE email='delete-account@example.test'")->fetchColumn();
checkInstall($accountId>0 && str_contains(installRequest('/admin/dashboard?q=deletefixture')['body'],'Eliminar usuario'),'El directorio no ofrece eliminar la cuenta.');
$userDelete=['csrf_token'=>$deleteCsrf,'action'=>'delete','user_id'=>$accountId,'current_password'=>$password];
checkInstall(installRequest($manage,array_replace($userDelete,['user_id'=>$adminId]))['status']===422,'Se permite eliminar la cuenta propia.');
checkInstall(installRequest($manage,array_replace($userDelete,['csrf_token'=>'wrong']))['status']===403,'Se elimina una cuenta sin token válido.');
checkInstall(installRequest($manage,array_replace($userDelete,['current_password'=>'wrong']))['status']===422,'Se elimina una cuenta sin confirmar contraseña.');
$primaryCookie=$cookie;
$cookie=$fixture.'/storage/delete-test.cookie';
$loginCsrf=installCsrf(installRequest('/login'));
checkInstall(installRequest('/login',['csrf_token'=>$loginCsrf,'email'=>$accountEmail,'password'=>$accountPassword])['status']===302
    && installRequest('/mi-cuenta')['status']===200,'La cuenta desechable no tiene una sesión activa.');
$accountCookie=$cookie;
$cookie=$primaryCookie;
$db->prepare("INSERT INTO goldensite_scim_users (id,user_id,issuer_hash,login_name,subject_hash) VALUES (?,?,?,'fixture',?)")
    ->execute([str_repeat('a',32),$accountId,str_repeat('b',64),str_repeat('c',64)]);
checkInstall(installRequest($manage,$userDelete)['status']===422,'Se permite eliminar localmente una cuenta activa de SCIM.');
$db->prepare('DELETE FROM goldensite_scim_users WHERE user_id=?')->execute([$accountId]);
checkInstall(installRequest($manage,$userDelete)['status']===303,'No se elimina la cuenta desechable.');
checkInstall((int)$db->query("SELECT COUNT(*) FROM users WHERE id=$accountId")->fetchColumn()===0
    && (int)$db->query("SELECT COUNT(*) FROM active_sessions WHERE user_id=$accountId")->fetchColumn()===0,'La cuenta o sus sesiones permanecen en la base.');
$cookie=$accountCookie;
checkInstall(installRequest('/mi-cuenta')['status']===302,'La sesión de la cuenta eliminada conserva acceso.');
$cookie=$primaryCookie;
