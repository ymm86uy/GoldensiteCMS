<?php
// Working-tree integration on a disposable installation. Final packages are tested separately.
$edition=trim(file_get_contents($fixture.'/release-edition.txt'));
$overlay=['app/Core/CompositionStudio.php','app/Core/Navigation.php','app/Core/FrontendRuntime.php','app/Controllers/Admin/PageStudioController.php','app/Controllers/Admin/NavigationController.php','app/Controllers/Admin/StudioController.php','views/admin/page_studio.php','views/admin/navigation.php','views/admin/navigation_composition.php','views/admin/navigation_post_target.php','views/admin/published_sections.php','views/admin/studio_guided.php'];
if($edition==='owner')$overlay=array_merge($overlay,['app/Core/OwnerFrontpage.php','views/admin/owner_frontpage.php','public/assets/admin/owner-frontpage.css']);
$overlay=array_merge($overlay,['app/Core/StudioBlocks.php','views/admin/partials/studio-blocks.php','public/assets/admin/studio-blocks.js','public/assets/admin/studio-blocks.css','views/frontend/studio-site.php','public/assets/studio/blocks.css']);
foreach($overlay as $path)checkInstall(copy($root.'/'.$path,$fixture.'/'.$path),'No se prepara el archivo de integración '.$path);
checkInstall(installRequest('/login',['csrf_token'=>installCsrf(installRequest('/login')),'email'=>'owner@example.test','password'=>$password])['status']===302,'No se accede al panel.');
$studio=installRequest('/admin/ai-builder');preg_match('/name="revision" value="([a-f0-9]{64})"/',$studio['body'],$revision);
$design=$edition==='owner'?App\Core\OwnerFrontpage::defaults():App\Core\CompositionStudio::defaults();
$design=array_merge($design,['csrf_token'=>installCsrf($studio),'revision'=>$revision[1],'action'=>'publish_guided','current_password'=>$password,'replace_draft'=>'1']);
checkInstall(installRequest('/admin/ai-builder',$design)['status']===302,'No se publica la composición nativa de ensayo.');
$pagesScreen=installRequest('/admin/pages');$menusScreen=installRequest('/admin/menus');
checkInstall(str_contains(html_entity_decode($pagesScreen['body'],ENT_QUOTES,'UTF-8'),'Secciones publicadas desde el Estudio')&&str_contains(html_entity_decode($pagesScreen['body'],ENT_QUOTES,'UTF-8'),'sin crear páginas ni copias'),'Páginas no refleja la portada publicada.');
checkInstall(str_contains(html_entity_decode($menusScreen['body'],ENT_QUOTES,'UTF-8'),'Menú de la composición publicada')&&str_contains($menusScreen['body'],'navigation_source'),'Navegación no identifica el menú de la composición.');
checkInstall((int)$db->query('SELECT COUNT(*) FROM goldensite_pages')->fetchColumn()===0,'Listar secciones crea páginas duplicadas.');
foreach(['page'=>['/admin/pages','goldensite_pages','reflection-page'],'post'=>['/admin/posts','goldensite_posts','reflection-post']] as $kind=>[$path,$table,$slug]) {
    $screen=installRequest($path);
    checkInstall(installRequest($path,['csrf_token'=>installCsrf($screen),'action'=>'create','title'=>'Reflection '.$kind,'slug'=>$slug,'content'=>'<p>Content '.$kind.' reflection.</p>','status'=>'published'])['status']===302,'No se crea el documento canónico.');
    ${$kind.'Id'}=(int)$db->query("SELECT id FROM $table WHERE slug='$slug'")->fetchColumn();
}
checkInstall(str_contains(installRequest('/admin/posts')['body'],'/blog/reflection-post')&&str_contains(installRequest('/admin/pages')['body'],'/page/reflection-page'),'El panel no muestra las URL públicas canónicas.');
$token=installCsrf(installRequest('/admin/menus'));
$menuBase=['csrf_token'=>$token,'action'=>'add','parent_id'=>0,'visibility'=>'all','sort_order'=>10,'url'=>'','is_active'=>'1'];
checkInstall(installRequest('/admin/menus',$menuBase+['title'=>'Página vinculada de prueba','page_id'=>$pageId])['status']===302,'No se vincula la página existente.');
checkInstall(installRequest('/admin/menus',$menuBase+['title'=>'Artículo vinculado de prueba','page_id'=>0,'post_id'=>$postId])['status']===302,'No se vincula el artículo existente.');
checkInstall(installRequest('/admin/menus',array_replace($menuBase,['title'=>'Private admin navigation marker','url'=>'/login','page_id'=>0,'visibility'=>'admin']))['status']===302,'No se prepara el enlace con visibilidad administrativa.');
checkInstall(installRequest('/admin/menus',$menuBase+['title'=>'Destino ambiguo','page_id'=>$pageId,'post_id'=>$postId])['status']===422,'Se admite un destino ambiguo.');
checkInstall(installRequest('/admin/menus',['action'=>'set_source','navigation_source'=>'menus'])['status']===403,'Se cambia el origen sin CSRF.');
checkInstall(installRequest('/admin/menus',['csrf_token'=>$token,'action'=>'set_source','navigation_source'=>'unknown'])['status']===422,'Se admite un origen no válido.');
checkInstall(installRequest('/admin/menus',['csrf_token'=>$token,'action'=>'set_source','navigation_source'=>'menus'])['status']===302,'No se activa el menú administrado.');
$nav=static function(string $html):string{preg_match('~<header\b[^>]*>[\s\S]*?<nav\b[^>]*>([\s\S]*?)</nav>~i',$html,$m);return $m[1]??'';};
foreach(['/','/page/reflection-page','/blog/reflection-post'] as $path) {
    $response=installRequest($path);$navigation=$nav($response['body']);
    checkInstall($response['status']===200&&str_contains($navigation,'/page/reflection-page')&&str_contains($navigation,'/blog/reflection-post'),'La navegación administrada no se refleja en '.$path);
}
$anonymous=curl_init($fixtureOrigin.'/');curl_setopt_array($anonymous,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>15,CURLOPT_PROXY=>'']);$anonymousBody=curl_exec($anonymous);$anonymousStatus=curl_getinfo($anonymous,CURLINFO_HTTP_CODE);curl_close($anonymous);
checkInstall($anonymousStatus===200&&!str_contains($nav($anonymousBody),'Private admin navigation marker'),'El menú público revela un enlace reservado a administración.');
foreach(['page'=>['/admin/pages','goldensite_pages',$pageId,'reflection-page'],'post'=>['/admin/posts','goldensite_posts',$postId,'reflection-post']] as $kind=>[$path,$table,$id,$slug]) {
    $row=$db->query("SELECT * FROM $table WHERE id=$id")->fetch();
    checkInstall(installRequest($path,['csrf_token'=>installCsrf(installRequest($path)),'action'=>'save','page_id'=>$id,'revision'=>App\Core\EditorialHistory::fingerprint($row),'title'=>$row['title'],'slug'=>$slug.'-new','content'=>$row['content'],'status'=>'published'])['status']===302,'No se cambia la dirección del documento.');
}
$front=$nav(installRequest('/')['body']);
checkInstall(str_contains($front,'/page/reflection-page-new')&&str_contains($front,'/blog/reflection-post-new'),'Los enlaces no siguen las direcciones modificadas.');
checkInstall((int)$db->query('SELECT COUNT(*) FROM goldensite_pages')->fetchColumn()===1&&(int)$db->query('SELECT COUNT(*) FROM goldensite_posts')->fetchColumn()===1&&(int)$db->query('SELECT COUNT(*) FROM goldensite_menus')->fetchColumn()===3,'La vinculación duplica contenido o menús.');
checkInstall(installRequest('/admin/posts',['csrf_token'=>installCsrf(installRequest('/admin/posts')),'action'=>'delete','page_id'=>$postId])['status']===302,'No se retira el artículo de ensayo.');
checkInstall(!str_contains($nav(installRequest('/')['body']),'/blog/reflection-post-new'),'Se sigue publicando un enlace al artículo eliminado.');
checkInstall(installRequest('/admin/menus',['csrf_token'=>$token,'action'=>'set_source','navigation_source'=>'composition'])['status']===302,'No se puede recuperar el menú anterior.');
checkInstall(!str_contains($nav(installRequest('/')['body']),'/page/reflection-page-new'),'No se restablece el menú de la composición.');
echo "OK: $checks comprobaciones de contenido, navegación y ausencia de duplicados en $edition.\n";
