<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/vendor/autoload.php';
use App\Core\ReleaseIntegrity;
$synthetic=[
    'sk-'.str_repeat('x',48),
    'sk-proj-'.str_repeat('y',64),
    'sk-svcacct-'.str_repeat('z',64),
    'ghp_'.str_repeat('a',40),
    'github_pat_'.str_repeat('b',40),
    '-----BEGIN PRIVATE KEY-----'."\n".str_repeat('A',40),
];
$checks=0;
foreach($synthetic as $sample){++$checks;if(!ReleaseIntegrity::containsPrivateCredential($sample))throw new RuntimeException('No se detecta una credencial sintética.');}
foreach(['sk-…','sk-ejemplo','PUBLIC KEY','Guía de configuración sin credenciales'] as $sample){++$checks;if(ReleaseIntegrity::containsPrivateCredential($sample))throw new RuntimeException('Falso positivo sobre texto público.');}
foreach(['app/Controllers/Admin/DeployController.php','app/Core/DeployManager.php','views/admin/deploy.php','modules/GoldensiteOwnerAssistant/module.json','public/assets/yade/widget.js','tools/sign-update.php'] as $path){++$checks;if(!App\Core\ProductEdition::ownerOnlyPath($path))throw new RuntimeException('Componente Owner no excluido: '.$path);}
foreach(['config/license-public.pem','app/Core/ReleaseUpdate.php','app/Core/CompositionStudio.php','modules/GoldensiteForum/module.json'] as $path){++$checks;if(App\Core\ProductEdition::ownerOnlyPath($path))throw new RuntimeException('Se excluye una capacidad comercial: '.$path);}
echo "OK: $checks comprobaciones de exclusión de credenciales privadas.\n";
