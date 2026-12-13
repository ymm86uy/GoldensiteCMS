<?php
// Shared identity fixtures for Booking, Academy and Events; no Dating dependency.
installFixtureLicenses(['dam','server-downloads']);
foreach(['booking','support-desk','academy','events','s3-connector'] as $businessModule){
    checkInstall(installRequest('/admin/plugins',['csrf_token'=>installCsrf(installRequest('/admin/plugins')),'action_toggle_module'=>1,'module_id'=>$businessModule,'toggle_state'=>1])['status']===200,'Activación nativa de '.$businessModule);
}
$runFixtureCli=static function(string $script) use ($fixture,$environment): array {
    $process=proc_open([PHP_BINARY,$script],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$handles,$fixture,$environment,['bypass_shell'=>true]);
    if(!is_resource($process))throw new RuntimeException('No se inicia la comprobación CLI.');
    fclose($handles[0]);$output=stream_get_contents($handles[1]);$error=stream_get_contents($handles[2]);fclose($handles[1]);fclose($handles[2]);
    return [proc_close($process),$output,$error];
};
if(!is_dir($fixture.'/storage/downloads'))mkdir($fixture.'/storage/downloads',0700,true);
$businessMemberAdminCookie=$cookie;$members=[];$memberPassword='Business_'.bin2hex(random_bytes(12));
foreach(['bob','carol'] as $memberName){
    $db->prepare("INSERT INTO users (username,email,password,role,role_id,status) VALUES (?,?,?,'user',2,'active')")->execute(['business_'.$memberName,$memberName.'@business.example.test',password_hash($memberPassword,PASSWORD_BCRYPT)]);
    $members[$memberName]=['user'=>(int)$db->lastInsertId(),'cookie'=>$fixture.'/storage/business-'.$memberName.'.cookie'];$cookie=$members[$memberName]['cookie'];
    checkInstall(installRequest('/login',['csrf_token'=>installCsrf(installRequest('/login')),'email'=>$memberName.'@business.example.test','password'=>$memberPassword])['status']===302,'Cuenta separada de ensayo '.$memberName);
}
$cookie=$businessMemberAdminCookie;
