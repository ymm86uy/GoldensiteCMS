<?php
$businessAdminCookie = $cookie;
$businessCsrf = installCsrf(installRequest('/admin/academy'));
$academyPost = static fn(array $fields)=>installRequest('/admin/academy',['csrf_token'=>$businessCsrf]+$fields);
checkInstall($academyPost(['action'=>'course','title'=>'Academia de prueba','description'=>'Curso verificado'])['status']===303,'Academy no crea un curso.');
$courseId = (int)$db->query('SELECT MAX(id) FROM goldensite_academy_courses')->fetchColumn();
checkInstall($academyPost(['action'=>'publish','course'=>$courseId])['status']===422,'Academy publica cursos vacíos.');
checkInstall($academyPost(['action'=>'lesson','course'=>$courseId,'title'=>'Lección de prueba','body'=>"Lectura\nSegunda línea",'question'=>'¿Cuánto es dos más dos?','answers'=>"Tres\nCuatro",'correct'=>2])['status']===303,'Academy no guarda una lección con evaluación.');
$lessonId = (int)$db->query('SELECT MAX(id) FROM goldensite_academy_lessons')->fetchColumn();
checkInstall($academyPost(['action'=>'publish','course'=>$courseId])['status']===303,'Academy no publica un curso válido.');
$eventPost = static fn(array $fields)=>installRequest('/admin/events',['csrf_token'=>$businessCsrf]+$fields);
$eventZone = new DateTimeZone('America/Montevideo');
$eventStart = new DateTimeImmutable('+1 hour',$eventZone);
checkInstall($eventPost(['action'=>'create','title'=>'Evento de prueba','venue'=>'Sala de prueba','start'=>$eventStart->format('Y-m-d\TH:i'),'end'=>$eventStart->modify('+1 hour')->format('Y-m-d\TH:i'),'capacity'=>1])['status']===303,'No se publica un evento con aforo.');
$eventId = (int)$db->query('SELECT MAX(id) FROM goldensite_events')->fetchColumn();

$cookie = $members['bob']['cookie'];
$studentCsrf = installCsrf(installRequest('/academia?course='.$courseId));
$lessonForm = ['csrf_token'=>$studentCsrf,'action'=>'complete','course'=>$courseId,'lesson'=>$lessonId,'answer'=>2];
checkInstall(installRequest('/academia',$lessonForm)['status']===422,'Academy permite registrar avance sin inscripción.');
checkInstall(installRequest('/academia',['csrf_token'=>$studentCsrf,'action'=>'enroll','course'=>$courseId])['status']===303,'Academy no inscribe al alumno.');
checkInstall(installRequest('/academia',array_replace($lessonForm,['answer'=>1]))['status']===422,'Academy acepta una respuesta incorrecta.');
checkInstall(installRequest('/academia',$lessonForm)['status']===303,'Academy no registra la respuesta correcta.');
$certificate = $db->query('SELECT certificate FROM goldensite_academy_enrollments WHERE course_id='.$courseId)->fetchColumn();
checkInstall(is_string($certificate) && str_contains(installRequest('/academia/certificado/'.$certificate)['body'],'Certificado verificado'),'Academy no emite un certificado verificable.');
$issue = ['csrf_token'=>installCsrf(installRequest('/eventos')),'action'=>'issue','event'=>$eventId];
checkInstall(installRequest('/eventos',$issue)['status']===303,'No se emite la entrada.');
$ticketPage = installRequest('/eventos')['body'];
preg_match('~data-event-qr="[^"]+#([a-f0-9]{48})"~',$ticketPage,$ticketCode);
checkInstall(isset($ticketCode[1]),'La entrada no muestra un QR con código único.');
$cookie = $members['carol']['cookie'];
checkInstall(installRequest('/eventos',array_replace($issue,['csrf_token'=>installCsrf(installRequest('/eventos'))]))['status']===422,'Events excede el aforo.');
$cookie = $businessAdminCookie;
$checkin = ['action'=>'checkin','code'=>$ticketCode[1]];
checkInstall($eventPost($checkin)['status']===303 && $eventPost($checkin)['status']===422,'El QR no se valida o se permite usarlo dos veces.');

$mockS3 = $fixture.'/storage/s3-roundtrip.php';
file_put_contents($mockS3, <<<'PHP'
<?php
require dirname(__DIR__).'/app/bootstrap.php';
use App\Core\{Database,S3Replica};
use AsyncAws\S3\S3Client;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
foreach (['BUCKET'=>'goldensite-test-bucket','REGION'=>'us-east-1','ACCESS_KEY_ID'=>'fixture','SECRET_ACCESS_KEY'=>'fixture-secret'] as $k=>$v) putenv('GOLDENSITE_S3_'.$k.'='.$v);
$objects = [];
$damText = 'Material de prueba para DAM';
$downloadText = 'Material de prueba para Downloads';
$http = new MockHttpClient(static function(string $method,string $url,array $options) use (&$objects,$damText,$downloadText): MockResponse {
    if (!str_starts_with($url,'https://') || !str_contains(strtolower(json_encode($options['headers'])),'authorization')) throw new RuntimeException('Solicitud S3 sin firma o TLS.');
    if ($method==='PUT') {
        $body = $options['body'];
        if (!is_string($body) || str_contains($body,$damText) || str_contains($body,$downloadText)) throw new RuntimeException('La copia remota expone los datos.');
        $objects[$url] = $body;
        return new MockResponse('', ['http_code'=>200]);
    }
    return new MockResponse($objects[$url]??'', ['http_code'=>isset($objects[$url])?200:404]);
});
$client = new S3Client(['region'=>'us-east-1','accessKeyId'=>'fixture','accessKeySecret'=>'fixture-secret','sendChunkedBody'=>false],null,$http);
$service = new S3Replica($client);
$root = dirname(__DIR__);
$asset = $root.'/public/uploads/s3-test.txt';
file_put_contents($asset,$damText);
$file = 'vault_'.bin2hex(random_bytes(16)).'.bin';
$download = $root.'/storage/downloads/'.$file;
file_put_contents($download,$downloadText);
$db = Database::getInstance();
$db->execute('INSERT INTO goldensite_downloads (title,original_name,file_path,sha256) VALUES (?,?,?,?)',['S3 fixture','fixture.txt',$file,hash('sha256',$downloadText)]);
$ref = $db->lastInsertId();
$service->copy('dam','s3-test.txt');
$service->copy('downloads',$ref);
foreach ([['dam',$asset,$damText],['downloads',$download,$downloadText]] as [$library,$local,$expected]) {
    $row = $db->fetch('SELECT id FROM goldensite_s3_replicas WHERE library=?',[$library]);
    try { $service->restore((int)$row['id']); throw new RuntimeException('S3 sobrescribe un archivo existente.'); }
    catch (InvalidArgumentException) {}
    unlink($local);
    $service->restore((int)$row['id']);
    if (file_get_contents($local)!==$expected) throw new RuntimeException('S3 no restaura la copia exacta.');
}
echo 'S3 cifrado y restaurado';
PHP);
[$s3Exit,$s3Output,$s3Error] = $runFixtureCli($mockS3);
checkInstall($s3Exit===0 && str_contains($s3Output,'S3 cifrado y restaurado'),'S3 no completa la copia y restauración con transporte simulado: '.$s3Error);
