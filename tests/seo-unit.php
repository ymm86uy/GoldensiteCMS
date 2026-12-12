<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/vendor/autoload.php';
use App\Core\SeoTrackerEngine as Seo;
$checks=0;$verify=static function(bool $ok,string $label)use(&$checks){if(!$ok)throw new RuntimeException($label);$checks++;};
foreach(['','javascript:alert(1)','https://user:pass@example.com','https://user@example.com','https://example.com/path','https://example.com/?x=1',"https://example.com\r\nLocation:x",'https://example.com/#x','https://example.com\\@evil.test'] as $url)$verify(Seo::baseUrl($url)===null,'Origen inválido rechazado');
$verify(Seo::baseUrl('https://Example.com:443/')==='https://example.com','Origen normalizado');
$verify(Seo::baseUrl('http://127.0.0.1:18156')==='http://127.0.0.1:18156','Puerto local conservado');
$verify(Seo::canonicalUrl('/contacto?utm_source=test','https://goldensitecms.com')==='https://goldensitecms.com/contacto','Canonical sin seguimiento');
foreach(['//evil.test','https://evil.test/',"/x\r\nLocation:x",'/x\\evil'] as $uri)$verify(Seo::canonicalUrl($uri,'https://goldensitecms.com')===null,'Destino manipulado rechazado');
$request=['HTTP_HOST'=>'www.goldensitecms.com','REQUEST_URI'=>'/modulos?from=test','REQUEST_METHOD'=>'GET','HTTPS'=>'on','REMOTE_ADDR'=>'198.51.100.1'];
$verify(Seo::redirectTarget($request,'https://goldensitecms.com')==='https://goldensitecms.com/modulos?from=test','www a dominio principal, ruta y consulta conservadas');
$request['HTTP_HOST']='goldensitecms.com';$verify(Seo::redirectTarget($request,'https://goldensitecms.com')===null,'Sin bucle en dominio principal');
$request['HTTPS']='off';$verify(Seo::redirectTarget($request,'https://goldensitecms.com')==='https://goldensitecms.com/modulos?from=test','HTTP a HTTPS');
$request['HTTP_X_FORWARDED_PROTO']='https';$verify(Seo::redirectTarget($request,'https://goldensitecms.com')!==null,'Cabecera proxy no confiable ignorada');
putenv('GOLDENSITE_TRUSTED_PROXIES=198.51.100.1');$verify(Seo::redirectTarget($request,'https://goldensitecms.com')===null,'Proxy explícitamente confiable');putenv('GOLDENSITE_TRUSTED_PROXIES=');
$request['HTTP_HOST']='evil.test';$verify(Seo::redirectTarget($request,'https://goldensitecms.com')===null,'Host ajeno no controla la redirección');
$request['HTTP_HOST']='www.goldensitecms.com';$request['REQUEST_METHOD']='POST';$verify(Seo::redirectTarget($request,'https://goldensitecms.com')===null,'No se reenvían credenciales o cargas POST');
$request['REQUEST_METHOD']='HEAD';$verify(Seo::redirectTarget($request,'https://goldensitecms.com')!==null,'HEAD usa el mismo destino');
$request['HTTP_HOST']='127.0.0.1:18156';$verify(Seo::redirectTarget($request,'http://127.0.0.1:18156')===null,'Instalación local no redirige');
putenv('APP_URL=https://goldensitecms.com');$html='<html><head><title>Prueba</title></head><body>Contenido</body></html>';$once=Seo::decorateCanonical($html,'/contacto');$twice=Seo::decorateCanonical($once,'/contacto');$verify($once===$twice&&substr_count($once,'rel="canonical"')===1,'Canonical sin duplicación');$verify(str_contains($once,'https://goldensitecms.com/contacto'),'Canonical usa origen configurado');
echo json_encode(['checks'=>$checks,'result'=>'ok'],JSON_PRETTY_PRINT).PHP_EOL;
