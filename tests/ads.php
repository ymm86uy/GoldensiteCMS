<?php
installRequest('/login',['csrf_token'=>installCsrf(installRequest('/login')),'email'=>'owner@example.test','password'=>$password]);
$adsToken = installCsrf(installRequest('/admin/settings'));
$ad = ['csrf_token'=>$adsToken,'action'=>'save','title'=>'Patrocinio de prueba','sponsor'=>'Tienda de prueba','destination'=>'https://example.com/oferta','placement'=>'top','page'=>'/','priority'=>'10','enabled'=>'1'];
checkInstall(installRequest('/admin/plugins',['csrf_token'=>$adsToken,'action_toggle_module'=>'1','module_id'=>'ads','toggle_state'=>'1'])['status']===200,'No se pudo activar ADS.');
checkInstall(installRequest('/admin/ads',$ad)['status']===303,'No se guardó la campaña de ADS.');
checkInstall(installRequest('/admin/ads',array_replace($ad,['title'=>'Anuncio futuro','starts'=>'2099-01-01T10:00','priority'=>'99']))['status']===303,'No se programó la campaña futura.');
installRequest('/logout',['csrf_token'=>$adsToken]);
$adPage = installRequest('/');
checkInstall(str_contains($adPage['body'],'Patrocinio de prueba') && !str_contains($adPage['body'],'Anuncio futuro') && str_contains($adPage['body'],'rel="sponsored nofollow noreferrer"') && str_contains($adPage['headers'],'no-store'),'La publicidad pública incumple el horario, los atributos o el caché privado.');
checkInstall(!str_contains(installRequest('/contacto')['body'],'Patrocinio de prueba'),'La publicidad se muestra fuera de la página asignada.');
if (str_contains($adPage['body'],'/ads/visit/')) {
    checkInstall(preg_match('~href="(/ads/visit/[^"]+)"~',$adPage['body'],$adMatch)===1,'Falta la ruta de clic firmada.');
    $adClickPath=html_entity_decode($adMatch[1],ENT_QUOTES|ENT_HTML5,'UTF-8');
    $clicked=installRequest($adClickPath);
    checkInstall($clicked['status']===302 && str_contains($clicked['headers'],'Location: https://example.com/oferta') && (int)$db->query("SELECT clicks FROM goldensite_ads_clicks WHERE page_path='/'")->fetchColumn()===1,'El clic no se cuenta o no abre el patrocinador.');
    checkInstall(installRequest(str_replace('page=%2F','page=%2Fcontacto',$adClickPath))['status']===404,'Se aceptó cambiar la página de un clic firmado.');
}
$vipEmail = 'ads-vip@example.test';
$db->prepare("INSERT INTO users (username,email,password,role,role_id,status) VALUES ('ads_vip',?,?,'user',2,'active')")->execute([$vipEmail,password_hash($password,PASSWORD_DEFAULT)]);
$vipId = (int)$db->lastInsertId();
$vipLogin = installRequest('/login',['csrf_token'=>installCsrf(installRequest('/login')),'email'=>$vipEmail,'password'=>$password]);
checkInstall($vipLogin['status']===302 && str_contains(installRequest('/')['body'],'Patrocinio de prueba'),'Un usuario registrado normal no recibe la campaña.');
$db->prepare("INSERT INTO goldensite_dating_profiles (user_id,username,email,is_vip,vip_expires_at) VALUES (?,'ads_vip',?,1,DATE_ADD(NOW(),INTERVAL 1 DAY))")->execute([$vipId,$vipEmail]);
checkInstall(!str_contains(installRequest('/')['body'],'data-gs-ad'),'Una sesión VIP recibió publicidad.');
if (isset($adClickPath)) checkInstall(installRequest($adClickPath)['status']===404,'Una sesión VIP pudo registrar un clic.');
$db->prepare('UPDATE goldensite_dating_profiles SET vip_expires_at=DATE_SUB(NOW(), INTERVAL 2 DAY) WHERE user_id=?')->execute([$vipId]);
checkInstall(str_contains(installRequest('/')['body'],'Patrocinio de prueba'),'Un VIP vencido sigue excluido de campañas.');
$csrfResult = installRequest('/account/security');
installRequest('/logout',['csrf_token'=>installCsrf($csrfResult)]);
$db->prepare('DELETE FROM goldensite_dating_profiles WHERE user_id=?')->execute([$vipId]);
$db->prepare('DELETE FROM users WHERE id=?')->execute([$vipId]);
$db->exec("DELETE FROM settings WHERE setting_key='ads_campaigns'");
