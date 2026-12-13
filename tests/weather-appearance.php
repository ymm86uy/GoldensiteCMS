<?php
// Uses the native installer harness and its disposable database, never production.
use App\Core\WeatherTime;
$paths=['app/Core/WeatherTime.php','app/Core/MetNorwayForecast.php','app/Controllers/WeatherTimeController.php','views/admin/weather_time.php','views/partials/weather_time.php','public/assets/weather-time.css','public/assets/weather-time.js'];
foreach($paths as $path)checkInstall(copy($root.'/'.$path,$fixture.'/'.$path),'Módulo existente actualizado: '.$path);
require __DIR__.'/weather-waf.php';
checkInstall(installRequest('/login',['csrf_token'=>installCsrf(installRequest('/login')),'email'=>'owner@example.test','password'=>$password])['status']===302,'Acceso para configuración visual');
$screen=installRequest('/admin/weather-time');$csrf=installCsrf($screen);
checkInstall(str_contains($screen['body'],'Vista previa de apariencia')&&str_contains($screen['body'],'data-gs-weather-preview'),'Vista previa nativa sin otro widget');
$form=WeatherTime::APPEARANCE+['csrf_token'=>$csrf,'appearance_settings'=>'1','position'=>'bottom','unit'=>'c'];
checkInstall(installRequest('/admin/weather-time',array_diff_key($form,['csrf_token'=>1]))['status']===403,'CSRF en apariencia');
checkInstall(installRequest('/admin/weather-time',$form)['status']===200,'Guardado de apariencia compacta');
$setting=static function($key)use($db){$q=$db->prepare('SELECT setting_value FROM settings WHERE setting_key=?');$q->execute([$key]);return $q->fetchColumn();};
checkInstall($setting('weather_time_width')==='420'&&$setting('weather_time_size')==='compact','Persistencia del ancho y formato');
foreach(['width'=>['239','1201','420;position:fixed','420.2',[]],'clock_size'=>['0','65','28px'],'background'=>['red','#fff','#ffffff;display:none',[]],'text'=>['#12345g'],'accent'=>['url(https://example.test)'],'palette'=>['unknown',[]],'animation'=>['flash',[]],'size'=>['giant'],'align'=>['fixed']] as $key=>$badValues){foreach($badValues as $bad){$response=installRequest('/admin/weather-time',array_replace($form,[$key=>$bad]));checkInstall($response['status']===422,'Rechazo de apariencia insegura: '.$key);checkInstall($setting('weather_time_width')==='420','Los datos inválidos no cambian parcialmente la configuración');}}
$custom=array_replace($form,['width'=>'320','clock_size'=>'24','palette'=>'custom','background'=>'#223344','text'=>'#f1f7f9','accent'=>'#ffcc00','align'=>'right','animation'=>'off']);
checkInstall(installRequest('/admin/weather-time',$custom)['status']===200,'Colores y tamaño propios guardados');
$home=installRequest('/');checkInstall(str_contains($home['body'],'--weather-width:320px')&&str_contains($home['body'],'--weather-clock:24px')&&str_contains($home['body'],'data-palette="custom"')&&str_contains($home['body'],'data-align="right"')&&str_contains($home['body'],'data-animation="off"'),'Apariencia aplicada al frontend');
checkInstall(substr_count($home['body'],'data-gs-weather-widget')===1&&substr_count($home['body'],'/assets/weather-time.js')===1,'Un widget y una carga de recursos');
checkInstall(!str_contains($home['body'],'data-gs-weather-preview'),'La simulación queda solo en administración');
checkInstall(installRequest('/admin/weather-time',['csrf_token'=>$csrf,'position'=>'top','unit'=>'f'])['status']===200&&$setting('weather_time_width')==='320','Formularios anteriores conservan la apariencia');
foreach(['rain'=>'rain','lluvia'=>'rain','lightrainandthunder'=>'storm','Tormenta eléctrica'=>'storm','snow'=>'snow','Aguanieve'=>'snow','partlycloudy'=>'cloud','fog'=>'fog','clearsky'=>'sun','Estado del cielo sin datos'=>'none'] as $condition=>$effect)checkInstall(WeatherTime::effect($condition)===$effect,'Clasificación segura: '.$condition);
checkInstall(WeatherTime::effect('clearsky',10.0)==='wind'&&WeatherTime::effect('rain',10.0)==='rain','Viento y prioridad de precipitación');
foreach([null,'10',INF,-1,151] as $invalid)checkInstall(WeatherTime::windSpeed($invalid)===null,'Viento no válido no se inventa');
$date=gmdate('Y-m-d\TH:i:s\Z',time()-60);
$forecast=['properties'=>['timeseries'=>[['time'=>$date,'data'=>['instant'=>['details'=>['air_temperature'=>18.5,'wind_speed'=>10.0]],'next_1_hours'=>['summary'=>['symbol_code'=>'clearsky_day']]]]]]];
$periods=App\Core\MetNorwayForecast::parse(json_encode($forecast));checkInstall($periods[0]['effect']==='wind'&&$periods[0]['wind_speed']===10.0,'Viento del proveedor reutilizado');
$cache=$fixture.'/storage/cache/met-weather';file_put_contents($cache.'/'.hash('sha256','40.0,10.0').'.json',json_encode(['expires'=>time()+3600,'periods'=>$periods]));
$answer=installRequest('/weather-time/current',['csrf_token'=>$csrf,'lat'=>'40.0','lon'=>'10.0']);$data=json_decode($answer['body'],true);checkInstall($answer['status']===200&&$data['effect']==='wind'&&(float)$data['wind_speed']===10.0,'El endpoint entrega efecto y viento sin exponer credenciales');
checkInstall(!preg_match('/PHP (?:Warning|Fatal error)|PDOException|Deprecated:/',file_get_contents($log)),'Sin errores en el registro HTTP');
