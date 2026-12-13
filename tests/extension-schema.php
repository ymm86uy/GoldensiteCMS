<?php
$runner=$runner??null;
$installHere=static function (string $path,string $code) use ($ownerEdition,$publish,$token,$runner,$fixture,$environment): bool {
    if ($ownerEdition) return $publish($path,$code,$token)['status']===303;
    file_put_contents($path.'.signature.txt',$code);
    $process=proc_open([PHP_BINARY,$runner,$path],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$fixture,$environment,['bypass_shell'=>true]);
    fclose($pipes[0]); stream_get_contents($pipes[1]); stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    return proc_close($process)===0;
};
$getExtension=static fn()=>json_decode($registry(),true,12,JSON_THROW_ON_ERROR)['addon-qa'];
[$initial,$initialSignature,$initialHash]=$make(array_replace($module,['version'=>'2.1.0','min_core'=>'1.0.23','database'=>true]),'extension-qa-with-table',[
    'version'=>1,'tables'=>['entries'=>['title'=>'string']],
]);
checkInstall($installHere($initial,$initialSignature) && $getExtension()['sha256']===$initialHash,'No se pudo instalar el esquema firmado.');
$db->exec("INSERT INTO gs_ext_addon_qa__entries (title) VALUES ('Dato conservado')");
[$invalid,$invalidSignature]=$make(array_replace($module,['version'=>'2.5.0','min_core'=>'1.0.23','database'=>true]),'extension-qa-invalid-schema',[
    'version'=>1,'tables'=>['entries'=>['title'=>'integer']],
]);
$installHere($invalid,$invalidSignature);
checkInstall($getExtension()['sha256']===$initialHash,'Una migración incompatible cambió la versión activa.');
[$upgrade,$upgradeSignature,$upgradeHash]=$make(array_replace($module,['version'=>'2.2.0','min_core'=>'1.0.23','database'=>true]),'extension-qa-additive',[
    'version'=>1,'tables'=>['entries'=>['title'=>'string','notes'=>'text']],
]);
checkInstall($installHere($upgrade,$upgradeSignature) && $getExtension()['sha256']===$upgradeHash,'No se pudo añadir una columna preservando la versión anterior.');
checkInstall(str_contains(installRequest('/extensions/addon-qa')['body'],'Versión 2.2.0'),'La actualización no ejecuta el código recién instalado.');
$db->exec("UPDATE gs_ext_addon_qa__entries SET notes='Dato creado con la versión nueva'");
$rollback=['csrf_token'=>$token,'current_password'=>$password,'extension_action'=>'rollback','extension_id'=>'addon-qa'];
installRequest('/admin/plugins',$rollback+['extension_current'=>$initialHash]);
checkInstall($getExtension()['sha256']===$upgradeHash,'Una recuperación desactualizada modificó el registro.');
$previousPackage=$fixture.'/storage/extension-packages/'.$initialHash.'/package.zip';
$goodArchive=file_get_contents($previousPackage);
file_put_contents($previousPackage,'ZIP alterado');
installRequest('/admin/plugins',$rollback+['extension_current'=>$upgradeHash]);
checkInstall($getExtension()['sha256']===$upgradeHash,'Se recuperó un ZIP anterior alterado.');
file_put_contents($previousPackage,$goodArchive);
installRequest('/admin/plugins',$rollback+['extension_current'=>$upgradeHash]);
checkInstall($getExtension()['sha256']===$initialHash && $getExtension()['published']===false,'No se pudo recuperar la versión anterior desde el panel.');
checkInstall($db->query('SELECT title,notes FROM gs_ext_addon_qa__entries')->fetch()===['title'=>'Dato conservado','notes'=>'Dato creado con la versión nueva'],'Recuperar código alteró los datos o columnas de la extensión.');
checkInstall(str_contains(installRequest('/extensions/addon-qa')['body'],'Versión 2.1.0'),'La recuperación no ejecuta el código anterior con la activación existente.');
if ($ownerEdition) checkInstall(json_decode(installRequest('/extension-catalog/index.json')['body'],true)===[],'Owner siguió distribuyendo una extensión retirada.');
$installHere($initial,$initialSignature);
checkInstall($getExtension()['sha256']===$initialHash && $getExtension()['published']===false,'Se volvió a publicar la versión antigua mediante el formulario normal.');
checkInstall($installHere($upgrade,$upgradeSignature) && $getExtension()['sha256']===$upgradeHash,'No se pudo reinstalar la última versión firmada.');
if ($ownerEdition) {
    installRequest('/admin/plugins',array_replace($rollback,['extension_action'=>'withdraw','extension_current'=>$upgradeHash]));
    checkInstall($getExtension()['sha256']===$upgradeHash && !$getExtension()['published'],'No se retiró la publicación sin cambiar la versión local.');
    checkInstall(installRequest('/extension-catalog/package/'.$upgradeHash)['status']===404,'El canal entregó un paquete retirado.');
}
