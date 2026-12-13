<?php
// Local protocol fixture. It classifies only the two test markers below.
if (PHP_SAPI!=='cli') exit(1);
$port=filter_var($argv[1]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1024,'max_range'=>65535]]);
if (!$port) exit(1);
$listener=stream_socket_server('tcp://127.0.0.1:'.$port);
if (!$listener) exit(1);
function receive($socket,int $size): string
{
    $data='';
    while (strlen($data)<$size && ($part=fread($socket,$size-strlen($data)))!==false && $part!=='') $data.=$part;
    return $data;
}
while ($socket=@stream_socket_accept($listener,60)) {
    stream_set_timeout($socket,5);
    $command=stream_get_line($socket,32,"\0");
    if ($command==='zVERSION') fwrite($socket,"ClamAV fixture/12345/fixture date\0");
    if ($command==='zINSTREAM') {
        $prefix='';
        while (strlen($length=receive($socket,4))===4) {
            $size=unpack('N',$length)[1];
            if ($size===0) break;
            if ($size>65536) break;
            $chunk=receive($socket,$size);
            $prefix=substr($prefix.$chunk,0,24);
            if (strlen($chunk)!==$size) break;
        }
        $reply=match($prefix) {
            'FIXTURE_REJECT'=>'stream: Fixture.Test FOUND',
            'FIXTURE_ERROR'=>'stream: Fixture error ERROR',
            default=>'stream: OK',
        };
        fwrite($socket,$reply."\0");
    }
    fclose($socket);
}
