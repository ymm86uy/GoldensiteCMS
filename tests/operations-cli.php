<?php
if (PHP_SAPI!=='cli') { http_response_code(404);exit(1); }
require ($argv[1]??'').'/app/bootstrap.php';
use App\Core\{BackupSnapshot,Settings,WorkerStatus};
switch($argv[2]??'') {
    case 'smtp':
        $port=filter_var($argv[3]??'',FILTER_VALIDATE_INT);
        if (!$port||$port<1024) throw new RuntimeException('Puerto de fixture inválido.');
        Settings::writeMany(['smtp_host'=>'127.0.0.1','smtp_port'=>(string)$port,'smtp_crypto'=>'','smtp_user'=>'','smtp_pass'=>'','admin_email'=>'admin-operations@example.test']);
        break;
    case 'smtp-clear':
        Settings::writeMany(['smtp_host'=>'','smtp_port'=>'587','smtp_crypto'=>'tls','smtp_user'=>'','smtp_pass'=>'','admin_email'=>'owner@example.test']);
        break;
    case 'worker-failure':
        try { WorkerStatus::run('module',static function(): int { throw new RuntimeException('PRIVATE_EXCEPTION_FIXTURE'); }); }
        catch (RuntimeException) {}
        break;
    default: throw new RuntimeException('Acción de fixture desconocida.');
}
echo "Fixture operativo preparado.\n";
