<?php
$initialChecks=$checks;
$ownerEdition=trim(file_get_contents($fixture.'/release-edition.txt'))==='owner';
$keyOptions=['private_key_type'=>OPENSSL_KEYTYPE_EC,'curve_name'=>'prime256v1'];
$openSslConfig=dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
if (is_file($openSslConfig)) $keyOptions['config']=$openSslConfig;
$key=openssl_pkey_new($keyOptions);
if (!$key || !openssl_pkey_export($key,$private,null,$keyOptions)) {
    throw new RuntimeException('No se pudo generar la clave temporal de prueba.');
}
file_put_contents($fixture.'/config/license-public.pem',openssl_pkey_get_details($key)['key']);
$policy=$fixture.'/config/catalog-policy.nfx';
if (is_file($policy)) {
    $parts=explode('.',trim(file_get_contents($policy)));
    $claims=json_decode(base64_decode(strtr($parts[1],'-_','+/')),true,16,JSON_THROW_ON_ERROR);
    file_put_contents($policy,App\Core\LicenseCode::sign($claims,$private,'NFXC1'));
}
$ownerPassword=bin2hex(random_bytes(16));
if ($ownerEdition) {
    if (!is_dir($fixture.'/storage/owner')) mkdir($fixture.'/storage/owner',0700);
    file_put_contents($fixture.'/storage/owner/security.json',json_encode([
        'user_id'=>(int)$admin[0]['id'],'password_hash'=>password_hash($ownerPassword,PASSWORD_DEFAULT),
    ],JSON_THROW_ON_ERROR));
}
$login=installRequest('/login');
checkInstall(installRequest('/login',['csrf_token'=>installCsrf($login),'email'=>'owner@example.test','password'=>$password])['status']===302,'No se pudo iniciar sesión para probar extensiones.');
$catalog=installRequest('/admin/plugins');
checkInstall(str_contains($catalog['body'],'Canal oficial de extensiones'),'El canal no figura en módulos.');
checkInstall(str_contains($catalog['body'],'href="https://goldensitecms.com/extension-catalog/"'),'Falta el enlace visible al catálogo en el panel.');
checkInstall(installRequest('/extension-catalog/')['status']===($ownerEdition?200:404),'La portada del catálogo no respeta la edición.');
$token=installCsrf($catalog);
$module=['id'=>'addon-qa','name'=>'Goldensite Extensión QA','description'=>'Prueba aislada','version'=>'2.0.0','min_core'=>'1.0.21','api'=>1,'pro'=>false,'admin'=>true];
$assetRoute='/extensions/addon-qa/assets/style.css';
if (version_compare(trim(file_get_contents($fixture.'/release-version.txt')),'1.0.22','>=')) {
    $module['min_core']='1.0.22';
    $module['assets']=['style.css'];
}
$make=static function (array $manifest,string $name,?array $schema=null) use ($fixture,$private): array {
    $path=$fixture.'/storage/'.$name.'.zip';
    $zip=new ZipArchive();
    $zip->open($path,ZipArchive::CREATE|ZipArchive::EXCL);
    $zip->addFromString('module.json',json_encode($manifest,JSON_THROW_ON_ERROR));
    $html='<h1>Contenido de la extensión QA</h1><p>Versión '.$manifest['version'].'</p>';
    $zip->addFromString('main.php','<?php return static fn (): string => '.var_export($html,true).';');
    $zip->addFromString('admin.php','<?php return static fn (): string => "<h1>Administración de la extensión QA</h1>";');
    if ($manifest['assets']??[]) $zip->addFromString('style.css','.qa-extension { display: block; }');
    if ($schema!==null) $zip->addFromString('schema.json',json_encode($schema,JSON_THROW_ON_ERROR));
    $zip->close();
    $hash=hash_file('sha256',$path);
    $signature=App\Core\LicenseCode::sign(['v'=>1,'sha256'=>$hash,'module'=>$manifest],$private,'NFXP1');
    return [$path,$signature,$hash];
};
[$path,$code,$hash]=$make($module,'extension-qa');
$publish=static fn(string $path,string $code,string $token): array=>installRequest('/admin/plugins',[
    'extension_action'=>'publish','extension_signature'=>$code,'current_password'=>$password,'csrf_token'=>$token,
    'extension_zip'=>new CURLFile($path,'application/zip'),
],[],true);
$registry=static fn()=>$db->query("SELECT setting_value FROM settings WHERE setting_key='extension_packages_v1'")->fetchColumn();
checkInstall($publish($path,$code,$token)['status']===303 && $registry()===false,'Una sesión sin desbloqueo pudo publicar.');
if ($ownerEdition) {
    $unlock=installRequest('/admin/owner',['action'=>'unlock','owner_password'=>$ownerPassword,'csrf_token'=>$token]);
    checkInstall($unlock['status']===200,'La sesión Owner de la prueba no se desbloqueó.');
    $token=installCsrf($unlock);
    $broken=substr($code,0,-5).'AAAAA';
    checkInstall($publish($path,$broken,$token)['status']===303 && $registry()===false,'Se publicó una firma modificada.');
    $published=$publish($path,$code,$token);
    checkInstall($published['status']===303 && $registry()!==false,'Owner no publicó el paquete firmado.');
    $cookieAdmin=$cookie;
    $cookie=$fixture.'/storage/extension-visitor.cookie';
    $feed=installRequest('/extension-catalog/index.json');
    $publicCatalog=installRequest('/extension-catalog/');
    checkInstall($publicCatalog['status']===200
        && str_contains(html_entity_decode($publicCatalog['body'],ENT_QUOTES|ENT_HTML5,'UTF-8'),'Goldensite Extensión QA')
        && str_contains($publicCatalog['body'],'/extension-catalog/package/'.$hash),'La portada omite la extensión publicada o su descarga.');
    $download=installRequest('/extension-catalog/package/'.$hash);
    checkInstall($feed['status']===200 && json_decode($feed['body'],true)===[$code]
        && $download['status']===200 && hash('sha256',$download['body'])===$hash,'El canal no entrega el aviso y ZIP exactos a los clientes.');
    checkInstall(installRequest('/admin/plugins/addon-qa')['status']===302,'El visitante pudo entrar a la administración de la extensión.');
    $cookie=$cookieAdmin;
    [$older,$olderCode]=$make(array_replace($module,['version'=>'1.0.0']),'extension-anterior');
    $publish($older,$olderCode,$token);
    checkInstall(json_decode($registry(),true)['addon-qa']['module']['version']==='2.0.0','El canal aceptó una regresión de versión.');
} else {
    checkInstall(installRequest('/extension-catalog/index.json')['status']===404,'Comercial publica el catálogo de Owner.');
    checkInstall(!is_file($fixture.'/tools/sign-extension.php'),'Comercial incluye la herramienta de firma Owner.');
    $runner=$fixture.'/storage/verify-extension.php';
    file_put_contents($runner,<<<'PHP'
<?php
require dirname(__DIR__).'/vendor/autoload.php';
App\Core\Environment::load(dirname(__DIR__).'/.env');
$offer=App\Core\ExtensionPackages::parseOffers(json_encode([file_get_contents($argv[1].'.signature.txt')]));
$code=$offer['addon-qa']['code'];
if (App\Core\ExtensionPackages::install($argv[1],$code,false)!=='addon-qa') exit(1);
PHP);
    file_put_contents($path.'.signature.txt',$code);
    $install=proc_open([PHP_BINARY,$runner,$path],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$fixture,$environment,['bypass_shell'=>true]);
    fclose($pipes[0]); $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    checkInstall(proc_close($install)===0 && $registry()!==false,'Comercial no pudo verificar e instalar el aviso recibido: '.$err);
}
$catalog=installRequest('/admin/plugins');
checkInstall(str_contains(html_entity_decode($catalog['body'],ENT_QUOTES|ENT_HTML5,'UTF-8'),'Goldensite Extensión QA'),'La extensión instalada no aparece en el catálogo.');
checkInstall(installRequest('/extensions/addon-qa')['status']===404,'La extensión se ejecuta antes de activarse.');
if ($module['assets']??[]) checkInstall(installRequest($assetRoute)['status']===404,'Se entregó un recurso antes de activar la extensión.');
$token=installCsrf($catalog);
checkInstall(installRequest('/admin/plugins',['csrf_token'=>$token,'action_toggle_module'=>'1','toggle_state'=>'1','module_id'=>'addon-qa'])['status']===200,'No se pudo activar una extensión gratuita.');
checkInstall(str_contains(installRequest('/extensions/addon-qa')['body'],'Contenido de la extensión QA')
    && str_contains(installRequest('/admin/plugins/addon-qa')['body'],'Administraci'),'El punto de entrada no se ejecuta en la ruta prevista.');
if ($module['assets']??[]) {
    $asset=installRequest($assetRoute);
    checkInstall($asset['status']===200 && $asset['body']==='.qa-extension { display: block; }' && stripos($asset['headers'],'text/css')!==false,'No se entregó el recurso firmado.');
    file_put_contents($fixture.'/storage/extension-packages/'.$hash.'/style.css','/* alterado */');
    checkInstall(installRequest($assetRoute)['status']===404,'Se entregó un recurso modificado.');
}
file_put_contents($fixture.'/storage/extension-packages/'.$hash.'/main.php','<?php return static fn () => "alterado";');
checkInstall(installRequest('/extensions/addon-qa')['status']===404,'Se ejecuta código modificado después de la verificación.');
if (version_compare(trim(file_get_contents($fixture.'/release-version.txt')),'1.0.23','>=')) {
    require __DIR__.'/extension-schema.php';
}
echo 'Canal de extensiones: '.($checks-$initialChecks)." comprobaciones.\n";
