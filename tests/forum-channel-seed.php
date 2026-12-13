<?php
$seedToken=installCsrf(installRequest('/admin/plugins'));
checkInstall(installRequest('/admin/plugins',['csrf_token'=>$seedToken,'action_toggle_module'=>1,'module_id'=>'forum','toggle_state'=>1])['status']===200,'No se activó el foro previo.');
checkInstall(installRequest('/admin/forum',['csrf_token'=>$seedToken,'action'=>'board','category'=>'Comunidad','board'=>'Migraciones'])['status']===303,'No se creó el subforo previo.');
$create='/forum/board/migraciones/new';
$post=installRequest($create,['csrf_token'=>installCsrf(installRequest($create)),'title'=>'Tema anterior al canal','body'=>'Contenido anterior','kind'=>'discussion']);
checkInstall($post['status']===303 && preg_match('~^Location:\s*(/forum/topic/\d+/[^\r\n]+)~mi',$post['headers'],$match)===1,'No se creó el tema de origen.');
$oldTopic=$match[1];
$pdf=$fixture.'/storage/forum-channel.pdf';
file_put_contents($pdf,"%PDF-1.4\n%%EOF\n");
$reply=installRequest($oldTopic.'/reply',['csrf_token'=>$seedToken,'body'=>'Respuesta previa al parche','attachment'=>new CURLFile($pdf,'application/pdf','previo.pdf')],[],true);
checkInstall($reply['status']===303,'No se guardó la respuesta con adjunto previo.');
$attachment=$db->query('SELECT id FROM goldensite_forum_attachments LIMIT 1')->fetchColumn();
checkInstall($attachment && installRequest('/forum/file/'.$attachment)['body']===file_get_contents($pdf),'El adjunto previo no está disponible.');
$forumOracle=[];
foreach (['topics','replies','attachments'] as $table) $forumOracle[$table]=$db->query('SELECT * FROM goldensite_forum_'.$table.' ORDER BY id')->fetchAll();
