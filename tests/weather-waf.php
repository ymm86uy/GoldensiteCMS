<?php
$login = installRequest('/login');
$token = installCsrf($login);
installRequest('/login', ['csrf_token'=>$token,'email'=>'owner@example.test','password'=>$password]);
$token = installCsrf(installRequest('/admin/settings'));
checkInstall(installRequest('/admin/settings',['csrf_token'=>$token,'admin_custom_slug'=>'Gestión central_test'])['status']===302, 'No se generó la ruta desde la frase.');
$alias = '/gestion-central_test';
checkInstall(installRequest($alias.'/settings')['status']===200 && installRequest('/admin/settings')['status']===200, 'La ruta generada y la original deben funcionar.');
checkInstall(installRequest($alias.'/settings',['admin_custom_slug'=>'otro-panel'])['status']===403, 'La ruta alternativa no verifica CSRF.');
checkInstall(installRequest($alias.'/settings',['csrf_token'=>$token,'admin_custom_slug'=>'weather-time'])['status']===422, 'Se permitió un nombre de ruta reservado.');
checkInstall(!str_contains(installRequest('/')['body'],'data-gs-weather-widget'), 'El widget aparece con el módulo desactivado.');
checkInstall(installRequest($alias.'/plugins',['csrf_token'=>$token,'action_toggle_module'=>'1','module_id'=>'weather-time','toggle_state'=>'1'])['status']===200, 'No se pudo activar el módulo gratuito.');
if (is_file($fixture.'/app/Core/MetNorwayForecast.php')) {
    $metSettings = ['csrf_token'=>$token,'position'=>'top','unit'=>'f','provider_settings'=>'1','met_enabled'=>'1','met_contact'=>'https://example.test/contacto'];
    if (getenv('GOLDENSITE_TEST_NO_WEATHER_KEY')==='1') {
        checkInstall(installRequest('/weather-time/current',['csrf_token'=>$token,'lat'=>'-34.9','lon'=>'-56.2'])['status']===503, 'MET Norway debe esperar la aceptación del administrador.');
    }
    checkInstall(installRequest($alias.'/weather-time',array_replace($metSettings,['met_contact'=>'http://example.test/contacto']))['status']===422, 'Se aceptó un contacto sin HTTPS.');
    checkInstall(installRequest($alias.'/weather-time',$metSettings)['status']===200, 'No se guardó la aceptación del servicio meteorológico.');
    $date = gmdate('Y-m-d\TH:i:s\Z',time()-600);
    $fixtureForecast = ['properties'=>['timeseries'=>[['time'=>$date,'data'=>['instant'=>['details'=>['air_temperature'=>21.5]],'next_1_hours'=>['summary'=>['symbol_code'=>'partlycloudy_day']]]]]]];
    $periods = \App\Core\MetNorwayForecast::parse(json_encode($fixtureForecast,JSON_THROW_ON_ERROR));
    $cache = $fixture.'/storage/cache/met-weather';
    mkdir($cache,0700,true);
    file_put_contents($cache.'/'.hash('sha256','-34.9,-56.2').'.json',json_encode(['expires'=>time()+3600,'periods'=>$periods],JSON_THROW_ON_ERROR));
    $met = installRequest('/weather-time/current',['csrf_token'=>$token,'lat'=>'-34.9','lon'=>'-56.2']);
    $forecast = json_decode($met['body'],true,8,JSON_THROW_ON_ERROR);
    checkInstall($met['status']===200 && ($forecast['temperature']??null)===21.5 && ($forecast['condition']??'')==='Parcialmente nublado' && isset($forecast['valid_at']), 'El pronóstico en caché no llega al visitante.');
    checkInstall(str_contains(installRequest('/')['body'],'CC BY 4.0'), 'El widget no atribuye el pronóstico a MET Norway.');
}
checkInstall(installRequest($alias.'/weather-time',['csrf_token'=>$token,'position'=>'top','unit'=>'f'])['status']===200, 'No se guardaron posición y unidad.');
$weather = installRequest('/');
checkInstall($weather['status']===200 && str_contains($weather['body'],'data-gs-weather-widget') && str_contains($weather['body'],'data-unit="f"') && str_contains($weather['body'],'/assets/weather-time.js'), 'El widget no se renderiza con su configuración.');
checkInstall(str_contains($weather['headers'],'geolocation=(self)') && str_contains(installRequest($alias.'/settings')['headers'],'geolocation=()') && !str_contains($weather['body'],'fixture-local-not-a-provider-key'), 'La política de ubicación o la clave del proveedor no están aisladas.');
checkInstall(installRequest('/weather-time/current',['lat'=>'91','lon'=>'0'])['status']===403, 'La consulta permite omitir CSRF.');
checkInstall(installRequest('/weather-time/current',['csrf_token'=>$token,'lat'=>'91','lon'=>'0'])['status']===422, 'Se aceptaron coordenadas inválidas.');
checkInstall(installRequest($alias.'/weather-time',['csrf_token'=>$token,'position'=>'shortcode','unit'=>'c'])['status']===200, 'No se guardó la posición por página.');
checkInstall(installRequest($alias.'/pages',['csrf_token'=>$token,'action'=>'create','title'=>'Clima de prueba','slug'=>'clima-de-prueba','content'=>'<p>[goldensite_weather_time]</p>','status'=>'published'])['status']===302 && str_contains(installRequest('/clima-de-prueba')['body'],'data-gs-weather-widget') && !str_contains(installRequest('/')['body'],'data-gs-weather-widget'), 'El código corto no quedó limitado a la página.');
$rule = ['csrf_token'=>$token,'action'=>'save_custom_rule','label'=>'Observación QA','path'=>'/clima-de-prueba','scope'=>'exact','method'=>'GET','mode'=>'monitor'];
checkInstall(installRequest($alias.'/waf',$rule)['status']===302, 'No se creó la regla manual.');
$rules = json_decode($db->query("SELECT setting_value FROM settings WHERE setting_key='waf_custom_rules'")->fetchColumn(), true);
$id = $rules[0]['id'];
checkInstall(installRequest('/clima-de-prueba')['status']===200 && $db->query("SELECT disposition FROM goldensite_waf_logs WHERE vector='Regla manual' ORDER BY id DESC LIMIT 1")->fetchColumn()==='MONITOR', 'Una regla de observación bloqueó o no dejó registro.');
checkInstall(installRequest($alias.'/waf',array_replace($rule,['rule_id'=>$id,'mode'=>'block']))['status']===302 && installRequest('/clima-de-prueba')['status']===403 && installRequest($alias.'/waf')['status']===200, 'La regla de bloqueo no se aplicó correctamente.');
checkInstall(installRequest($alias.'/waf',array_replace($rule,['path'=>$alias]))['status']===422, 'Una regla puede bloquear la ruta administrativa.');
checkInstall(installRequest($alias.'/waf',['csrf_token'=>$token,'action'=>'toggle_custom_rule','rule_id'=>$id])['status']===302 && installRequest('/clima-de-prueba')['status']===200, 'Pausar no retiró el bloqueo.');
checkInstall(installRequest($alias.'/waf',['csrf_token'=>$token,'action'=>'remove_custom_rule','rule_id'=>$id])['status']===302, 'No se eliminó la regla de prueba.');
installRequest('/logout',['csrf_token'=>$token]);
checkInstall(installRequest($alias.'/settings')['status']===302, 'Un invitado puede acceder a la ruta alternativa.');
installRequest('/login',['csrf_token'=>installCsrf(installRequest('/login')),'email'=>'owner@example.test','password'=>$password]);
installRequest($alias.'/settings',['csrf_token'=>installCsrf(installRequest($alias.'/settings')),'admin_custom_slug'=>'admin']);
installRequest('/logout',['csrf_token'=>installCsrf(installRequest('/admin/settings'))]);
