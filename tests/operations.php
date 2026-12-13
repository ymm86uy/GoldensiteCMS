<?php
// A disposable installation, local SMTP fixture and separately scoped recovery database.
checkInstall(installRequest('/login',['csrf_token'=>installCsrf(installRequest('/login')),'email'=>'owner@example.test','password'=>$password])['status']===302,'No se accede a las operaciones.');
$runOps=static function(string $script,array $arguments=[]) use($fixture,$environment): string {
    $process=proc_open([PHP_BINARY,$script,...$arguments],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$fixture,$environment,['bypass_shell'=>true]);
    if (!is_resource($process)) throw new RuntimeException('No se inicia el proceso de prueba.');
    fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    checkInstall(proc_close($process)===0,'El proceso operativo falló: '.$error);
    return $out;
};
$smtpState=$fixture.'/storage/operations-smtp.json';
$smtp=proc_open([PHP_BINARY,__DIR__.'/smtp-fixture.php',$smtpState],[0=>['pipe','r'],1=>['file',$fixture.'/storage/smtp-fixture.log','a'],2=>['file',$fixture.'/storage/smtp-fixture.log','a']],$pipes,$fixture,$environment,['bypass_shell'=>true]);
fclose($pipes[0]);
try {
    for($i=0;$i<50&&!is_file($smtpState);$i++)usleep(100000);
    $smtpInfo=json_decode(file_get_contents($smtpState),true,8,JSON_THROW_ON_ERROR);
    $runOps(__DIR__.'/operations-cli.php',[$fixture,'smtp',(string)$smtpInfo['port']]);
    $screen=installRequest('/admin/settings');$token=installCsrf($screen);
    checkInstall(str_contains($screen['body'],'name="smtp_test_to"'),'No aparece el destinatario de prueba.');
    checkInstall(installRequest('/admin/settings',['action'=>'test_smtp_delivery','smtp_test_to'=>'delivery-operations@example.test'])['status']===403,'Se envía una prueba sin CSRF.');
    checkInstall(installRequest('/admin/settings',['csrf_token'=>$token,'action'=>'test_smtp_delivery','smtp_test_to'=>['bad']])['status']===422,'Se admite un destinatario con formato no escalar.');
    checkInstall(installRequest('/admin/settings',['csrf_token'=>$token,'action'=>'test_smtp_delivery','smtp_test_to'=>'invalid-email'])['status']===422,'Se admite una dirección inválida.');
    checkInstall(installRequest('/admin/settings',['csrf_token'=>$token,'action'=>'test_smtp_delivery','smtp_test_to'=>'delivery-operations@example.test'])['status']===303,'No se completa la prueba SMTP local.');
    $health=json_decode(installRequest('/admin/site-health?export=json')['body'],true,32,JSON_THROW_ON_ERROR);
    checkInstall(($health['mail']['delivery']['ok']??false)&&($health['mail']['delivery']['destination']??null)==='custom'&&$health['mail']['delivery']['confirmed_at']===null,'Se confunden aceptación SMTP y recepción real.');
    for($i=0;$i<30;$i++){ $received=json_decode(file_get_contents($smtpState),true);if($received['recipients'])break;usleep(100000); }
    checkInstall($received['recipients']===['delivery-operations@example.test'],'La prueba se envió a otro buzón.');
    checkInstall($db->query("SELECT setting_value FROM settings WHERE setting_key='admin_email'")->fetchColumn()==='admin-operations@example.test','Enviar una prueba cambia el correo administrativo.');
    checkInstall(!str_contains(json_encode($health),'delivery-operations@example.test'),'El diagnóstico exporta el destinatario privado.');
} finally { proc_terminate($smtp);proc_close($smtp);$runOps(__DIR__.'/operations-cli.php',[$fixture,'smtp-clear']); }
$supportState=$fixture.'/storage/operations-support-smtp.json';
$supportSmtp=proc_open([PHP_BINARY,__DIR__.'/smtp-fixture.php',$supportState,'capture'],[0=>['pipe','r'],1=>['file',$fixture.'/storage/smtp-fixture.log','a'],2=>['file',$fixture.'/storage/smtp-fixture.log','a']],$pipes,$fixture,$environment);
fclose($pipes[0]);
try {
    for($i=0;$i<50&&!is_file($supportState);$i++)usleep(100000);
    $supportInfo=json_decode(file_get_contents($supportState),true,8,JSON_THROW_ON_ERROR);
    $runOps(__DIR__.'/operations-cli.php',[$fixture,'smtp',(string)$supportInfo['port']]);
    $db->exec("INSERT INTO goldensite_messages (name,email,subject,message) VALUES ('Support fixture','support-operations@example.test','Local support','Synthetic inquiry')");
    $supportId=(int)$db->lastInsertId();
    $reply=['csrf_token'=>installCsrf(installRequest('/admin/messages?id='.$supportId)),'message_id'=>$supportId,'action'=>'reply','reply_message'=>'Local support response'];
    checkInstall(installRequest('/admin/messages?id='.$supportId,array_replace($reply,['csrf_token'=>'wrong']))['status']===403,'Se envía soporte sin CSRF.');
    checkInstall(installRequest('/admin/messages?id='.$supportId,$reply)['status']===302,'No se registra la respuesta aceptada por SMTP.');
    checkInstall($db->query('SELECT status FROM goldensite_messages WHERE id='.$supportId)->fetchColumn()==='replied','El mensaje enviado no queda respondido.');
    $savedReply=$db->query('SELECT body,delivery_state FROM goldensite_message_replies WHERE message_id='.$supportId)->fetchAll(PDO::FETCH_ASSOC);
    checkInstall(count($savedReply)===1&&$savedReply[0]===['body'=>'Local support response','delivery_state'=>'sent'],'No se conserva exactamente una respuesta enviada.');
    for($i=0;$i<30;$i++){ $received=json_decode(file_get_contents($supportState),true);if($received['recipients'])break;usleep(100000); }
    checkInstall($received['recipients']===['support-operations@example.test'],'Soporte envía a un destinatario incorrecto.');
} finally { proc_terminate($supportSmtp);proc_close($supportSmtp);$runOps(__DIR__.'/operations-cli.php',[$fixture,'smtp-clear']); }
foreach(['module-worker.php','webhook-worker.php','maintenance.php'] as $script)$runOps($fixture.'/tools/'.$script);
$health=json_decode(installRequest('/admin/site-health?export=json')['body'],true,32,JSON_THROW_ON_ERROR);
checkInstall(count($health['workers']??[])===3&&array_column($health['workers'],'state')===['ready','ready','ready'],'No se registran los tres trabajadores.');
$prior=$health['workers']['module']['last_success'];
$runOps(__DIR__.'/operations-cli.php',[$fixture,'worker-failure']);
$failed=json_decode(installRequest('/admin/site-health?export=json')['body'],true,32,JSON_THROW_ON_ERROR);
checkInstall($failed['workers']['module']['state']==='failed'&&$failed['workers']['module']['last_success']===$prior,'Un trabajador fallido aparece como completado.');
checkInstall(!str_contains(json_encode($failed),'PRIVATE_EXCEPTION_FIXTURE'),'El diagnóstico filtra el detalle privado del fallo.');
$runOps($fixture.'/tools/module-worker.php');
installFixtureLicenses(['db-cleaner','release-backup']);
$cleaner=installRequest('/admin/db-cleaner');
checkInstall($cleaner['status']===200,'No se abre el mantenimiento de base de datos.');
$db->exec("INSERT INTO active_sessions (session_id,user_id,username,email,last_url,ip_address,user_agent,last_activity) SELECT 'cleaner-expired-fixture',id,'Cleanup fixture','cleanup@example.test','/','','',NOW()-INTERVAL 2 DAY FROM users LIMIT 1");
$pageCount=(int)$db->query('SELECT COUNT(*) FROM goldensite_pages')->fetchColumn();
checkInstall(installRequest('/admin/db-cleaner/clean',['csrf_token'=>'invalid'])['status']===403
    && (int)$db->query("SELECT COUNT(*) FROM active_sessions WHERE session_id='cleaner-expired-fixture'")->fetchColumn()===1,'La limpieza admite una petición sin autorización CSRF.');
checkInstall(installRequest('/admin/db-cleaner/clean',['csrf_token'=>installCsrf($cleaner)])['status']===302,'No finaliza la limpieza protegida.');
$cleanerBackups=glob($fixture.'/storage/backups/pre-clean-*.sql');
checkInstall(count($cleanerBackups)===1 && str_contains(file_get_contents($cleanerBackups[0]),'cleaner-expired-fixture'),'No se respalda el estado anterior a la limpieza.');
checkInstall(str_contains(installRequest('/admin/release-backup/sql/'.basename($cleanerBackups[0],'.sql'))['body'],'cleaner-expired-fixture'),'El respaldo previo no se puede recuperar desde el panel existente.');
checkInstall((int)$db->query("SELECT COUNT(*) FROM active_sessions WHERE session_id='cleaner-expired-fixture'")->fetchColumn()===0
    && (int)$db->query('SELECT COUNT(*) FROM goldensite_pages')->fetchColumn()===$pageCount,'La limpieza no elimina solo los temporales previstos.');
checkInstall(str_contains(installRequest('/admin/db-cleaner')['body'],'Respaldo previo:'),'La limpieza no comunica el resultado y el respaldo.');
$backupFolder=$fixture.'/storage/backups';
rename($backupFolder,$backupFolder.'.held'); file_put_contents($backupFolder,'Fixture: backup storage unavailable.');
try {
    $db->exec("INSERT INTO active_sessions (session_id,user_id,username,email,last_url,ip_address,user_agent,last_activity) SELECT 'cleaner-protected-fixture',id,'Cleanup fixture','cleanup@example.test','/','','',NOW()-INTERVAL 2 DAY FROM users LIMIT 1");
    $blockedCleanup=installRequest('/admin/db-cleaner/clean',['csrf_token'=>installCsrf(installRequest('/admin/db-cleaner'))]);
    checkInstall($blockedCleanup['status']===302 && (int)$db->query("SELECT COUNT(*) FROM active_sessions WHERE session_id='cleaner-protected-fixture'")->fetchColumn()===1,'La limpieza continúa cuando no puede crear el respaldo.');
} finally { unlink($backupFolder); rename($backupFolder.'.held',$backupFolder); $db->exec("DELETE FROM active_sessions WHERE session_id='cleaner-protected-fixture'"); }
$page=installRequest('/admin/pages');
checkInstall(installRequest('/admin/pages',['csrf_token'=>installCsrf($page),'action'=>'create','title'=>'Recovery proof page','slug'=>'recovery-proof','content'=>'<p>Restored operational content 511</p>','status'=>'published'])['status']===302,'No se prepara el contenido del ensayo.');
$db->exec("INSERT INTO goldensite_module_offers(module_id,tier,amount_cents,currency,period,discount_percent,starts_at,ends_at) VALUES('release-backup','free',0,'USD','once',0,NULL,NULL) ON DUPLICATE KEY UPDATE tier='free'");
$before=glob($fixture.'/storage/backups/release_*.zip')?:[];
$backup=installRequest('/admin/release-backup/create',['csrf_token'=>installCsrf(installRequest('/admin/backups')),'release_tag'=>'operations-51']);
checkInstall($backup['status']===303,'No se crea el respaldo desde el panel.');
$created=array_values(array_diff(glob($fixture.'/storage/backups/release_*.zip')?:[],$before));
checkInstall(count($created)===1&&!glob($fixture.'/storage/backups/*.partial')&&!glob($fixture.'/storage/backups/.snapshot-*.sql'),'Quedaron respaldos parciales.');
$archive=$created[0];$zip=new ZipArchive();$zip->open($archive);
checkInstall(str_contains($zip->getFromName('database_dump.sql'),'GoldenSiteCMS / SQL backup')&&str_contains($zip->getFromName('database_dump.sql'),'Restored operational content 511'),'El ZIP no reutiliza el respaldo SQL consistente.');
foreach(['tools/maintenance.php','tools/recovery-drill.php','release-edition.txt','release-version.txt','app/Core/BackupSnapshot.php'] as $needed)checkInstall($zip->locateName($needed)!==false,'Falta un archivo recuperable: '.$needed);
checkInstall($zip->locateName('.env')===false&&$zip->locateName('storage/owner/license-private.pem')===false&&$zip->locateName('storage/keys/vault.key')===false,'El ZIP contiene configuración privada o claves.');$zip->close();
$drillDb='goldensite_drill_ops'.bin2hex(random_bytes(4));$drillUser='gsd_'.bin2hex(random_bytes(5));$drillPassword=bin2hex(random_bytes(24));
$db->exec('CREATE DATABASE `'.$drillDb.'` CHARACTER SET utf8mb4');
// A container sees its client bridge address, not the host-side loopback address.
// Restrict the fixture account to that exact client rather than granting wildcard access.
$drillClientHost=(string)$db->query("SELECT SUBSTRING_INDEX(USER(),'@',-1)")->fetchColumn();
$account=$db->quote($drillUser).'@'.$db->quote($drillClientHost);
try {
$db->exec('CREATE USER '.$account.' IDENTIFIED BY '.$db->quote($drillPassword));
$scope=str_replace('_',chr(92).'_',$drillDb);$db->exec('GRANT ALL PRIVILEGES ON `'.$scope.'`.* TO '.$account);
$sandbox=sys_get_temp_dir().'/goldensite-recovery-'.bin2hex(random_bytes(8));mkdir($sandbox,0700);
$drillEnv=array_replace($environment,['DRILL_DB_NAME'=>$drillDb,'DRILL_DB_USER'=>$drillUser,'DRILL_DB_PASS'=>$drillPassword,'DRILL_DB_PORT'=>$config['db_port']]);
$runner=proc_open([PHP_BINARY,$fixture.'/tools/recovery-drill.php','run',$archive,$sandbox],[0=>['pipe','r'],1=>['file',$fixture.'/storage/recovery-command.log','a'],2=>['file',$fixture.'/storage/recovery-command.log','a']],$pipes,$fixture,$drillEnv,['bypass_shell'=>true]);fclose($pipes[0]);
checkInstall(proc_close($runner)===0,'No se completa el ensayo aislado; revisa '.$fixture.'/storage/recovery-command.log');
$report=json_decode(file_get_contents($sandbox.'/recovery-report.json'),true,16,JSON_THROW_ON_ERROR);
checkInstall(App\Core\RecoveryReport::valid($report)&&$report['sha256']===hash_file('sha256',$archive),'El informe no corresponde al respaldo restaurado.');
$restored=new PDO('mysql:host=127.0.0.1;port='.$config['db_port'].';dbname='.$drillDb,$drillUser,$drillPassword,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
checkInstall($restored->query("SELECT content FROM goldensite_pages WHERE slug='recovery-proof'")->fetchColumn()==='<p>Restored operational content 511</p>','La restauración pierde el contenido original.');
$runOps($fixture.'/tools/recovery-drill.php',['record',$sandbox.'/recovery-report.json']);
$health=json_decode(installRequest('/admin/site-health?export=json')['body'],true,32,JSON_THROW_ON_ERROR);
checkInstall(($health['last_recovery_drill']['checks']['admin_login']??false)===true,'Site Doctor no reconoce el ensayo real.');
checkInstall((int)$db->query("SELECT COUNT(*) FROM goldensite_pages WHERE slug='recovery-proof'")->fetchColumn()===1,'El ensayo afectó a la base original.');
checkInstall(!preg_match('/PHP (?:Warning|Fatal error)|PDOException|Deprecated:/',file_get_contents($log)),'Hay avisos PHP en el ensayo operativo.');
echo "OK: $checks comprobaciones operativas; SMTP local, trabajadores, ZIP y restauración con segundo factor.\n";
} finally {
    try { $db->exec('DROP DATABASE IF EXISTS `'.$drillDb.'`'); }
    finally { $db->exec('DROP USER IF EXISTS '.$account); }
}
