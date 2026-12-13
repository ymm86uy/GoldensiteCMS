<?php
use App\Security\WafAccess;

$initialChecks=$checks;
$match=static fn(array $ids,bool $mode=true): array=>WafAccess::permanentRules($ids,$mode);
checkInstall($match(['NX-110'])===['NX-110'] && $match(['NX-500'])===['NX-500']
    && $match(['NX-300','NX-130','NX-400'])===[] && $match(['NX-200','NX-210'],false)===[],
    'La política de bloqueo persistente no distingue ataques de límites operativos.');
checkInstall(WafAccess::address('::ffff:8.8.4.4')==='8.8.4.4'
    && !WafAccess::allowedToAutoban('127.0.0.1',false)
    && !WafAccess::allowedToAutoban('8.8.4.4',true)
    && WafAccess::allowedToAutoban('8.8.4.4',false),'Las exclusiones o la normalización de IP no funcionan.');

foreach ($config as $key=>$value) putenv(strtoupper($key).'='.$value);
$accessDb=App\Core\Database::getInstance();
$ip='8.8.4.4';
$id=bin2hex(random_bytes(16));
checkInstall(WafAccess::addAutomatic($accessDb,$ip,['NX-110'],$id)
    && WafAccess::blocked($accessDb,$ip,$ip),'El bloqueo automático no se aplica a peticiones posteriores.');
$row=$accessDb->fetch('SELECT reason,expires_at,username FROM goldensite_waf_blacklist WHERE ip_address=?',[$ip]);
checkInstall($row['expires_at']===null && $row['username']===WafAccess::AUTOMATIC
    && str_contains($row['reason'],$id),'Falta el motivo, la referencia o la duración permanente.');
WafAccess::addAutomatic($accessDb,$ip,['NX-500'],bin2hex(random_bytes(16)));
checkInstall($accessDb->fetch('SELECT reason FROM goldensite_waf_blacklist WHERE ip_address=?',[$ip])['reason']===$row['reason'],
    'Una segunda solicitud cambió el motivo original.');

$login=installRequest('/login');
checkInstall(installRequest('/login',['csrf_token'=>installCsrf($login),'email'=>'owner@example.test','password'=>$password])['status']===302,'No se pudo autenticar el administrador de prueba.');
$waf=installRequest('/admin/waf');
checkInstall(str_contains($waf['body'],'CLAMAV ACTIVO') && str_contains($waf['body'],'ClamAV fixture/12345/'), 'El panel no muestra motor y firmas.');
$token=installCsrf($waf);
checkInstall(installRequest('/admin/waf',['csrf_token'=>$token,'action'=>'unban_ip','ip_to_unban'=>$ip])['status']===302
    && !WafAccess::blocked($accessDb,$ip,$ip),'No se retiró el bloqueo automático desde el panel.');

$path=$fixture.'/storage/scan-fixture.txt';
$upload=static function (string $value) use ($path,$token): array {
    file_put_contents($path,$value);
    return installRequest('/admin/waf',['csrf_token'=>$token,'action'=>'scan_file',
        'file_to_scan'=>new CURLFile($path,'text/plain','fixture.txt')],[],true);
};
checkInstall($upload('Contenido inocuo de prueba')['status']===200,'Una carga limpia no llegó al controlador.');
$blocked=$upload('FIXTURE_REJECT');
checkInstall($blocked['status']===403 && str_contains($blocked['body'],'antivirus rechazó')
    && (int)$db->query("SELECT COUNT(*) FROM goldensite_waf_logs WHERE rule_ids='NX-500'")->fetchColumn()===1,'La detección no bloqueó ni registró la carga.');
$pages=installRequest('/admin/pages/home');
file_put_contents($path,'FIXTURE_REJECT');
$blocked=installRequest('/admin/pages/home',['csrf_token'=>installCsrf($pages),'home_image'=>new CURLFile($path,'text/plain','fixture.txt')],[],true);
checkInstall($blocked['status']===403 && str_contains($blocked['body'],'antivirus rechazó')
    && $db->query("SELECT setting_value FROM settings WHERE setting_key='theme_homepage'")->fetchColumn()===false,
    'El editor de portada no comparte el filtro de cargas.');
checkInstall($upload('FIXTURE_ERROR')['status']===503 && installRequest('/')['status']===200,'Un error del motor debe bloquear únicamente la carga.');
checkInstall((int)$db->query('SELECT COUNT(*) FROM goldensite_quarantine')->fetchColumn()===0 && !is_dir($fixture.'/storage/quarantine'),'La inspección guardó una copia de una carga.');
echo 'WAF y antivirus: '.($checks-$initialChecks)." comprobaciones.\n";
