<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404);exit(1); }
$suiteRegistry=require __DIR__.'/suites.php';
$options=getopt('',['list','suite:','package:','port:']);
if (isset($options['list'])) { echo json_encode(array_keys($suiteRegistry),JSON_THROW_ON_ERROR).PHP_EOL;exit; }
$suiteName=$options['suite']??'base';$suitePackage=$options['package']??'';
if (!is_string($suiteName)||!array_key_exists($suiteName,$suiteRegistry)||!is_string($suitePackage)||!is_file($suitePackage)) throw new RuntimeException('Indica --suite y --package con una copia de ensayo Comercial.');
$suiteHost=getenv('DB_HOST')?:'127.0.0.1';$suiteDbPort=getenv('DB_PORT')?:'3306';
if ($suiteHost!=='127.0.0.1'||!filter_var($suiteDbPort,FILTER_VALIDATE_INT,['options'=>['min_range'=>1024,'max_range'=>65535]])) throw new RuntimeException('Solo se permiten bases de prueba en loopback.');
$suiteHttpPort=$options['port']??'18275';if(!filter_var($suiteHttpPort,FILTER_VALIDATE_INT,['options'=>['min_range'=>1024,'max_range'=>65535]]))throw new RuntimeException('Puerto HTTP de ensayo inválido.');
$suiteDatabase='goldensite_test_'.str_replace('-','_',$suiteName).'_'.bin2hex(random_bytes(4));
if(!preg_match('/^goldensite_test_[a-z0-9_]{1,47}$/D',$suiteDatabase))throw new RuntimeException('Nombre de base de ensayo inválido.');
$suiteControlDb=new PDO('mysql:host='.$suiteHost.';port='.$suiteDbPort.';charset=utf8mb4',getenv('DB_USER')?:'root',getenv('DB_PASS')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$suiteControlDb->exec('CREATE DATABASE `'.$suiteDatabase.'` CHARACTER SET utf8mb4');
foreach ($suiteRegistry as $flags) foreach($flags as $flag) putenv($flag);
foreach($suiteRegistry[$suiteName] as $flag)putenv($flag.'=1');
putenv('DB_HOST='.$suiteHost);putenv('DB_PORT='.$suiteDbPort);putenv('GOLDENSITE_TEST_DB='.$suiteDatabase);putenv('GOLDENSITE_INSTALL_TEST_PORT='.$suiteHttpPort);
$argv=[__DIR__.'/install.php',realpath($suitePackage)];
$suiteAntivirus=null;
try {
    if($suiteName==='waf') {
        $probe=stream_socket_server('tcp://127.0.0.1:0',$error,$message);
        if(!$probe)throw new RuntimeException('No hay puerto para el simulador antivirus.');
        $antivirusAddress=stream_socket_get_name($probe,false);fclose($probe);
        $antivirusPort=(int)substr(strrchr($antivirusAddress,':'),1);
        $suiteAntivirus=proc_open([PHP_BINARY,__DIR__.'/clamd-fixture.php',(string)$antivirusPort],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$antivirusPipes,__DIR__);
        if(!is_resource($suiteAntivirus))throw new RuntimeException('No se pudo iniciar el simulador antivirus.');
        fclose($antivirusPipes[0]);
        $ready=false;
        for($attempt=0;$attempt<50;$attempt++){$socket=@fsockopen('127.0.0.1',$antivirusPort,$error,$message,0.1);if($socket){fclose($socket);$ready=true;break;}usleep(100000);}
        if(!$ready)throw new RuntimeException('El simulador antivirus no responde.');
        putenv('GOLDENSITE_CLAMD_ENDPOINT=tcp://127.0.0.1:'.$antivirusPort);
        putenv('GOLDENSITE_UPLOAD_POLICY=required');
    }
    require __DIR__.'/install.php';echo 'SUITE_OK='.$suiteName.PHP_EOL;
} finally {
    if(is_resource($suiteAntivirus)){proc_terminate($suiteAntivirus);fclose($antivirusPipes[1]);fclose($antivirusPipes[2]);proc_close($suiteAntivirus);}
    $suiteControlDb->exec('DROP DATABASE `'.$suiteDatabase.'`');
}
