<div class="nx-stack">
    <header class="nx-console-hero"><h1>Goldensite Weather &amp; Time</h1><p>Publica un reloj local y deja que cada visitante consulte el clima de su zona.</p></header>
    <section class="nx-panel">
        <div class="nx-panel-head"><h2>Ubicación del módulo</h2><a href="<?= $e(\App\Core\AdminPath::url('/admin/plugins')) ?>">Módulos y extensiones</a></div>
        <?php if (!$active): ?><p class="nx-panel-body">Activa este módulo gratuito para configurarlo.</p><?php else: ?>
        <form method="post" class="nx-panel-body nx-stack" id="gs-weather-config">
            <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
            <?php if ($notice !== ''): ?><p role="status"><?= $e($notice) ?></p><?php endif; ?>
            <label>Posición<select name="position"><?php foreach (\App\Core\WeatherTime::POSITIONS as $key=>$label): ?><option value="<?= $e($key) ?>" <?= $position===$key?'selected':'' ?>><?= $e($label) ?></option><?php endforeach; ?></select></label>
            <label>Temperatura<select name="unit"><option value="c" <?= $unit==='c'?'selected':'' ?>>Celsius (°C)</option><option value="f" <?= $unit==='f'?'selected':'' ?>>Fahrenheit (°F)</option></select></label>
            <p class="nx-note">Para colocarlo en una página concreta, escribe <code>[goldensite_weather_time]</code> en un párrafo separado del editor visual.</p>
            <fieldset class="nx-stack"><legend>Apariencia y tamaño</legend>
                <input type="hidden" name="appearance_settings" value="1">
                <label>Formato<select name="size"><?php foreach(\App\Core\WeatherTime::SIZES as $key=>$label): ?><option value="<?= $e($key) ?>" <?= $appearance['size']===$key?'selected':'' ?>><?= $e($label) ?></option><?php endforeach ?></select></label>
                <label>Ancho máximo en píxeles<input type="number" name="width" min="240" max="1200" value="<?= $e($appearance['width']) ?>" required></label>
                <label>Tamaño del reloj en píxeles<input type="number" name="clock_size" min="18" max="64" value="<?= $e($appearance['clock_size']) ?>" required></label>
                <label>Alineación<select name="align"><?php foreach(['left'=>'Izquierda','center'=>'Centro','right'=>'Derecha'] as $key=>$label): ?><option value="<?= $key ?>" <?= $appearance['align']===$key?'selected':'' ?>><?= $label ?></option><?php endforeach ?></select></label>
                <label>Paleta<select name="palette"><?php foreach(\App\Core\WeatherTime::PALETTES as $key=>$label): ?><option value="<?= $key ?>" <?= $appearance['palette']===$key?'selected':'' ?>><?= $e($label) ?></option><?php endforeach ?></select></label>
                <div class="nx-field-grid"><?php foreach(['background'=>'Fondo propio','text'=>'Texto propio','accent'=>'Acento propio'] as $key=>$label): ?><label><?= $label ?><input type="color" name="<?= $key ?>" value="<?= $e($appearance[$key]) ?>"></label><?php endforeach ?></div>
                <p class="nx-note">Los colores propios se aplican al elegir esa paleta. Mantén suficiente contraste entre fondo y texto. El ancho se adapta a pantallas pequeñas.</p>
                <label>Animaciones del clima<select name="animation"><option value="off" <?= $appearance['animation']==='off'?'selected':'' ?>>Sin movimiento</option><option value="subtle" <?= $appearance['animation']==='subtle'?'selected':'' ?>>Movimiento suave según el clima</option></select></label>
                <p class="nx-note">Las animaciones representan los datos recibidos tras dar permiso de ubicación; no son alertas meteorológicas. No se muestran destellos y se respeta el movimiento reducido.</p>
            </fieldset>
            <fieldset class="nx-stack">
                <legend>Pronóstico sin clave</legend>
                <input type="hidden" name="provider_settings" value="1">
                <label>Página pública de contacto<input type="url" name="met_contact" maxlength="240" value="<?= $e($contact) ?>" placeholder="https://tusitio.com/contacto"></label>
                <p class="nx-note">En una prueba local, introduce la dirección HTTPS pública real de tu negocio. Una dirección de tu PC como http://127.0.0.1 no identifica al sitio ante el proveedor. Activar el módulo habilita el reloj; el pronóstico requiere configurar un proveedor y aceptar sus condiciones.</p>
                <p class="nx-note">MET Norway usa esta dirección para identificar al sitio. Revisa sus <a href="https://api.met.no/doc/TermsOfService">condiciones de uso</a> antes de activar el servicio.</p>
                <label><input type="checkbox" name="met_enabled" value="1" <?= $provider==='met'?'checked':'' ?>> He leído y acepto las condiciones de MET Norway. Activar el pronóstico.</label>
            </fieldset>
            <button class="nx-btn primary">Guardar configuración</button>
        </form>
        <?php endif; ?>
    </section>
    <?php if($active): ?><section class="nx-panel"><div class="nx-panel-head"><h2>Vista previa de apariencia</h2></div><div class="nx-panel-body">
        <label>Clima de ejemplo<select data-gs-weather-example><?php foreach(['rain'=>'Lluvia','wind'=>'Viento','storm'=>'Tormenta','snow'=>'Nieve','sun'=>'Despejado','cloud'=>'Nubes','fog'=>'Niebla'] as $key=>$label): ?><option value="<?= $key ?>"><?= $label ?></option><?php endforeach ?></select></label>
        <p class="nx-note">Datos de ejemplo para comprobar el diseño; no se consulta ni se solicita tu ubicación. Guarda para aplicar los cambios al sitio.</p>
        <?php $weatherPreview=true;require dirname(__DIR__).'/partials/weather_time.php'; ?>
    </div></section><link rel="stylesheet" href="/assets/weather-time.css?v=2"><script src="/assets/weather-time.js?v=2" defer></script><?php endif ?>
    <section class="nx-panel"><div class="nx-panel-head"><h2>Servicio meteorológico</h2></div><div class="nx-panel-body">
        <p><?= match ($provider) { 'met'=>'MET Norway activo. Puedes probar el pronóstico desde el sitio.', 'openweather'=>'OpenWeather activo con la clave que ya está configurada.', default=>'El reloj está disponible. Activa MET Norway arriba para habilitar el pronóstico sin clave.' } ?></p>
        <p class="nx-note">El navegador pide permiso al pulsar el botón. Con MET Norway, el servidor comparte coordenadas aproximadas y reutiliza el pronóstico por zona sin vincularlo con cuentas.</p>
    </div></section>
</div>
