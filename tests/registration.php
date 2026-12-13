<?php
checkInstall(str_contains(installRequest('/login')['body'],'href="/register"'),'Falta el enlace de registro en el inicio de sesión.');
checkInstall(installRequest('/register')['status']===200 && installRequest('/registro')['status']===200,'El registro público no abre en ambas rutas.');
checkInstall(installRequest('/register',['action'=>'verify','activation_code'=>'000000'])['status']===403,'La activación debe requerir CSRF.');
$registrationForm = installRequest('/register');
$formData = ['csrf_token'=>installCsrf($registrationForm),'username'=>'offline_test','email'=>'offline-test@example.test','password'=>$password,'confirm_password'=>$password];
installRequest('/register',$formData);
checkInstall(str_contains(installRequest('/register')['body'],'aún no está disponible') && !$db->query("SELECT id FROM users WHERE username='offline_test'")->fetchColumn(),'El registro sin SMTP debe avisar y evitar altas.');
$registrationTest = $fixture.'/storage/check-registration.php';
file_put_contents($registrationTest, <<<'PHP'
<?php
require dirname(__DIR__).'/app/bootstrap.php';
use App\Core\{AccountRegistration,Database};
$db=Database::getInstance();
$checks=0;
$expect=static function (bool $result,string $description) use (&$checks): void {
    if (!$result) throw new RuntimeException($description);
    $checks++;
};
$mail=[];
$transport=static function(string $to,string $subject,string $body) use (&$mail): bool {
    if (!preg_match('/\b([0-9]{6})\b/',$body,$matches)) return false;
    $mail[]=['to'=>$to,'code'=>$matches[1]];
    return true;
};
$email='verification-fixture@example.test';
$form=['username'=>'verification_fixture','email'=>$email,'password'=>'Registration-fixture-123','confirm_password'=>'Registration-fixture-123'];
$expect(AccountRegistration::begin($form,$transport) && $mail[0]['to']===$email,'El correo no contiene un código numérico.');
if (is_file(dirname(__DIR__).'/public/assets/goldensite-registration.css')) {
    $verify = true;
    $pending = true;
    ob_start();
    require dirname(__DIR__).'/views/auth/register.php';
    $activationPage = ob_get_clean();
    $expect(str_contains($activationPage,'id="goldensite-theme-style"') && str_contains($activationPage,'autocomplete="one-time-code"')
        && str_contains($activationPage,'value="resend"'), 'La activación no comparte el tema o perdió los controles.');
}
$expect(!$db->fetch('SELECT id FROM users WHERE email=?',[$email]),'La cuenta se creó antes de verificar.');
$saved=$_SESSION['account_registration'];
$expect($saved['expires']>time()+580 && $saved['expires']<=time()+600 && $saved['digest']!==$mail[0]['code'],'Vigencia o protección del código incorrecta.');
unset($_SESSION['account_registration']);
$expect(AccountRegistration::activate($mail[0]['code'])===null,'El código funcionó sin la sesión de registro.');
$_SESSION['account_registration']=$saved;
try { AccountRegistration::resend($transport); throw new RuntimeException('No se aplicó el intervalo de reenvío.'); } catch (InvalidArgumentException) { $checks++; }
$_SESSION['account_registration']['expires']=time()-1;
$expect(AccountRegistration::activate($mail[0]['code'])===null,'El código vencido activó la cuenta.');
$_SESSION['account_registration']['resend_after']=time()-1;
$expect(AccountRegistration::resend($transport) && $mail[0]['code']!==$mail[1]['code'],'El reenvío no renovó el código.');
$expect(AccountRegistration::activate($mail[0]['code'])===null,'El código anterior sigue activo.');
$wrong=$mail[1]['code']==='000000'?'111111':'000000';
for ($i=0;$i<4;$i++) AccountRegistration::activate($wrong);
$expect(AccountRegistration::activate($mail[1]['code'])===null,'El código funcionó tras superar el máximo de intentos.');
$_SESSION['account_registration']['resend_after']=time()-1;
$expect(AccountRegistration::resend($transport),'El usuario no pudo obtener un código después del bloqueo de intentos.');
$expect(AccountRegistration::activate($mail[2]['code'])===['username'=>'verification_fixture','email'=>$email],'El código vigente no activó la cuenta.');
$row=$db->fetch('SELECT role,role_id,status,password FROM users WHERE email=?',[$email]);
$expect($row['role']==='user' && (int)$row['role_id']===2 && $row['status']==='active' && password_verify($form['password'],$row['password']),'La cuenta no quedó con los permisos de usuario esperados.');
$expect(AccountRegistration::activate($mail[2]['code'])===null,'Se pudo reutilizar el código.');
$db->execute('DELETE FROM users WHERE email=?',[$email]);
echo $checks;
PHP);
$process = proc_open([PHP_BINARY,$registrationTest],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$registrationPipes,$fixture,$environment,['bypass_shell'=>true]);
if (!is_resource($process)) throw new RuntimeException('No se pudo probar el registro.');
fclose($registrationPipes[0]);
$registrationCount = trim(stream_get_contents($registrationPipes[1]));
$registrationErrors = stream_get_contents($registrationPipes[2]);
fclose($registrationPipes[1]); fclose($registrationPipes[2]);
$expectedRegistrationCount = is_file($fixture.'/public/assets/goldensite-registration.css')?'14':'13';
checkInstall(proc_close($process)===0 && $registrationCount===$expectedRegistrationCount, 'Falló la prueba del registro: '.$registrationErrors);
