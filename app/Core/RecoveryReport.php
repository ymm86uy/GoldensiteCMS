<?php
namespace App\Core;

final class RecoveryReport
{
    public static function record(array $report): void
    {
        if (!self::valid($report)) throw new \InvalidArgumentException('Informe de ensayo inválido.');
        $archive=dirname(__DIR__,2).'/storage/backups/'.$report['backup'];
        if (!is_file($archive)||is_link($archive)||!hash_equals($report['sha256'],hash_file('sha256',$archive))) throw new \InvalidArgumentException('El informe no corresponde al ZIP de respaldo local.');
        $prior=self::verified();
        if ($prior&&$report['time']<$prior['time']) throw new \InvalidArgumentException('Ya hay un ensayo posterior registrado.');
        Settings::set('last_recovery_drill',json_encode($report,JSON_THROW_ON_ERROR));
    }
    public static function exclusiveDatabaseGrants(array $grants,string $database): bool
    {
        $schemaFound=false;
        foreach($grants as $grant) {
            if (!is_string($grant)||str_contains($grant,'WITH GRANT OPTION')) return false;
            if (str_starts_with($grant,'GRANT USAGE ON *.* TO ')) continue;
            if (!preg_match('~^GRANT [A-Z_, ()]+ ON `((?:[^`]|``)+)`\.\* TO ~',$grant,$match)) return false;
            $pattern=str_replace('``','`',$match[1]);$literal='';
            for($i=0;$i<strlen($pattern);$i++) {
                if ($pattern[$i]==='\\') {
                    if (!isset($pattern[$i+1])||!in_array($pattern[$i+1],['_','%','\\'],true)) return false;
                    $literal.=$pattern[++$i];
                } elseif (in_array($pattern[$i],['_','%'],true)) return false;
                else $literal.=$pattern[$i];
            }
            if ($literal!==$database) return false;
            $schemaFound=true;
        }
        return $schemaFound;
    }
    public static function latestBackup(): ?array
    {
        $latest=null;
        foreach (glob(dirname(__DIR__,2).'/storage/backups/*')?:[] as $file) {
            if (!is_file($file) || is_link($file) || !preg_match('/\.(zip|sql)$/D',basename($file)) || filesize($file)===0) continue;
            $time=filemtime($file);
            if ($time && $time>($latest['time']??0)) $latest=['file'=>basename($file),'time'=>$time];
        }
        return $latest;
    }

    public static function verified(): ?array
    {
        $report=json_decode(Settings::get('last_recovery_drill',''),true);
        return is_array($report) && self::valid($report)?$report:null;
    }

    public static function valid(array $report): bool
    {
        return ($report['format']??null)===1 && is_int($report['time']??null) && $report['time']>0 && $report['time']<=time()
            && is_string($report['backup']??null) && preg_match('/^release_[a-zA-Z0-9_.-]+\.zip$/D',$report['backup'])===1
            && is_string($report['sha256']??null) && preg_match('/^[a-f0-9]{64}$/D',$report['sha256'])===1
            && ($report['checks']??null)===['database'=>true,'files'=>true,'admin_login'=>true];
    }

    public static function coverage(?array $backup,?array $report): array
    {
        if (!$backup) return ['ok'=>false,'detail'=>'No hay un respaldo local disponible.'];
        if (!$report || !self::valid($report)) return ['ok'=>false,'detail'=>'Todavía no hay un ensayo aislado registrado.'];
        if ($backup['file']!==$report['backup'] || $backup['time']>$report['time']) {
            return ['ok'=>false,'detail'=>'El respaldo más reciente todavía no tiene un ensayo registrado.'];
        }
        if (time()-$report['time']>30*86400) return ['ok'=>false,'detail'=>'El último ensayo tiene más de 30 días. Repite la comprobación.'];
        return ['ok'=>true,'detail'=>'Último respaldo probado con base de datos, archivos y acceso al panel.'];
    }
}
