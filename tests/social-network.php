<?php
checkInstall(installRequest('/social')['status']===404,'La red social empieza desactivada.');
$socialCookie=$cookie;
$socialCsrf=installCsrf(installRequest('/admin/plugins'));
$socialToggle=['csrf_token'=>$socialCsrf,'action_toggle_module'=>1,'module_id'=>'social-network'];
checkInstall(installRequest('/admin/plugins',$socialToggle+['toggle_state'=>1])['status']===200,'No se activó la red.');
checkInstall(str_contains(installRequest('/social')['body'],'Mapa de frecuencias'),'La página social no se muestra.');
$cookie=$fixture.'/storage/social-guest.cookie';
checkInstall(installRequest('/api/social/echoes')['status']===401,'El visitante puede leer la API.');
$cookie=$socialCookie;
$api='/api/social/echoes';
checkInstall(installRequest($api,['title'=>'Eco','body'=>'Sin autorización'])['status']===403,'Falta CSRF.');
checkInstall(installRequest($api,['csrf_token'=>$socialCsrf,'title'=>'Eco','body'=>'Origen ajeno'],['Origin: https://other.example.test'])['status']===403,'Se aceptó un origen ajeno.');
$echo=installRequest($api,['csrf_token'=>$socialCsrf,'title'=>'Eco de bienvenida','body'=>'Primera conversación.','region'=>'UY']);
$id=json_decode($echo['body'],true)['id']??0;
checkInstall($echo['status']===201&&$id,'El eco no se guardó.');
checkInstall(str_contains(installRequest($api)['body'],'Eco de bienvenida'),'El eco no aparece en la lista.');
checkInstall(installRequest("$api/$id/waves",['csrf_token'=>$socialCsrf,'body'=>'Primera onda'])['status']===200
    && str_contains(installRequest("$api/$id/waves")['body'],'Primera onda'),'No se guardó la onda.');
checkInstall(installRequest('/api/social/presence',['csrf_token'=>$socialCsrf,'region'=>'UY'])['status']===200,'No se guardó la presencia.');
$map=static fn(): array => json_decode(installRequest('/api/social/frequencies')['body'],true);
$countryEcho=$map();
checkInstall($countryEcho['regions']===[],'El mapa revela una presencia individual.');
checkInstall(count($countryEcho['echoes'])===1 && $countryEcho['echoes'][0]['region']==='UY'
    && $countryEcho['echoes'][0]['point']===null,'El eco por país debe aparecer sin zona.');
$publish=['csrf_token'=>$socialCsrf,'title'=>'Eco privado','body'=>'Ecos de prueba'];
$private=installRequest($api,$publish+['location_mode'=>'none','region'=>'UY','zone_row'=>618,'zone_col'=>1140]);
$privateId=json_decode($private['body'],true)['id']??0;
checkInstall($private['status']===201 && count($map()['echoes'])===1
    && json_decode(installRequest("$api/$privateId")['body'],true)['echo']['region']===null,'El modo sin ubicación filtró datos al mapa.');
checkInstall(installRequest($api,$publish+['location_mode'=>'approximate','region'=>'UY','zone_row'=>618,'zone_col'=>3999])['status']===422,'Se aceptó una celda inválida.');
$png=$fixture.'/storage/social-fixture.png';
$image=imagecreatetruecolor(16,16);
imagepng($image,$png);
$wav=$fixture.'/storage/social-fixture.wav';
$samples=str_repeat("\0",1600);
file_put_contents($wav,'RIFF'.pack('V',36+strlen($samples)).'WAVEfmt '.pack('VvvVVvv',16,1,1,8000,16000,2,16).'data'.pack('V',strlen($samples)).$samples);
$located=installRequest($api,$publish+['location_mode'=>'approximate','region'=>'UY','zone_row'=>618,'zone_col'=>1140,
    'image'=>new CURLFile($png,'image/png'),'audio'=>new CURLFile($wav,'audio/wav'),'image_alt'=>'Imagen de prueba'],[],true);
$locatedId=json_decode($located['body'],true)['id']??0;
checkInstall($located['status']===201 && $locatedId,'No se publicó el eco con zona, audio e imagen.');
$marker=$map()['echoes'][0];
checkInstall($marker['id']===$locatedId && is_array($marker['point']) && !isset($marker['zone_row'],$marker['zone_col'])
    && (int)$marker['image']===1 && (int)$marker['audio']===1,'La burbuja aproximada o sus medios son incorrectos.');
$media=installRequest("$api/$locatedId/image");
checkInstall($media['status']===200 && str_contains($media['headers'],'image/webp') && substr($media['body'],8,4)==='WEBP'
    && installRequest("$api/$locatedId/audio")['status']===200,'El eco no sirve sus medios.');
$db->prepare('UPDATE goldensite_social_echoes SET user_id=NULL WHERE id=?')->execute([$locatedId]);
checkInstall(installRequest("$api/$locatedId/location",['csrf_token'=>$socialCsrf,'location_mode'=>'none'])['status']===404,'Otra cuenta puede retirar la ubicación.');
$db->prepare('UPDATE goldensite_social_echoes SET user_id=? WHERE id=?')->execute([(int)$admin[0]['id'],$locatedId]);
checkInstall(installRequest("$api/$locatedId/location",['csrf_token'=>$socialCsrf,'location_mode'=>'country'])['status']===200
    && $map()['echoes'][0]['point']===null,'No se retiró la zona aproximada.');
checkInstall(installRequest("$api/$locatedId/location",['csrf_token'=>$socialCsrf,'location_mode'=>'none'])['status']===200
    && count($map()['echoes'])===1,'No se retiró el eco del mapa.');
$cookie=$fixture.'/storage/social-guest.cookie';
checkInstall(installRequest("$api/$locatedId/image")['status']===401,'El visitante puede abrir imágenes privadas.');
$cookie=$socialCookie;
checkInstall(installRequest('/admin/social-network',['csrf_token'=>$socialCsrf,'action'=>'hide','id'=>$locatedId])['status']===200
    && installRequest("$api/$locatedId/image")['status']===404 && installRequest("$api/$locatedId/audio")['status']===404,'Se sirven medios de un eco moderado.');
checkInstall(installRequest('/admin/social-network',['csrf_token'=>$socialCsrf,'action'=>'hide','id'=>$id])['status']===200
    && installRequest("$api/$id/waves")['status']===404 && $map()['echoes']===[],'La moderación no ocultó el contenido.');
checkInstall(installRequest('/admin/social-network',['csrf_token'=>$socialCsrf,'action'=>'restore','id'=>$id])['status']===200
    && installRequest("$api/$id/waves")['status']===200,'La moderación no restauró el contenido.');
checkInstall(installRequest('/admin/plugins',$socialToggle+['toggle_state'=>0])['status']===200
    && installRequest($api)['status']===404,'La API sigue disponible tras desactivar.');
checkInstall(installRequest('/admin/plugins',$socialToggle+['toggle_state'=>1])['status']===200
    && str_contains(installRequest($api)['body'],'Eco de bienvenida'),'Reactivar la red perdió los ecos.');
installRequest('/admin/plugins',$socialToggle+['toggle_state'=>0]);
