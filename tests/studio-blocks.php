<?php
// Source integration on a disposable native installation, not the production website.
$edition=trim(file_get_contents($fixture.'/release-edition.txt'));
$overlay=['app/Core/StudioBlocks.php','app/Core/CompositionStudio.php','app/Core/ThemeService.php','app/Core/Navigation.php','app/Core/FrontendRuntime.php','app/Controllers/Admin/StudioController.php','app/Controllers/Admin/ThemeController.php','app/Controllers/Admin/PageStudioController.php','views/admin/studio_guided.php','views/admin/partials/studio-blocks.php','views/admin/studio.php','views/admin/page_studio.php','views/admin/published_sections.php','views/frontend/studio-site.php','public/assets/studio/site.css','public/assets/studio/blocks.css','public/assets/admin/studio-blocks.js'];
$packaged=getenv('GOLDENSITE_TEST_STUDIO_PACKAGED')==='1';
$overlay[]='views/frontend/partials/studio-sections.php';
foreach(array_merge($overlay,['public/assets/admin/studio.js','public/assets/admin/studio-guided.js']) as $path) {
    checkInstall($packaged?(is_file($fixture.'/'.$path)&&hash_file('sha256',$root.'/'.$path)===hash_file('sha256',$fixture.'/'.$path)):copy($root.'/'.$path,$fixture.'/'.$path),'Código del Estudio comprobado: '.$path);
}
checkInstall(installRequest('/login',['csrf_token'=>installCsrf(installRequest('/login')),'email'=>'owner@example.test','password'=>$password])['status']===302,'Acceso de prueba');
$screen=installRequest('/admin/ai-builder?mode=blocks');$body=html_entity_decode($screen['body'],ENT_QUOTES,'UTF-8');
checkInstall($screen['status']===200&&str_contains($body,'Construye a tu manera.'),'Entrada de bloques disponible');
preg_match('/name="revision" value="([a-f0-9]{64})"/',$screen['body'],$revision);
$row=App\Core\StudioBlocks::defaults();$row['title']='Bloques nativos de prueba';$row['columns']='3';$row['effect']='scroll-reveal';$row['hover']='lift';$row['cells'][0]['title']='Columna principal';$row['cells'][0]['text']='Contenido propio';$row['cells'][0]['cta']='Contacto';$row['cells'][0]['url']='/contacto';$row['cells'][3]['title']='Columna oculta conservada';
$row=array_replace($row,['layout'=>'poster','image_ratio'=>'portrait','image_fit'=>'contain','image_focus'=>'top','tempo'=>'gentle']);
$row['buttons']=[['text'=>'Ver servicios','url'=>'/servicios','style'=>'outline','size'=>'normal','corners'=>'soft'],['text'=>'Contactar','url'=>'/contacto','style'=>'text','size'=>'compact','corners'=>'pill']];
$design=App\Core\CompositionStudio::defaults();$design['follow_theme']='1';$design['sections']=[];$design['header_sticky']='1';$design['block_rows']=[$row];
$design=array_replace($design,['hero_layout'=>'immersive','hero_image_ratio'=>'wide','hero_image_fit'=>'contain','hero_image_focus'=>'top','hero_effect'=>'fade','hero_tempo'=>'gentle']);
$design['buttons']=['header'=>['text'=>'Ver nuestro trabajo','url'=>'/page/proyectos'],'contact'=>['text'=>'Escríbenos','url'=>'/contacto'],'page_projects'=>['text'=>'Explorar proyectos','url'=>'/page/proyectos']];
$design['hero_buttons']=[['text'=>'Explorar','url'=>'/servicios','style'=>'solid','size'=>'large','corners'=>'square'],['text'=>'Contactar al equipo','url'=>'/contacto','style'=>'outline','size'=>'normal','corners'=>'soft']];
$form=$design+['csrf_token'=>installCsrf($screen),'revision'=>$revision[1],'editor_mode'=>'blocks','replace_draft'=>'1'];
checkInstall(installRequest('/admin/ai-builder',$design+['action'=>'preview_guided'])['status']===403,'CSRF de vista previa');
$r=installRequest('/admin/ai-builder',$form+['action'=>'preview_guided']);$preview=json_decode($r['body'],true);
checkInstall($r['status']===200&&str_contains($preview['html']??'','--block-columns:3'),'Vista previa de columnas');
checkInstall(str_contains($preview['html'],'data-block-effect="scroll-reveal"')&&str_contains($preview['html'],'prefers-reduced-motion'),'Efectos y movimiento reducido');
checkInstall(str_contains($preview['html'],'data-block-layout="poster"')&&str_contains($preview['html'],'data-block-image-ratio="portrait"')&&str_contains($preview['html'],'data-block-tempo="gentle"'),'Composición visual en la vista previa nativa');
foreach(App\Core\CompositionStudio::HERO_OPTIONS['hero_layout'] as $layout=>$label){$candidate=$form;$candidate['hero_layout']=$layout;$result=installRequest('/admin/ai-builder',$candidate+['action'=>'preview_guided']);$document=json_decode($result['body'],true)['html']??'';checkInstall($result['status']===200&&str_contains($document,'data-hero-layout="'.$layout.'"')&&substr_count($document,'class="gs-hero-copy"')===1,'Cada variante conserva una única portada y su contenido');}
$legacyHero=array_diff_key($form,App\Core\CompositionStudio::HERO_DEFAULTS);$legacyResponse=installRequest('/admin/ai-builder',$legacyHero+['action'=>'preview_guided']);checkInstall($legacyResponse['status']===200&&str_contains(json_decode($legacyResponse['body'],true)['html']??'','data-hero-layout="split"'),'Las composiciones anteriores conservan la portada a los lados');
foreach(array_keys(App\Core\CompositionStudio::HERO_OPTIONS) as $key){$candidate=$form;$candidate[$key]='unsupported-value';checkInstall(installRequest('/admin/ai-builder',$candidate+['action'=>'preview_guided'])['status']===422,'Controles de portada limitados al catálogo: '.$key);}
$invalidVisual=$form;$invalidVisual['block_rows'][0]['layout']='unsupported-layout';
checkInstall(installRequest('/admin/ai-builder',$invalidVisual+['action'=>'preview_guided'])['status']===422,'Rechazo de controles visuales fuera del catálogo');
checkInstall(installRequest('/admin/ai-builder',$form+['action'=>'save_guided'])['status']===302,'Guardado nativo');
$setting=static function(string $key)use($db){$q=$db->prepare('SELECT setting_value FROM settings WHERE setting_key=?');$q->execute([$key]);return $q->fetchColumn();};
checkInstall($setting('use_ai_frontend')!=='1','Borrador sin publicación');
$saved=json_decode($setting('builder_draft_spec'),true);checkInstall($saved['block_rows'][0]['cells'][3]['title']==='Columna oculta conservada','Conservación de columna');
foreach(array_keys(App\Core\CompositionStudio::HERO_OPTIONS) as $key)checkInstall($saved[$key]===$design[$key],'El borrador conserva el control de portada: '.$key);
checkInstall($saved['buttons']===$design['buttons'],'El borrador conserva textos y destinos de los botones');
checkInstall($saved['hero_buttons']===$design['hero_buttons']&&$saved['block_rows'][0]['buttons']===$row['buttons'],'Los grupos de botones conservan sus enlaces y estilos');
$screen=installRequest('/admin/ai-builder?mode=blocks');preg_match('/name="revision" value="([a-f0-9]{64})"/',$screen['body'],$revision);$form['revision']=$revision[1];$form['csrf_token']=installCsrf($screen);
checkInstall(installRequest('/admin/ai-builder',$form+['action'=>'publish_guided','current_password'=>$password])['status']===302,'Publicación protegida');
$home=installRequest('/');checkInstall(str_contains($home['body'],'Bloques nativos de prueba')&&str_contains($home['body'],'data-header-sticky="1"'),'Portada publicada');
checkInstall((int)$db->query('SELECT COUNT(*) FROM goldensite_pages')->fetchColumn()===0,'Sin páginas duplicadas');
$pages=installRequest('/admin/pages');checkInstall(str_contains($pages['body'],'block-row-1'),'Fila reflejada en Páginas');
$themes=installRequest('/admin/themes');checkInstall(str_contains($themes['body'],'name="layout_mode"'),'Tema conserva composición');
$themeId='goldensite-orbita';checkInstall(installRequest('/admin/themes',['csrf_token'=>installCsrf($themes),'theme_folder'=>$themeId,'layout_mode'=>'composition'])['status']===302,'Cambio de tema');
$home=installRequest('/');checkInstall(str_contains($home['body'],'Bloques nativos de prueba')&&str_contains($home['body'],'--gs-accent:#e95420'),'Tema y contenido vinculados');
checkInstall(installRequest('/admin/ai-builder',$form+['action'=>'autosave_guided'])['status']===409,'Conflicto conserva nuevo tema');

// Persist and recover the same native composition in each disposable edition.
$freshForm=static function(array $data): array {
    $page=installRequest('/admin/ai-builder?mode=blocks');
    checkInstall($page['status']===200,'Se vuelve a abrir el editor de bloques');
    preg_match('/name="revision" value="([a-f0-9]{64})"/',$page['body'],$match);
    checkInstall(isset($match[1]),'El formulario recargado incluye su revisión');
    return array_replace($data,['csrf_token'=>installCsrf($page),'revision'=>$match[1],'editor_mode'=>'blocks']);
};
$publicBefore=[$setting('custom_ai_frontend'),$setting('builder_published_spec'),$setting('use_ai_frontend')];
$historyBefore=(int)$db->query('SELECT COUNT(*) FROM goldensite_builder_versions')->fetchColumn();
$restoreVersion=$db->query('SELECT id,html_code,composition_json FROM goldensite_builder_versions ORDER BY id DESC LIMIT 1')->fetch();
checkInstall(is_array($restoreVersion)&&!empty($restoreVersion['composition_json']),'Existe una versión recuperable con composición');
if(!is_dir($fixture.'/public/uploads'))mkdir($fixture.'/public/uploads',0700,true);
file_put_contents($fixture.'/public/uploads/studio-draft-test.png',base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jv8sAAAAASUVORK5CYII='));
$draft=$design;$draft['block_rows'][0]['title']='Borrador privado después del arrastre';
$draft['block_rows'][0]['columns']='2';
$draft['block_rows'][0]['cells'][1]=['title'=>'Segunda columna conservada','text'=>"Párrafo con acentos y salto\nSegunda línea.",'image'=>'/uploads/studio-draft-test.png','alt'=>'Imagen de prueba del borrador','cta'=>'Ver servicios','url'=>'/servicios'];
[$draft['block_rows'][0]['cells'][0],$draft['block_rows'][0]['cells'][1]]=[$draft['block_rows'][0]['cells'][1],$draft['block_rows'][0]['cells'][0]];
$extra=App\Core\StudioBlocks::defaults();$extra['title']='Otra fila privada';$extra['cells'][0]['title']='Contenido entre filas';
$draft['block_rows'][]=$extra;
$draftForm=$freshForm($draft);
$savedResponse=installRequest('/admin/ai-builder',$draftForm+['action'=>'save_guided']);
checkInstall($savedResponse['status']===302&&str_contains($savedResponse['headers'],'mode=blocks'),'Guardar regresa al mismo editor');
$stored=json_decode($setting('builder_draft_spec'),true);
checkInstall($stored['block_rows']===$draft['block_rows'],'Guardado conserva filas, columnas ocultas y los seis campos intercambiados');
checkInstall(hash_equals($stored['html_sha256'],hash('sha256',$setting('builder_draft_html'))),'La composición guardada coincide con su documento');
$reopened=installRequest('/admin/ai-builder?mode=blocks');
$reopenedBody=html_entity_decode($reopened['body'],ENT_QUOTES|ENT_HTML5,'UTF-8');
checkInstall(str_contains($reopenedBody,'Borrador privado después del arrastre')&&str_contains($reopenedBody,'Segunda columna conservada')&&str_contains($reopenedBody,'studio-draft-test.png'),'Recargar recupera texto e imagen en el editor');
$editorDom=new DOMDocument();@$editorDom->loadHTML($reopened['body']);$editorPath=new DOMXPath($editorDom);
foreach($draft['block_rows'] as $rowIndex=>$draftRow)foreach($draftRow['cells'] as $cellIndex=>$draftCell)foreach($draftCell as $key=>$value){
    $field=$editorPath->query('//*[@name="block_rows['.$rowIndex.'][cells]['.$cellIndex.']['.$key.']"]')->item(0);
    $selected=$field?->nodeName==='select'?($editorPath->query('option[@selected]',$field)->item(0)??$editorPath->query('option',$field)->item(0)):null;
    $actual=$field?->nodeName==='textarea'?$field->textContent:($field?->nodeName==='select'?$selected?->getAttribute('value'):$field?->getAttribute('value'));
    checkInstall($actual===$value,'El control recargado conserva '.$rowIndex.'/'.$cellIndex.'/'.$key);
}
checkInstall([$setting('custom_ai_frontend'),$setting('builder_published_spec'),$setting('use_ai_frontend')]===$publicBefore,'Guardar no cambia el documento publicado ni su estado');
checkInstall((int)$db->query('SELECT COUNT(*) FROM goldensite_builder_versions')->fetchColumn()===$historyBefore,'Guardar borrador no crea versiones publicadas');
$staleForm=$freshForm($draft);
$draft['block_rows'][1]['cells'][0]['text']='Cambio confirmado por autoguardado';
$autoForm=$freshForm($draft);
$auto=installRequest('/admin/ai-builder',$autoForm+['action'=>'autosave_guided']);$ack=json_decode($auto['body'],true);
checkInstall($auto['status']===200&&preg_match('/^[a-f0-9]{64}$/D',$ack['revision']??'')===1,'El autoguardado confirma su revisión');
$afterAuto=$freshForm($draft);
checkInstall($afterAuto['revision']===$ack['revision'],'La confirmación de autoguardado coincide con la lectura posterior');
checkInstall(json_decode($setting('builder_draft_spec'),true)['block_rows']===$draft['block_rows'],'El autoguardado conserva la composición completa');
checkInstall(installRequest('/admin/ai-builder',$staleForm+['action'=>'autosave_guided'])['status']===409,'Una pestaña anterior no sobrescribe el autoguardado');
$recover=$freshForm([])+['action'=>'restore_version','version_id'=>$restoreVersion['id']];
$draftBeforeRecovery=[$setting('builder_draft_html'),$setting('builder_draft_spec')];
checkInstall(installRequest('/admin/ai-builder',array_replace($recover,['csrf_token'=>'invalid','current_password'=>$password]))['status']===403,'Recuperación exige CSRF');
checkInstall(installRequest('/admin/ai-builder',$recover)['status']===422,'Recuperación exige contraseña actual');
checkInstall(installRequest('/admin/ai-builder',array_replace($recover,['version_id'=>2147483647,'current_password'=>$password]))['status']===422,'Versión inexistente no se recupera');
checkInstall([$setting('builder_draft_html'),$setting('builder_draft_spec')]===$draftBeforeRecovery,'Recuperaciones rechazadas conservan el borrador');
checkInstall(installRequest('/admin/ai-builder',$recover+['current_password'=>$password])['status']===302,'Se recupera una versión como borrador');
checkInstall($setting('builder_draft_html')===$restoreVersion['html_code']&&$setting('builder_draft_spec')===$restoreVersion['composition_json'],'Recuperación exacta de documento y composición');
$recovered=json_decode($restoreVersion['composition_json'],true);
$recoverScreen=installRequest('/admin/ai-builder?mode=blocks');
checkInstall(str_contains($recoverScreen['body'],$recovered['block_rows'][0]['title'])&&!str_contains($recoverScreen['body'],'Borrador privado después del arrastre'),'La versión recuperada se abre en el editor visual');
checkInstall([$setting('custom_ai_frontend'),$setting('builder_published_spec'),$setting('use_ai_frontend')]===$publicBefore,'Recuperar no altera la portada publicada');
checkInstall((int)$db->query('SELECT COUNT(*) FROM goldensite_builder_versions')->fetchColumn()===$historyBefore,'Recuperar no duplica el historial');
checkInstall((int)$db->query('SELECT COUNT(*) FROM goldensite_pages')->fetchColumn()===0,'Guardar y recuperar no duplican páginas');
checkInstall(installRequest('/admin/ai-builder',$afterAuto+['action'=>'autosave_guided'])['status']===409,'La recuperación invalida escrituras pendientes de la versión anterior');
$screen=installRequest('/admin/ai-builder?mode=blocks');preg_match('/name="revision" value="([a-f0-9]{64})"/',$screen['body'],$revision);$form['revision']=$revision[1];$form['csrf_token']=installCsrf($screen);$form['block_rows'][0]['effect']='unsafe';
checkInstall(installRequest('/admin/ai-builder',$form+['action'=>'preview_guided'])['status']===422,'Efecto inválido rechazado');

// New button controls share the existing validator and never accept arbitrary slots or protocols.
$buttonForm=$freshForm($design);
foreach([['unknown'=>['text'=>'Unknown']],['header'=>['text'=>['invalid']]],['header'=>['url'=>'http://insecure.example/']]] as $badButtons){$invalid=$buttonForm;$invalid['buttons']=$badButtons;checkInstall(installRequest('/admin/ai-builder',$invalid+['action'=>'preview_guided'])['status']===422,'Botón fuera del catálogo o destino inseguro rechazado');}
$document=json_decode(installRequest('/admin/ai-builder',$buttonForm+['action'=>'preview_guided'])['body'],true)['html']??'';
checkInstall(str_contains($document,'href="/page/proyectos">Ver nuestro trabajo')&&str_contains($document,'Hablemos de tu proyecto'),'El encabezado y el botón principal se editan por separado');
$contactDesign=App\Core\CompositionStudio::guided($design);$contactHtml=App\Core\CompositionStudio::sectionContent($contactDesign,'contact',true);checkInstall(str_contains($contactHtml,'href="/contacto">Escríbenos'),'El botón de contacto admite texto y destino propios');
$projectDesign=$contactDesign;$projectDesign['projects'][0]=['title'=>'Proyecto propio','text'=>'Presentación','image'=>'','image_alt'=>'','url'=>'/proyecto','cta'=>'Ver el resultado'];
checkInstall(str_contains(App\Core\CompositionStudio::sectionContent($projectDesign,'projects',true),'Ver el resultado'),'El enlace de cada proyecto tiene texto editable');

// Exercise the existing protected uploader, replace the selected asset, then remove its reference.
$uploads=[];
foreach([40,180] as $tone){$file=$fixture.'/storage/studio-replacement-'.$tone.'.png';$image=imagecreatetruecolor(12,12);imagefill($image,0,0,imagecolorallocate($image,$tone,80,140));imagepng($image,$file);imagedestroy($image);$response=installRequest('/admin/ai-builder',['csrf_token'=>$buttonForm['csrf_token'],'action'=>'upload_image','studio_image'=>new CURLFile($file,'image/png','studio-image.png')],[],true);$uploaded=json_decode($response['body'],true)['url']??'';checkInstall($response['status']===200&&is_file($fixture.'/public'.$uploaded),'La imagen utiliza la carga protegida existente');$uploads[]=$uploaded;}
$firstHash=hash_file('sha256',$fixture.'/public'.$uploads[0]);
foreach([$uploads[0],$uploads[1],''] as $selected){$imageForm=$buttonForm;$imageForm['image']=$selected;$imageForm['image_alt']=$selected===''?'':'Imagen elegida';$response=installRequest('/admin/ai-builder',$imageForm+['action'=>'preview_guided']);$html=json_decode($response['body'],true)['html']??'';checkInstall($response['status']===200&&($selected===''?!str_contains($html,$uploads[1]):str_contains($html,'src="'.$selected.'"')),'La portada permite seleccionar, sustituir y quitar la imagen');}
checkInstall(hash_file('sha256',$fixture.'/public'.$uploads[0])===$firstHash,'Sustituir una imagen no modifica ni borra el archivo anterior');
echo "OK: $checks comprobaciones de Estudio por bloques en $edition.\n";
