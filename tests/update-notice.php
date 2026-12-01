<?php
// Ephemeral signing identity and isolated database only; never uses issuing keys.
$publicPath=$fixture.'/config/license-public.pem';$originalPublic=file_get_contents($publicPath);
$version=trim(file_get_contents($fixture.'/release-version.txt'));$parts=explode('.',$version);$parts[2]=(string)((int)$parts[2]+1);$next=implode('.',$parts);
$worker=$fixture.'/storage/check-notice.php';
file_put_contents($worker, <<<'PHP'
<?php
require dirname(__DIR__).'/vendor/autoload.php';App\Core\Environment::load(dirname(__DIR__).'/.env');
use App\Core\{CommercialUpdateChannel as Channel,Settings,RateLimiter,ReleaseUpdate};
$mode=$argv[1];$code=trim(file_get_contents(__DIR__.'/fixture-notice.nfx'));$key='commercial-update-refresh:'.ReleaseUpdate::version();RateLimiter::clear($key);
if($mode==='available'){
 Settings::set('commercial_update_notice','{}');$calls=0;$reader=static function()use(&$calls,$code){$calls++;return $code;};$one=Channel::status($reader);$two=Channel::status($reader);$result=['available'=>$one['available'],'version'=>$one['offer']['version'],'calls'=>$calls,'cached'=>$two['available']];
}elseif($mode==='failure'){
 $saved=json_decode(Settings::get('commercial_update_notice'),true);$saved['next_check']=0;Settings::set('commercial_update_notice',json_encode($saved));$status=Channel::status(static function(){throw new RuntimeException('Offline fixture');});$result=['available'=>$status['available'],'unavailable'=>$status['unavailable']];
}elseif($mode==='tamper'){
 Settings::set('commercial_update_notice','{}');$status=Channel::status(static fn()=>$code.'bad');$result=['available'=>$status['available'],'unavailable'=>$status['unavailable']];
}else{
 Settings::set('commercial_update_notice',json_encode(['from'=>'0.0.1','notice'=>$code,'verified_at'=>time(),'next_check'=>time()+3600]));$status=Channel::status(static fn()=>null);$result=['available'=>$status['available'],'unavailable'=>$status['unavailable']];
}
echo json_encode($result);
PHP);
$keyOptions=['private_key_type'=>OPENSSL_KEYTYPE_EC,'curve_name'=>'prime256v1'];$keyConfig=dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';if(is_file($keyConfig))$keyOptions['config']=$keyConfig;
$testPair=openssl_pkey_new($keyOptions);if(!$testPair||!openssl_pkey_export($testPair,$testPrivate,null,$keyOptions))throw new RuntimeException('No se genera la identidad efímera de prueba.');
$signature=App\Core\LicenseCode::sign(['v'=>1,'type'=>'update','sha256'=>str_repeat('a',64)],$testPrivate,'NFXU1');
$notice=App\Core\LicenseCode::sign(['v'=>1,'edition'=>'commercial','from'=>$version,'version'=>$next,'sha256'=>str_repeat('a',64),'signature'=>$signature],$testPrivate,'NFXF1');
$screen=installRequest('/admin/dashboard');checkInstall(str_contains($screen['body'],'data-update-notice')&&str_contains($screen['body'],'/assets/admin/update-notice.js'),'Falta el aviso global para administradores Comerciales.');
try{
 file_put_contents($publicPath,openssl_pkey_get_details($testPair)['key']);file_put_contents($fixture.'/storage/fixture-notice.nfx',$notice);unset($testPrivate,$testPair);
 $run=static function(string $mode)use($worker,$fixture,$environment):array{$proc=proc_open([PHP_BINARY,$worker,$mode],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$fixture,$environment,['bypass_shell'=>true]);fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($proc)!==0)throw new RuntimeException('Falló la prueba del canal: '.$err);return json_decode($out,true,32,JSON_THROW_ON_ERROR);};
 $available=$run('available');checkInstall($available['available']&&$available['cached']&&$available['calls']===1&&$available['version']===$next,'El aviso no verifica o no reutiliza su caché.');
 checkInstall(installRequest('/admin/backups',['action'=>'update_status'])['status']===403,'El aviso permite omitir CSRF.');
 $status=installRequest('/admin/backups',['csrf_token'=>installCsrf($screen),'action'=>'update_status']);$json=json_decode($status['body'],true);
 checkInstall($status['status']===200&&$json['available']&&$json['version']===$next&&str_contains(strtolower($status['headers']),'no-store'),'El backend no devuelve la actualización verificada.');
 $failed=$run('failure');checkInstall($failed['available']&&$failed['unavailable'],'Una caída del canal borra un aviso válido reciente.');
 $bad=$run('tamper');checkInstall(!$bad['available']&&$bad['unavailable'],'Se anuncia una actualización con firma manipulada.');
 $other=$run('other');checkInstall(!$other['available']&&!$other['unavailable'],'Se reutiliza un aviso de otra versión instalada.');
}finally{file_put_contents($publicPath,$originalPublic);$db->exec("DELETE FROM settings WHERE setting_key='commercial_update_notice'");}
echo "OK: $checks comprobaciones acumuladas de Estudio y avisos oficiales.\n";
