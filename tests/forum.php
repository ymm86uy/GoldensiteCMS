<?php
$forumCookie=$cookie;
checkInstall(installRequest('/forum')['status']===404,'El foro inicia desactivado.');
$forumCsrf=installCsrf(installRequest('/admin/plugins'));
checkInstall(installRequest('/admin/plugins',['csrf_token'=>$forumCsrf,'action_toggle_module'=>1,'module_id'=>'forum','toggle_state'=>1])['status']===200,'No se pudo activar el foro.');
$forumCsrf=installCsrf(installRequest('/admin/forum'));
checkInstall(installRequest('/admin/forum',['csrf_token'=>$forumCsrf,'action'=>'board','category'=>'Comunidad','board'=>'Preguntas'])['status']===303,'No se creó el subforo.');
checkInstall(installRequest('/forum')['status']===200 && str_contains(installRequest('/forum')['body'],'/forum/board/preguntas'),'No aparece la jerarquía.');
checkInstall(installRequest('/forum/assets/script')['status']===200,'El editor no carga su script.');
$forumCreate='/forum/board/preguntas/new';
checkInstall(installRequest($forumCreate,['title'=>'Sin token','kind'=>'discussion','body'=>'No debe guardarse'])['status']===403,'El foro acepta publicaciones sin CSRF.');
$forumCsrf=installCsrf(installRequest($forumCreate));
$forumPost=static fn($path,$values)=>installRequest($path,['csrf_token'=>installCsrf(installRequest('/forum/board/preguntas/new'))]+$values);
$forumLink=static function(array $response): string {
    preg_match('/^Location:\s*(\/forum\/topic\/\d+\/[^\r\n?#]+)/mi',$response['headers'],$match);
    return $match[1]??'';
};
$question=$forumPost($forumCreate,['title'=>'Cómo importar audio','kind'=>'question','body'=>'Una **pregunta** con @chosen_admin','tags'=>'audio,importación']);
$q=$forumLink($question);
checkInstall($question['status']===303 && $q!=='','La pregunta no se publicó.');
checkInstall(str_contains(installRequest($q)['body'],'<strong>pregunta</strong>'),'Markdown no se representa en el tema.');
checkInstall(json_decode(installRequest('/forum/tags?q=au')['body'],true)===['audio'],'El autocompletado no encuentra la etiqueta.');
$reply=$forumPost($q.'/reply',['body'=>'Mi respuesta útil.']);
preg_match('/#reply-(\d+)/',$reply['headers'],$replyMatch);
checkInstall($reply['status']===303 && isset($replyMatch[1]),'La respuesta no se publicó.');
$answer=(int)$replyMatch[1];
checkInstall($forumPost($q.'/action',['action'=>'solution','target'=>$answer])['status']===303
    && str_contains(installRequest($q)['body'],'Solución elegida'),'La solución no se marcó.');
$poll=$forumLink($forumPost($forumCreate,['title'=>'Encuesta de prueba','kind'=>'poll','body'=>'Elige una opción','options'=>"Primera\nSegunda"]));
checkInstall($poll!=='','No se creó la encuesta.');
$option=(int)$db->query("SELECT id FROM goldensite_forum_poll_options ORDER BY id LIMIT 1")->fetchColumn();
checkInstall($forumPost($poll.'/action',['action'=>'vote','target'=>$option])['status']===303,'El voto no se registró.');
checkInstall($forumPost($poll.'/action',['action'=>'vote','target'=>$option])['status']===422,'Se aceptó un segundo voto.');
$id=(int)explode('/',$q)[3];
checkInstall(installRequest('/admin/forum',['csrf_token'=>$forumCsrf,'action'=>'delete','topics'=>[$id]])['status']===303
    && installRequest($q)['status']===404,'La papelera deja visible el hilo.');
checkInstall(installRequest('/admin/forum',['csrf_token'=>$forumCsrf,'action'=>'restore','topics'=>[$id]])['status']===303
    && installRequest($q)['status']===200,'La restauración no recuperó el hilo.');
checkInstall(installRequest('/admin/forum',['csrf_token'=>$forumCsrf,'action'=>'filter','words'=>'terminoreservado'])['status']===303
    && $forumPost($q.'/reply',['body'=>'Este mensaje contiene terminoreservado.'])['status']===422,'El filtro no se aplica.');
$forumPreview=$forumPost('/forum/preview',['body'=>"\x60\x60\x60php\nreturn 42;\n\x60\x60\x60"]);
checkInstall(str_contains(json_decode($forumPreview['body'],true)['html']??'','gs-forum-keyword'),'La vista previa no resalta código.');
$forumPdf=$fixture.'/storage/forum-fixture.pdf';
file_put_contents($forumPdf,"%PDF-1.4\n%%EOF\n");
$upload=installRequest($q.'/reply',['csrf_token'=>$forumCsrf,'body'=>'Adjunto de prueba','attachment'=>new CURLFile($forumPdf,'application/pdf','muestra.pdf')],[],true);
unlink($forumPdf);
$attachment=$db->query('SELECT id FROM goldensite_forum_attachments LIMIT 1')->fetchColumn();
checkInstall($upload['status']===303 && $attachment && str_contains(installRequest('/forum/file/'.$attachment)['headers'],'Content-Disposition: attachment'),'El PDF no se sirve como descarga controlada.');
checkInstall($forumPost($q.'/action',['action'=>'follow','target'=>2])['status']===303,'No se guardó el seguimiento de administración.');
$forumUser='forum_member';
$forumPass='FixturePassword_83290!';
$db->prepare("INSERT INTO users (username,email,password,role,role_id,status) VALUES (?,?,?,'user',2,'active')")->execute([$forumUser,'forum-member@example.test',password_hash($forumPass,PASSWORD_BCRYPT)]);
$forumMember=(int)$db->lastInsertId();
$cookie=$fixture.'/storage/forum-member.cookie';
checkInstall(installRequest('/login',['csrf_token'=>installCsrf(installRequest('/login')),'email'=>'forum-member@example.test','password'=>$forumPass])['status']===302,'No se pudo autenticar al miembro.');
checkInstall(installRequest('/admin/forum')['status']!==200,'Un miembro sin permisos accedió a moderación.');
checkInstall($forumPost($q.'/react',['reply'=>$answer,'reaction'=>'helpful'])['status']===303,'No se pudo reaccionar a la respuesta.');
checkInstall($forumPost($q.'/action',['action'=>'follow','target'=>2])['status']===303,'No se guardó el seguimiento.');
checkInstall($forumPost($q.'/reply',['body'=>'Gracias @chosen_admin.'])['status']===303,'No se publicó la mención.');
$cookie=$forumCookie;
checkInstall($forumPost('/forum/notifications/preferences',['direct_email'=>1])['status']===303,'No se guardaron las preferencias de correo.');

$forumWorker=$fixture.'/storage/test-forum-worker.php';
file_put_contents($forumWorker, <<<'PHP'
<?php
putenv('APP_URL=https://example.test');
require dirname(__DIR__).'/app/bootstrap.php';
$send=static function(string $kind,array $mail): bool {
    if ($kind==='email' && $mail['to']==='owner@example.test' && str_contains($mail['body'],'https://example.test/forum/topic/')) echo "MAIL_OK\n";
    return true;
};
$db=App\Core\Database::getInstance();
foreach (['forum_notify','forum_mail'] as $kind) {
    foreach ($db->fetchAll('SELECT id FROM goldensite_module_jobs WHERE kind=? ORDER BY id',[$kind]) as $row) App\Core\ModuleJobs::run($row['id'],$send);
}
PHP);
$forumProcess=proc_open([PHP_BINARY,$forumWorker],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$forumPipes,$fixture,$environment,['bypass_shell'=>true]);
fclose($forumPipes[0]);
$forumMail=stream_get_contents($forumPipes[1]);
$forumError=stream_get_contents($forumPipes[2]);
fclose($forumPipes[1]);
fclose($forumPipes[2]);
checkInstall(proc_close($forumProcess)===0 && str_contains($forumMail,'MAIL_OK'),'El trabajador no preparó el correo de seguimiento. '.$forumError);
unlink($forumWorker);
checkInstall(str_contains(installRequest('/forum/notifications')['body'],'Te mencionaron'),'La notificación de mención no aparece.');
checkInstall(json_decode(installRequest('/forum/notifications/unread')['body'],true)['unread']>=1,'El indicador no cuenta la mención.');
$entry=$db->query("SELECT id FROM goldensite_forum_replies WHERE author_id=$forumMember ORDER BY id DESC LIMIT 1")->fetchColumn();
checkInstall(installRequest('/admin/forum',['csrf_token'=>$forumCsrf,'action'=>'split','topics'=>[$id],'reply'=>$entry,'title'=>'Conversación aparte'])['status']===303,'La división falló.');
$split=(int)$db->query("SELECT id FROM goldensite_forum_topics WHERE title='Conversación aparte'")->fetchColumn();
checkInstall(installRequest('/admin/forum',['csrf_token'=>$forumCsrf,'action'=>'merge','topics'=>[$split],'target'=>$id])['status']===303
    && installRequest('/forum/topic/'.$split.'/conversacion-aparte')['status']===301,'La fusión no conserva la redirección.');
checkInstall(installRequest('/admin/plugins',['csrf_token'=>$forumCsrf,'action_toggle_module'=>1,'module_id'=>'forum','toggle_state'=>0])['status']===200
    && installRequest($q)['status']===404,'Desactivar el módulo deja visible un hilo.');
checkInstall(installRequest('/admin/plugins',['csrf_token'=>$forumCsrf,'action_toggle_module'=>1,'module_id'=>'forum','toggle_state'=>1])['status']===200
    && str_contains(installRequest($q)['body'],'Cómo importar audio'),'Reactivar el foro no recuperó el hilo existente.');
installRequest('/admin/plugins',['csrf_token'=>$forumCsrf,'action_toggle_module'=>1,'module_id'=>'forum','toggle_state'=>0]);

