<?php
$package=getenv('GOLDENSITE_FORUM_CHANNEL_PACKAGE');
checkInstall(isset($oldTopic,$attachment,$forumOracle) && is_file($package) && is_file($package.'.signature.txt'),'Faltan los datos previos o el paquete firmado.');
checkInstall(installRequest('/login',['csrf_token'=>installCsrf(installRequest('/login')),'email'=>'owner@example.test','password'=>$password])['status']===302,'No se inició sesión para probar Forum.');
$token=installCsrf(installRequest('/admin/plugins'));
$ownerEdition=trim(file_get_contents($fixture.'/release-edition.txt'))==='owner';
$code=trim(file_get_contents($package.'.signature.txt'));
if ($ownerEdition) {
    $ownerPassword=bin2hex(random_bytes(16));
    if (!is_dir($fixture.'/storage/owner')) mkdir($fixture.'/storage/owner',0700);
    file_put_contents($fixture.'/storage/owner/security.json',json_encode(['user_id'=>(int)$admin[0]['id'],'password_hash'=>password_hash($ownerPassword,PASSWORD_DEFAULT)],JSON_THROW_ON_ERROR));
    $unlock=installRequest('/admin/owner',['action'=>'unlock','owner_password'=>$ownerPassword,'csrf_token'=>$token]);
    checkInstall($unlock['status']===200,'La sesión Owner no pudo desbloquearse.');
    $token=installCsrf($unlock);
    $publish=installRequest('/admin/plugins',['csrf_token'=>$token,'current_password'=>$password,'extension_action'=>'publish','extension_signature'=>$code,'extension_zip'=>new CURLFile($package,'application/zip')],[],true);
    checkInstall($publish['status']===303 && json_decode(installRequest('/extension-catalog/index.json')['body'],true)===[$code],'Owner no publicó el paquete firmado.');
} else {
    $script=$fixture.'/storage/install-forum-channel.php';
    file_put_contents($script,<<<'PHP'
<?php
require dirname(__DIR__).'/vendor/autoload.php';
$offers=App\Core\ExtensionPackages::parseOffers(json_encode([trim(file_get_contents($argv[1].'.signature.txt'))]));
App\Core\ExtensionPackages::install($argv[1],$offers['addon-forum']['code'],false);
PHP);
    $process=proc_open([PHP_BINARY,$script,$package],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$fixture,$environment,['bypass_shell'=>true]);
    fclose($pipes[0]); stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    checkInstall(proc_close($process)===0,'Comercial no instaló el paquete firmado: '.$err);
}
$css='/forum/assets/style';
$marker='/* Goldensite Forum 1.0.0 */';
checkInstall(str_contains(installRequest($css)['body'],$marker),'No se usaron los archivos de Forum publicados.');
checkInstall(str_contains(installRequest($oldTopic)['body'],'Respuesta previa al parche'),'Se perdió la respuesta existente.');
checkInstall(installRequest('/forum/file/'.$attachment)['body']===file_get_contents($pdf),'Se perdió el archivo existente.');
$adminCookie=$cookie;
$cookie=$fixture.'/storage/forum-channel-public.cookie';
checkInstall(installRequest('/admin/forum')['status']===302,'La moderación quedó accesible a visitantes.');
$guestToken=installCsrf(installRequest('/login'));
checkInstall(installRequest($oldTopic.'/reply',['csrf_token'=>$guestToken,'body'=>'Sin sesión'])['status']===302,'Una visita no fue enviada al acceso.');
$cookie=$adminCookie;
checkInstall(installRequest('/admin/forum')['status']===200,'El administrador perdió acceso a moderación.');
$hash=hash_file('sha256',$package);
$installedCss=$fixture.'/storage/extension-packages/'.$hash.'/forum/Assets/forum.css';
$clean=file_get_contents($installedCss);
file_put_contents($installedCss,'/* archivo alterado */');
$fallback=installRequest($css);
checkInstall($fallback['status']===200 && !str_contains($fallback['body'],'archivo alterado') && !str_contains($fallback['body'],$marker),'Un archivo alterado no activó el retorno al foro incluido.');
file_put_contents($installedCss,$clean);
$back=installRequest('/admin/plugins',['csrf_token'=>$token,'current_password'=>$password,'extension_action'=>'bundled_forum','extension_current'=>$hash]);
checkInstall($back['status']===303 && !str_contains(installRequest($css)['body'],$marker),'No se pudo seleccionar el Forum incluido.');
if ($ownerEdition) checkInstall(json_decode(installRequest('/extension-catalog/index.json')['body'],true)===[],'Se siguió ofreciendo el paquete después de volver al Forum incluido.');
foreach ($forumOracle as $table=>$rows) checkInstall($db->query('SELECT * FROM goldensite_forum_'.$table.' ORDER BY id')->fetchAll()===$rows,'Cambió el contenido de '.$table.'.');
echo "Forum comprobado en ambas implementaciones, con rutas, datos y adjuntos previos.\n";
