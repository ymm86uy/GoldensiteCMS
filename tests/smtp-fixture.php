<?php
if (PHP_SAPI!=='cli') { http_response_code(404);exit(1); }
$state=$argv[1]??'';
if (!is_dir(dirname($state))) throw new RuntimeException('Almacén de prueba inválido.');
$socket=stream_socket_server('tcp://127.0.0.1:0',$code,$error);
if (!$socket) throw new RuntimeException('No se inicia SMTP local.');
$address=stream_socket_get_name($socket,false);$port=(int)substr(strrchr($address,':'),1);
file_put_contents($state,json_encode(['port'=>$port,'recipients'=>[]],JSON_THROW_ON_ERROR));
$client=stream_socket_accept($socket,40);
if (!$client) { fclose($socket);exit(1); }
stream_set_timeout($client,10);fwrite($client,"220 fixture.local ESMTP\r\n");$recipients=[];$data=false;$lines=0;$message='';$capture=($argv[2]??'')==='capture';
while(($line=fgets($client,8192))!==false&&++$lines<10000) {
    if ($data) { if (rtrim($line,"\r\n")==='.') { $data=false;fwrite($client,"250 queued locally\r\n"); }elseif ($capture&&strlen($message)<2097152) $message.=$line;continue; }
    if (preg_match('/^(?:EHLO|HELO) /i',$line)) fwrite($client,"250 fixture.local\r\n");
    elseif (str_starts_with(strtoupper($line),'MAIL FROM:')) fwrite($client,"250 sender accepted\r\n");
    elseif (preg_match('/^RCPT TO:<([^>]+)>/i',$line,$match)) { $recipients[]=$match[1];fwrite($client,"250 recipient accepted\r\n"); }
    elseif (rtrim(strtoupper($line))==='DATA') { $data=true;fwrite($client,"354 end with dot\r\n"); }
    elseif (rtrim(strtoupper($line))==='QUIT') { fwrite($client,"221 bye\r\n");break; }
    else fwrite($client,"250 ok\r\n");
}
file_put_contents($state,json_encode(['port'=>$port,'recipients'=>$recipients],JSON_THROW_ON_ERROR));fclose($client);fclose($socket);
if ($capture) file_put_contents($state.'.eml',$message);
