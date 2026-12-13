<?php
$login=installRequest('/login');
checkInstall(installRequest('/login',['csrf_token'=>installCsrf($login),'email'=>'owner@example.test','password'=>$password])['status']===302,'No se inició sesión en la prueba editorial.');
$form=['csrf_token'=>installCsrf(installRequest('/admin/pages')),'action'=>'save','title'=>'Agenda Editorial QA','slug'=>'agenda-editorial-qa','content'=>'<p>Borrador editorial</p>','status'=>'draft'];
checkInstall(installRequest('/admin/pages',$form)['status']===302,'No se guardó el borrador editorial.');
$document=$db->query("SELECT * FROM goldensite_pages WHERE slug='agenda-editorial-qa'")->fetch();
$target='/admin/pages?id='.$document['id'];
$actions=['csrf_token'=>$form['csrf_token'],'page_id'=>(string)$document['id'],'revision'=>App\Core\EditorialHistory::fingerprint($document)];
checkInstall(installRequest($target,$actions+['action'=>'schedule_publish','publish_at'=>gmdate('Y-m-d\TH:i',time()+120)])['status']===422,'Se programó un borrador sin aprobación.');
checkInstall(installRequest($target,$actions+['action'=>'request_review'])['status']===303,'No se envió el borrador a revisión.');
checkInstall(installRequest($target,$actions+['action'=>'approve_review'])['status']===303,'No se pudo aprobar.');
checkInstall(installRequest($target,$actions+['action'=>'schedule_publish','publish_at'=>gmdate('Y-m-d\TH:i',time()+120)])['status']===303,'No se pudo programar.');
checkInstall(installRequest('/page/agenda-editorial-qa')['status']===404,'Se vio el borrador antes de publicarse.');
$db->exec('UPDATE goldensite_editorial_queue SET publish_at=UNIX_TIMESTAMP()-1');
$process=proc_open([PHP_BINARY,$fixture.'/tools/maintenance.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$workerPipes,$fixture,$environment,['bypass_shell'=>true]);
fclose($workerPipes[0]); $out=stream_get_contents($workerPipes[1]); $err=stream_get_contents($workerPipes[2]); fclose($workerPipes[1]); fclose($workerPipes[2]);
checkInstall(proc_close($process)===0 && str_contains($out,'Publicaciones programadas completadas: 1'),'Falló el trabajador editorial. '.$err);
checkInstall(str_contains(installRequest('/page/agenda-editorial-qa')['body'],'Borrador editorial'),'No aparece el borrador publicado.');
checkInstall((int)$db->query('SELECT COUNT(*) FROM goldensite_editorial_queue')->fetchColumn()===0,'El trabajador no consumió la programación.');
checkInstall((int)$db->query("SELECT COUNT(*) FROM settings WHERE setting_key='maintenance_worker_seen'")->fetchColumn()===1,'No quedó registrada la ejecución.');
echo "Flujo editorial y mantenimiento verificados.\n";
if (getenv('DRILL_DB_NAME')) {
    $db->exec("INSERT INTO goldensite_module_offers (module_id,tier,amount_cents,currency,period) VALUES ('release-backup','free',0,'USD','once') ON DUPLICATE KEY UPDATE tier='free'");
    $db->exec("INSERT INTO goldensite_active_modules (module_id,is_active) VALUES ('release-backup',1),('site-health',1) ON DUPLICATE KEY UPDATE is_active=1");
    $snapshot=installRequest('/admin/release-backup/create',['csrf_token'=>$form['csrf_token'],'release_tag'=>'qa-restore']);
    checkInstall(in_array($snapshot['status'],[302,303],true),'No se pudo pedir un respaldo desde el panel. HTTP '.$snapshot['status']);
    $archives=glob($fixture.'/storage/backups/release_qa-restore_*.zip');
    checkInstall(count($archives)===1,'No se generó un ZIP para el ensayo.');
    if (getenv('GOLDENSITE_TEST_DRILL_MFA')==='1') {
        $snapshot=new ZipArchive(); $snapshot->open($archives[0]);
        $sql=$snapshot->getFromName('database_dump.sql');
        $sql.="\nINSERT INTO settings (setting_key,setting_value) VALUES ('admin_require_mfa','1') ON DUPLICATE KEY UPDATE setting_value='1';\n";
        $snapshot->addFromString('database_dump.sql',$sql); $snapshot->close();
    }
    mkdir($fixture.'/storage/restore-qa',0700);
    foreach ([['run',$archives[0],$fixture.'/storage/restore-qa'],['record',$fixture.'/storage/restore-qa/recovery-report.json']] as $args) {
        $process=proc_open([PHP_BINARY,$fixture.'/tools/recovery-drill.php',...$args],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$fixture,$environment,['bypass_shell'=>true]);
        fclose($pipes[0]); $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
        checkInstall(proc_close($process)===0,'Falló el ensayo de restauración. '.$err);
    }
    $report=json_decode(installRequest('/admin/site-health?export=json')['body'],true,12,JSON_THROW_ON_ERROR);
    checkInstall(($report['last_recovery_drill']['checks']??null)===['database'=>true,'files'=>true,'admin_login'=>true],'Site Doctor no confirmó el ensayo de restauración.');
    echo "Restauración aislada registrada en Site Doctor.\n";
}
