<?php
installRequest('/login',['csrf_token'=>installCsrf(installRequest('/login')),'email'=>'owner@example.test','password'=>$password]);
$token=installCsrf(installRequest('/admin/pages'));
foreach (['page'=>'pages','post'=>'posts'] as $entity=>$routeName) {
    $route='/admin/'.$routeName;
    $slug='history-fixture-'.$entity;
    $path='/'.($entity==='page'?'page':'blog').'/'.$slug;
    $input=['csrf_token'=>$token,'action'=>'save','title'=>'Prueba editorial','slug'=>$slug,'status'=>'published','content'=>"<p>Versión inicial de prueba</p>\n<p>Otro párrafo con\ttexto.</p>"];
    $create=installRequest($route,$input);
    checkInstall($create['status']===302 && preg_match('/Location: [^\r\n]+\?id=(\d+)/i',$create['headers'],$match)===1,'No se creó el documento de prueba.');
    $id=(int)$match[1];
    $current=$route.'?id='.$id;
    $table=$entity==='page'?'goldensite_pages':'goldensite_posts';
    checkInstall($db->query('SELECT content FROM '.$table.' WHERE id='.$id)->fetchColumn()===$input['content'],'No se conserva el contenido multilínea del '.$entity);
    foreach(["texto\0inválido",['not'=>'text'],"texto\x0binválido"] as $invalidContent){
        $invalid=installRequest($route,array_replace($input,['page_id'=>$id,'content'=>$invalidContent]));
        checkInstall($invalid['status']!==302&&$db->query('SELECT content FROM '.$table.' WHERE id='.$id)->fetchColumn()===$input['content'],'Un contenido inválido alteró el '.$entity);
    }
    $find=$db->prepare('SELECT id,author_name FROM goldensite_editorial_history WHERE entity=? AND document_id=? ORDER BY id LIMIT 1');
    $find->execute([$entity,$id]);
    $first=$find->fetch();
    checkInstall($first && $first['author_name']==='chosen_admin','No se registró el autor de la versión.');
    $input['page_id']=$id;
    $input['content']='<p>Versión publicada vigente</p>';
    checkInstall(installRequest($current,$input)['status']===302,'No se guardó la nueva versión.');
    $comparison=installRequest($current.'&compare='.$first['id']);
    checkInstall(str_contains($comparison['body'],'id="editorial-comparison"') && str_contains(html_entity_decode($comparison['body'],ENT_QUOTES|ENT_HTML5,'UTF-8'),'<p>Versión inicial de prueba</p>'),'El comparador no muestra la versión anterior como texto.');
    $recover=['csrf_token'=>$token,'action'=>'recover','page_id'=>$id,'history_id'=>$first['id']];
    checkInstall(installRequest($current,$recover)['status']===303 && str_contains(installRequest($path)['body'],'Versión publicada vigente'),'Recuperar un borrador cambió la publicación.');
    $edit=installRequest($current);
    checkInstall(str_contains($edit['body'],'Borrador recuperado') && preg_match('/name="revision" value="([a-f0-9]{64})"/',$edit['body'],$revision)===1,'No se abrió el borrador recuperado.');
    $publish=array_replace($input,['action'=>'publish_recovery','content'=>"<p>Versión inicial de prueba</p>\n<p>Otro párrafo con\ttexto.</p>",'recovery_version'=>$first['id'],'revision'=>$revision[1]]);
    checkInstall(installRequest($current,$publish)['status']===302 && str_contains(html_entity_decode(installRequest($path)['body'],ENT_QUOTES|ENT_HTML5,'UTF-8'),'Versión inicial de prueba'),'La recuperación no se publicó explícitamente.');
    checkInstall(installRequest($current,$publish)['status']===422,'Se pudo reutilizar una recuperación ya publicada.');
    installRequest($current,['csrf_token'=>$token,'action'=>'delete','page_id'=>$id]);
}
installRequest('/logout',['csrf_token'=>$token]);
