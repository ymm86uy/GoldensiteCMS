<?php
declare(strict_types=1);
namespace App\Core;

/** Completion evidence for the existing CLI workers. No work runs during diagnostics. */
final class WorkerStatus
{
    public const WORKERS=[
        'maintenance'=>['label'=>'Mantenimiento y respaldos','seen'=>'maintenance_worker_seen','interval'=>86400,'script'=>'maintenance.php'],
        'module'=>['label'=>'Correo y tareas de módulos','seen'=>'module_worker_seen','interval'=>900,'script'=>'module-worker.php'],
        'webhook'=>['label'=>'Webhooks','seen'=>'webhook_worker_seen','interval'=>900,'script'=>'webhook-worker.php'],
    ];
    public static function run(string $name,callable $work): ?int
    {
        if (PHP_SAPI!=='cli') throw new \LogicException('Los trabajadores solo se ejecutan desde el programador del alojamiento.');
        $definition=self::WORKERS[$name]??throw new \InvalidArgumentException('Trabajador desconocido.');
        $path=dirname(__DIR__,2).'/storage/'.($name==='maintenance'?'maintenance.lock':$name.'-worker.lock');
        if (is_link($path)) throw new \RuntimeException('El bloqueo del trabajador no puede ser un enlace.');
        $lock=fopen($path,'c');
        if (!$lock) throw new \RuntimeException('No se pudo preparar el trabajador.');
        if (!flock($lock,LOCK_EX|LOCK_NB)) { fclose($lock);return null; }
        $started=time();$last=max(0,min($started,(int)Settings::get($definition['seen'],'0')));
        $state=['format'=>1,'state'=>'running','started_at'=>$started,'finished_at'=>null,'last_success'=>$last,'processed'=>null];
        try {
            Settings::set('worker_health_'.$name,json_encode($state,JSON_THROW_ON_ERROR));
            $count=$work();
            if ($count!==null && (!is_int($count)||$count<0)) throw new \LogicException('Resultado de trabajador inválido.');
            $state=array_replace($state,['state'=>'done','finished_at'=>time(),'last_success'=>time(),'processed'=>$count]);
            Settings::writeMany(['worker_health_'.$name=>json_encode($state,JSON_THROW_ON_ERROR),$definition['seen']=>(string)$state['last_success']]);
            return $count;
        } catch (\Throwable $error) {
            $state=array_replace($state,['state'=>'failed','finished_at'=>time()]);
            try { Settings::set('worker_health_'.$name,json_encode($state,JSON_THROW_ON_ERROR)); }
            catch (\Throwable) { error_log('Worker completion evidence could not be recorded.'); }
            throw $error;
        } finally { flock($lock,LOCK_UN);fclose($lock); }
    }
    public static function report(): array
    {
        $now=time();$result=[];
        foreach(self::WORKERS as $name=>$definition) {
            $last=(int)Settings::get($definition['seen'],'0');
            if ($last<0||$last>$now) $last=0;
            $data=json_decode(Settings::get('worker_health_'.$name,''),true);
            $valid=is_array($data)&&($data['format']??null)===1&&in_array($data['state']??null,['running','done','failed'],true)
                &&is_int($data['started_at']??null)&&$data['started_at']>0&&$data['started_at']<=$now
                &&(($data['finished_at']??null)===null||(is_int($data['finished_at'])&&$data['finished_at']>=$data['started_at']&&$data['finished_at']<=$now));
            $state=$last===0?'never':($now-$last<=$definition['interval']?'ready':'old');
            if ($valid&&$data['state']==='failed') $state='failed';
            elseif ($valid&&$data['state']==='running') $state=$now-$data['started_at']<=900?'running':'unfinished';
            $result[$name]=['label'=>$definition['label'],'state'=>$state,'last_success'=>$last?:null,
                'started_at'=>$valid?$data['started_at']:null,'finished_at'=>$valid?($data['finished_at']??null):null,
                'processed'=>$valid&&is_int($data['processed']??null)&&$data['processed']>=0?$data['processed']:null];
        }
        return $result;
    }
}
