<?php
$blockRows=$g['block_rows']??[];
$actionEditor=static function(array $button,string $prefix,string $index)use($e):void { ?>
<fieldset data-studio-action><legend>Botón</legend><label>Texto<input data-action-field="text" name="<?= $e($prefix) ?>[<?= $index ?>][text]" maxlength="80" value="<?= $e($button['text']??'') ?>"></label><label>Enlace<input data-action-field="url" name="<?= $e($prefix) ?>[<?= $index ?>][url]" maxlength="255" value="<?= $e($button['url']??'') ?>" placeholder="/contacto"></label><div class="nx-field-grid"><?php foreach(\App\Core\StudioBlocks::BUTTON_OPTIONS as $key=>$options): ?><label><?= ['style'=>'Estilo','size'=>'Tamaño','corners'=>'Esquinas'][$key] ?><select data-action-field="<?= $key ?>" name="<?= $e($prefix) ?>[<?= $index ?>][<?= $key ?>]"><?php foreach($options as $value=>$label): ?><option value="<?= $value ?>"<?= ($button[$key]??array_key_first($options))===$value?' selected':'' ?>><?= $label ?></option><?php endforeach ?></select></label><?php endforeach ?></div><button type="button" class="nx-btn small" data-action-remove>Quitar botón</button></fieldset>
<?php };
$buttonsEditor=static function(string $prefix,array $buttons)use($e,$actionEditor):void { ?>
<details data-studio-actions data-action-prefix="<?= $e($prefix) ?>" data-action-limit="<?= \App\Core\StudioBlocks::MAX_BUTTONS ?>"><summary>Botones adicionales y estilos</summary><div class="nx-stack" data-action-list><?php foreach($buttons as $i=>$button)$actionEditor($button,$prefix,(string)$i); ?></div><button type="button" class="nx-btn small" data-action-add>Añadir botón</button><p class="nx-note" data-action-status role="status">Hasta <?= \App\Core\StudioBlocks::MAX_BUTTONS ?> botones por grupo. Los colores siguen el tema; completa texto y enlace antes de publicar.</p><template data-action-template><?php $actionEditor([],$prefix,'__ACTION__'); ?></template></details>
<?php };
$blockRowEditor=static function(array $row,string $index)use($e,$imageSelect,$buttonsEditor):void { $row+=\App\Core\StudioBlocks::defaults(); ?>
<details class="gs-block-editor" data-block-row open><summary><strong data-block-label><?= $e($row['title']?:'Fila de bloques') ?></strong><button type="button" class="nx-btn small gs-block-drag" data-block-drag draggable="true" aria-label="Arrastrar esta fila para cambiar su orden">⠿</button><span aria-hidden="true">＋</span></summary><div class="nx-stack">
<div class="nx-actions"><button type="button" class="nx-btn small" data-block-move="up">Subir</button><button type="button" class="nx-btn small" data-block-move="down">Bajar</button><button type="button" class="nx-btn small" data-block-copy>Duplicar fila</button><button type="button" class="nx-btn small" data-block-remove>Quitar fila</button></div>
<label>Nombre de la sección<input data-block-field="title" name="block_rows[<?= $index ?>][title]" maxlength="180" value="<?= $e($row['title']) ?>"></label>
<div class="nx-field-grid">
<?php foreach(['columns'=>'Columnas','layout'=>'Composición visual','image_ratio'=>'Proporción de imágenes en tarjetas','image_fit'=>'Ajuste de imágenes','image_focus'=>'Punto de enfoque','effect'=>'Entrada y desplazamiento','tempo'=>'Ritmo de animación','hover'=>'Al pasar el mouse','align'=>'Alineación','spacing'=>'Separación','radius'=>'Esquinas'] as $key=>$label): $options=\App\Core\StudioBlocks::OPTIONS[$key]; ?>
<label><?= $label ?><select data-block-field="<?= $key ?>" name="block_rows[<?= $index ?>][<?= $key ?>]"><?php foreach($options as $value=>$text): ?><option value="<?= $e((string)$value) ?>"<?= $row[$key]===(string)$value?' selected':'' ?>><?= $e($text) ?></option><?php endforeach; ?></select></label><?php endforeach; ?></div>
<p class="nx-note">Las columnas se apilan en móvil. Reducir su cantidad conserva las que ocultes; puedes recuperarlas aumentando la cantidad.</p>
<p class="nx-note">La proporción se aplica a tarjetas y al diseño lateral. La imagen protagonista se adapta al contenido y usa una capa oscura para mantener legible el texto. El ajuste «Mostrar completa» conserva toda la imagen; el enfoque controla el recorte al rellenar.</p>
<div class="gs-block-map" aria-label="Elegir columna"><?php for($mapColumn=0;$mapColumn<4;$mapColumn++): ?><button type="button" class="gs-block-slot" data-block-focus="<?= $mapColumn ?>"<?= $mapColumn>=(int)$row['columns']?' hidden':'' ?>>Columna <?= $mapColumn+1 ?></button><?php endfor; ?></div>
<?php foreach($row['cells'] as $cellIndex=>$cell): ?><fieldset data-block-cell="<?= $cellIndex ?>"<?= $cellIndex>=(int)$row['columns']?' hidden':'' ?>><legend>Columna <?= $cellIndex+1 ?></legend>
<button type="button" class="nx-btn small" data-block-pick-cell>Seleccionar contenido para mover</button>
<label>Encabezado<input data-block-cell-field="title" name="block_rows[<?= $index ?>][cells][<?= $cellIndex ?>][title]" maxlength="180" value="<?= $e($cell['title']) ?>" placeholder="Tu encabezado"></label>
<label>Texto<textarea data-block-cell-field="text" name="block_rows[<?= $index ?>][cells][<?= $cellIndex ?>][text]" rows="3" maxlength="1500"><?= $e($cell['text']) ?></textarea></label>
<label>Imagen de tu biblioteca<?= $imageSelect('block_rows['.$index.'][cells]['.$cellIndex.'][image]',$cell['image']) ?></label>
<label>Descripción de la imagen<input data-block-cell-field="alt" name="block_rows[<?= $index ?>][cells][<?= $cellIndex ?>][alt]" maxlength="200" value="<?= $e($cell['alt']) ?>"></label>
<label>Texto del botón (opcional)<input data-block-cell-field="cta" name="block_rows[<?= $index ?>][cells][<?= $cellIndex ?>][cta]" maxlength="80" value="<?= $e($cell['cta']) ?>"></label>
<label>Destino del botón<input data-block-cell-field="url" name="block_rows[<?= $index ?>][cells][<?= $cellIndex ?>][url]" maxlength="255" value="<?= $e($cell['url']) ?>" placeholder="/contacto"></label>
</fieldset><?php endforeach; ?><?php $buttonsEditor('block_rows['.$index.'][buttons]',$row['buttons']); ?></div></details>
<?php }; ?>
<section class="gs-edit-card nx-stack" id="studio-blocks" data-block-workspace>
<link rel="stylesheet" href="/assets/admin/studio-blocks.css">
<div class="nx-kicker">GOLDENSITE / ESTUDIO POR BLOQUES</div><h2>Construye a tu manera.</h2>
<p class="nx-note">Encabezado, navegación y filas editables. Comparte el guardado, medios, historial y publicación del Estudio. Estos controles no cambian tu portada hasta que publiques.</p>
<label>Identidad visual<select name="follow_theme"><option value="1"<?= ($g['follow_theme']??'0')==='1'?' selected':'' ?>>Seguir el tema elegido en Identidad visual</option><option value="0"<?= ($g['follow_theme']??'0')==='0'?' selected':'' ?>>Usar los colores del diseño del Estudio</option></select></label>
<div class="nx-actions"><a class="nx-btn small" href="<?= $e(\App\Core\AdminPath::url('/admin/themes')) ?>" target="_blank" rel="noopener">Gestionar temas</a><a class="nx-btn small" href="#gs-brand">Marca y encabezado</a><a class="nx-btn small" href="#gs-sections">Biblioteca de secciones</a></div>
<label>Distribución del encabezado<select name="header_layout"><option value="spread"<?= ($g['header_layout']??'spread')==='spread'?' selected':'' ?>>Marca y menú a los lados</option><option value="center"<?= ($g['header_layout']??'spread')==='center'?' selected':'' ?>>Marca y menú centrados</option></select></label>
<label>Encabezado al desplazarse<select name="header_sticky"><option value="0"<?= ($g['header_sticky']??'0')==='0'?' selected':'' ?>>Normal</option><option value="1"<?= ($g['header_sticky']??'0')==='1'?' selected':'' ?>>Mantener visible</option></select></label>
<label>Menú principal<select name="navigation_source"><option value="composition"<?= ($g['navigation_source']??'composition')==='composition'?' selected':'' ?>>Secciones del diseño</option><option value="menus"<?= ($g['navigation_source']??'composition')==='menus'?' selected':'' ?>>Enlaces administrados en Navegación</option></select></label>
<a href="<?= $e(\App\Core\AdminPath::url('/admin/menus')) ?>" target="_blank" rel="noopener">Editar los enlaces del menú</a>
<div data-block-rows><?php foreach($blockRows as $index=>$row)$blockRowEditor($row,(string)$index); ?></div>
<button class="nx-btn primary" type="button" data-block-add>Añadir fila de bloques</button><p data-block-message role="status" class="nx-note">Hasta 12 filas, con una a cuatro columnas por fila. Los efectos respetan la preferencia de movimiento reducido.</p>
<button type="button" class="nx-btn small" data-block-undo-remove disabled>Recuperar última fila retirada</button>
<button type="button" class="nx-btn small" data-block-cancel-cell hidden>Cancelar movimiento de contenido</button>
<template data-block-template><?php $blockRowEditor(\App\Core\StudioBlocks::defaults(),'__ROW__'); ?></template>
</section>
<script src="/assets/admin/studio-blocks.js" defer></script>
