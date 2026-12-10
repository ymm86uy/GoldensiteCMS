<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/app/bootstrap.php';
\App\Core\WorkerStatus::run('module',static function(): int {
    $count=\App\Core\ModuleJobs::work();
    echo "Tareas examinadas: $count\n";
    return $count;
});
