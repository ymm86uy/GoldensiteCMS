<section class="nx-panel" id="trabajadores" aria-labelledby="trabajadores-titulo">
    <div class="nx-panel-head"><h2 id="trabajadores-titulo">Trabajadores automáticos</h2></div>
    <div class="nx-panel-body nx-stack"><p>Resultados registrados por las tareas programadas del alojamiento. Una ejecución completada no demuestra que el programador continúe activo ni que todos los mensajes hayan llegado a sus destinatarios.</p>
        <?php $workerLabels=['never'=>'Sin ejecución registrada','ready'=>'Ejecución reciente','old'=>'Última ejecución antigua','running'=>'En ejecución','failed'=>'La ejecución falló','unfinished'=>'Revisar ejecución sin cierre'];foreach($workers as $workerId=>$worker): ?>
        <article class="nx-form-field" data-worker-health="<?= $e($workerId) ?>"><h3><?= $e($worker['label']) ?></h3><p><span class="nx-pill <?= $worker['state']==='ready'?'good':'' ?>"><?= $e($workerLabels[$worker['state']]) ?></span></p>
            <p>Última finalización correcta: <?= $worker['last_success']?$e(gmdate('Y-m-d H:i',$worker['last_success']).' UTC'):'sin registro' ?>.</p>
            <?php if($worker['processed']!==null): ?><p>Tareas examinadas en la última ejecución: <?= (int)$worker['processed'] ?>.</p><?php endif ?>
            <?php if(in_array($worker['state'],['failed','unfinished'],true)): ?><p>Revisa el registro privado del trabajador en el alojamiento antes de repetirlo. Los reintentos de entregas inciertas se revisan en la lista de tareas.</p><?php endif ?>
        </article>
        <?php endforeach ?>
        <details><summary>Programación en el alojamiento</summary><p>En el programador de tu alojamiento, configura estos comandos utilizando la ruta y el ejecutable PHP de esta instalación. Para módulos y webhooks, una ejecución cada minuto; para mantenimiento, una ejecución diaria. Comprueba después la fecha de finalización en esta pantalla.</p><ul><?php foreach(\App\Core\WorkerStatus::WORKERS as $definition): ?><li><?= $e($definition['label']) ?>: <code>php tools/<?= $e($definition['script']) ?></code></li><?php endforeach ?></ul></details>
    </div>
</section>
