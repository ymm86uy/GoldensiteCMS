<?php
if (PHP_SAPI!=='cli') { http_response_code(404);exit(1); }
require dirname(__DIR__).'/vendor/autoload.php';
use App\Core\RecoveryReport;
$checks=0;$check=static function(bool $ok,string $message)use(&$checks):void{$checks++;if(!$ok)throw new RuntimeException($message);};
$usage="GRANT USAGE ON *.* TO `qa`@`127.0.0.1`";
$exact="GRANT ALL PRIVILEGES ON `goldensite\\_drill\\_qa`.* TO `qa`@`127.0.0.1`";
$check(RecoveryReport::exclusiveDatabaseGrants([$usage,$exact],'goldensite_drill_qa'),'Se rechaza el esquema literal con guiones bajos escapados.');
$check(!RecoveryReport::exclusiveDatabaseGrants([$usage],'goldensite_drill_qa'),'Solo USAGE se considera suficiente.');
$check(!RecoveryReport::exclusiveDatabaseGrants([$exact,"GRANT SELECT ON *.* TO `qa`@`127.0.0.1`"],'goldensite_drill_qa'),'Se admiten permisos globales.');
$check(!RecoveryReport::exclusiveDatabaseGrants([str_replace('\\_','_',$exact)],'goldensite_drill_qa'),'Se admiten comodines en la concesión de permisos.');
$check(!RecoveryReport::exclusiveDatabaseGrants([str_replace('qa`.*','other`.*',$exact)],'goldensite_drill_qa'),'Se admite otra base de datos.');
$check(!RecoveryReport::exclusiveDatabaseGrants([$exact.' WITH GRANT OPTION'],'goldensite_drill_qa'),'Se admite delegar permisos.');
$check(!RecoveryReport::exclusiveDatabaseGrants(["GRANT `administrator` TO `qa`@`127.0.0.1`"],'goldensite_drill_qa'),'Un rol oculta permisos adicionales.');
$check(!RecoveryReport::exclusiveDatabaseGrants([null],'goldensite_drill_qa'),'Se admite un registro no textual.');
echo "OK: $checks comprobaciones del aislamiento de permisos para recuperación.\n";
