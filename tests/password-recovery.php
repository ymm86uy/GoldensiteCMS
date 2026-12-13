<?php
$forgot=installRequest('/login/forgot');
$token=installCsrf($forgot);
checkInstall($forgot['status']===200 && str_contains(installRequest('/login')['body'],'href="/login/forgot"'),'Falta la recuperación en el acceso.');
$existing=installRequest('/login/forgot',['csrf_token'=>$token,'email'=>'owner@example.test']);
$unknown=installRequest('/login/forgot',['csrf_token'=>$token,'email'=>'unknown@example.test']);
checkInstall($existing['status']===200 && $unknown['status']===200 && str_contains($existing['body'],'Si existe una cuenta activa') && str_contains($unknown['body'],'Si existe una cuenta activa'),'La respuesta de recuperación revela cuentas.');
$worker=$fixture.'/storage/test-reset-worker.php';
file_put_contents($worker, <<<'PHP'
<?php
require dirname(__DIR__).'/app/bootstrap.php';
putenv('APP_URL=https://example.test');
App\Core\ModuleJobs::work(30,static function(string $kind,array $mail): bool {
    if (preg_match('~https://example\.test/login/reset\?token=([a-f0-9]{64})~',$mail['body'],$match)) echo $match[1];
    return true;
});
PHP);
$process=proc_open([PHP_BINARY,$worker],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$testPipes,$fixture,$environment,['bypass_shell'=>true]);
fclose($testPipes[0]); $linkToken=trim(stream_get_contents($testPipes[1])); $errors=stream_get_contents($testPipes[2]);
fclose($testPipes[1]); fclose($testPipes[2]);
checkInstall(proc_close($process)===0 && preg_match('/^[a-f0-9]{64}$/D',$linkToken)===1,'El trabajador no entregó el enlace de prueba: '.$errors);
checkInstall($db->query('SELECT token_hash FROM goldensite_password_resets')->fetchColumn()===hash('sha256',$linkToken),'El enlace no se guarda como hash.');
$secondCookie=$cookie.'.recovery'; $originalCookie=$cookie;
installRequest('/login',['csrf_token'=>installCsrf(installRequest('/login')),'email'=>'owner@example.test','password'=>$password]);
checkInstall(installRequest('/admin')['status']===200,'No se abrió una sesión previa para verificar su cierre.');
$cookie=$secondCookie;
checkInstall(installRequest('/login/reset?token='.$linkToken)['status']===303,'El enlace debe redirigir sin incluir el token.');
$newPassword='Recovery_'.bin2hex(random_bytes(12));
$reset=['csrf_token'=>installCsrf(installRequest('/login/reset')),'new_password'=>$newPassword,'confirm_password'=>$newPassword];
checkInstall(installRequest('/login/reset',$reset)['status']===303,'El enlace válido no restableció la contraseña.');
installRequest('/login/reset?token='.$linkToken);
$reset['csrf_token']=installCsrf(installRequest('/login/reset'));
checkInstall(str_contains(installRequest('/login/reset',$reset)['body'],'El enlace venci'),'El enlace se pudo utilizar dos veces.');
$cookie=$originalCookie;
checkInstall(installRequest('/admin')['status']===302,'Una sesión anterior sobrevivió al restablecimiento.');
$db->prepare('UPDATE users SET password=? WHERE email=?')->execute([password_hash($password,PASSWORD_BCRYPT),'owner@example.test']);
unlink($worker);
