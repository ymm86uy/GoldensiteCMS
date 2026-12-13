<?php
declare(strict_types=1);
namespace App\Core;

/** Full backups reuse DatabaseBackup's consistent streaming SQL export. */
final class BackupSnapshot
{
    public const FOLDERS=['app','views','routes','config','public','vendor','modules','plugins','tools','database','storage/downloads','storage/forum','storage/social','storage/extension-packages','storage/dam'];
    public const ROOT_FILES=['composer.json','composer.lock','.env.example','index.php','release-edition.txt','release-version.txt'];

    public static function create(string $tag): string
    {
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,79}$/D',$tag)) throw new \InvalidArgumentException('Usa una etiqueta de hasta 80 letras, números, puntos, guiones o guiones bajos.');
        if (!class_exists(\ZipArchive::class)) throw new \RuntimeException('El alojamiento necesita la extensión ZIP para crear un respaldo completo.');
        // Keep a bounded budget for compression when the host permits extending it.
        if (function_exists('set_time_limit')) @set_time_limit(120);
        $root=dirname(__DIR__,2);$directory=DatabaseBackup::directory();
        $lockPath=$root.'/storage/snapshot.lock';
        if (is_link($lockPath)) throw new \RuntimeException('El bloqueo del respaldo no puede ser un enlace.');
        $lock=fopen($lockPath,'c');
        if (!$lock) throw new \RuntimeException('No se pudo preparar el bloqueo del respaldo.');
        if (!flock($lock,LOCK_EX|LOCK_NB)) { fclose($lock);throw new \RuntimeException('Otro respaldo completo está en ejecución.'); }
        $id=gmdate('Ymd_His').'_'.bin2hex(random_bytes(6));
        $path=$directory.'/release_'.$tag.'_'.$id.'.zip';$partial=$path.'.partial';$sql=$directory.'/.snapshot-'.$id.'.sql';$zip=null;
        $cleanup=static function() use (&$zip,$partial,$sql): void {
            if ($zip instanceof \ZipArchive) {
                try { $zip->unchangeAll(); $zip->close(); } catch (\Throwable) {}
                $zip=null;
            }
            if (is_file($partial)) @unlink($partial);
            if (is_file($sql)) @unlink($sql);
        };
        // A PHP execution limit can skip finally; incomplete private files still need removal.
        register_shutdown_function($cleanup);
        try {
            if (LegacyFormat::updateInProgress($root)) throw new \RuntimeException('Espera a que termine la actualización antes de crear el respaldo.');
            $version=ReleaseUpdate::version();$edition=ProductEdition::current();
            DatabaseBackup::write($sql);
            if (filesize($sql)>52428800) throw new \RuntimeException('La base supera los 50 MB que admite el restaurador SQL actual. Utiliza un respaldo del alojamiento y comprueba su recuperación.');
            $handle=fopen($partial,'xb');
            if (!$handle) throw new \RuntimeException('No se pudo preparar el ZIP privado.');
            fclose($handle);chmod($partial,0600);
            $zip=new \ZipArchive();
            if ($zip->open($partial,\ZipArchive::OVERWRITE)!==true) throw new \RuntimeException('No se pudo abrir el ZIP del respaldo.');
            $seen=[];$bytes=0;
            $add=static function(string $file,string $name) use ($zip,&$seen,&$bytes): void {
                if (!is_file($file)||is_link($file)||!preg_match('~^[A-Za-z0-9_. -]+(?:/[A-Za-z0-9_. -]+)*$~D',$name)
                    ||preg_match('~(?:^|/)\.{1,2}(?:/|$)|[. ](?:/|$)~',$name)||isset($seen[strtolower($name)])) throw new \RuntimeException('El respaldo contiene un archivo no admitido: '.$name);
                $seen[strtolower($name)]=true;$bytes+=filesize($file);
                if (count($seen)>39999||$bytes>2147480000) throw new \RuntimeException('El respaldo supera la capacidad del ensayo de recuperación: 2 GB o 40.000 archivos.');
                if (!$zip->addFile($file,$name)) throw new \RuntimeException('No se pudo incluir un archivo en el respaldo.');
            };
            $add($sql,'database_dump.sql');
            foreach(self::FOLDERS as $folder) {
                $directoryPath=$root.'/'.$folder;
                if (is_link($directoryPath)) throw new \RuntimeException('El respaldo no admite carpetas enlazadas: '.$folder);
                if (!is_dir($directoryPath)) continue;
                $files=new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(new \RecursiveDirectoryIterator($directoryPath,\FilesystemIterator::SKIP_DOTS),static fn($entry)=>!$entry->isLink()));
                foreach($files as $file) {
                    if (!$file->isFile()) continue;
                    $name=str_replace('\\','/',substr($file->getPathname(),strlen($root)+1));
                    if ($name==='config/env.php'||preg_match('~(?:^|/)(?:\.env(?:\..*)?|license-private\.pem|initial-access\.json|recovery-credentials\.json)$~i',$name)||preg_match('/(?:\.bak(?:\.php)?| - copia\.php)$/i',$name)) continue;
                    $add($file->getPathname(),$name);
                }
            }
            foreach(self::ROOT_FILES as $name) if (is_file($root.'/'.$name)) $add($root.'/'.$name,$name);
            $meta=['format'=>1,'version'=>$version,'edition'=>$edition,'created_at'=>gmdate('c'),'files'=>count($seen),'database'=>'consistent_snapshot','private_configuration'=>'restore_separately'];
            if (!$zip->addFromString('goldensite-backup.json',json_encode($meta,JSON_THROW_ON_ERROR))) throw new \RuntimeException('No se pudo incluir la información del respaldo.');
            if (!$zip->close()) throw new \RuntimeException('No se pudo finalizar el ZIP.');$zip=null;
            if (LegacyFormat::updateInProgress($root)||ReleaseUpdate::version()!==$version||ProductEdition::current()!==$edition) throw new \RuntimeException('La versión cambió durante el respaldo. Repite la copia cuando finalice la actualización.');
            if (!is_file($partial)||filesize($partial)===0||is_file($path)||!rename($partial,$path)) throw new \RuntimeException('No se pudo publicar el respaldo completo.');
            chmod($path,0600);
            return $path;
        } finally {
            $cleanup();
            flock($lock,LOCK_UN);fclose($lock);
        }
    }
}
