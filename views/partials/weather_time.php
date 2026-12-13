<?php
$weatherEscape=\App\Core\ConsoleView::escape(...);
$weatherPreview=$weatherPreview??false;
$weatherStyle='--weather-width:'.$appearance['width'].'px;--weather-clock:'.$appearance['clock_size'].'px;--weather-custom-bg:'.$appearance['background'].';--weather-custom-ink:'.$appearance['text'].';--weather-custom-accent:'.$appearance['accent'].';--weather-custom-button-ink:'.\App\Core\AdminTheme::contrast($appearance['accent']);
?>
<aside class="gs-weather" aria-label="Hora local y clima" data-gs-weather-widget data-unit="<?= \App\Core\Settings::get('weather_time_unit')==='f'?'f':'c' ?>" data-size="<?= $weatherEscape($appearance['size']) ?>" data-align="<?= $weatherEscape($appearance['align']) ?>" data-palette="<?= $weatherEscape($appearance['palette']) ?>" data-animation="<?= $weatherEscape($appearance['animation']) ?>" data-effect="<?= $weatherPreview?'rain':'none' ?>" <?= $weatherPreview?'data-gs-weather-preview':'' ?> style="<?= $weatherEscape($weatherStyle) ?>">
    <span class="gs-weather-scene" aria-hidden="true"><i></i><b></b></span>
    <div class="gs-weather-clock"><span>Hora local</span><time data-gs-clock>—</time><small data-gs-zone></small></div>
    <div class="gs-weather-conditions">
        <p data-gs-weather-status role="status"><?= $weatherPreview?'Vista previa · 18 °C · Lluvia':match ($provider) { 'met'=>'Consulta el pronóstico local.', 'openweather'=>'Consulta las condiciones actuales.', default=>'Clima sin configurar.' } ?></p>
        <?php if (!$weatherPreview): ?>
            <button type="button" data-gs-weather-request data-provider-ready="<?= $provider!==null?'1':'0' ?>" data-csrf="<?= $weatherEscape(\App\Core\Csrf::generate()) ?>">Ver clima de mi zona</button>
        <?php endif; ?>
        <?php if ($provider !== null && !$weatherPreview): ?>
            <small>La consulta usa tu ubicación aproximada solo si das permiso.</small>
            <details class="gs-weather-credit"><summary>Datos y privacidad</summary>
            <?php if ($provider === 'met'): ?>
                <small>Se comparte una ubicación aproximada con MET Norway. Pronóstico de <a href="https://api.met.no/weatherapi/locationforecast/2.0/documentation">MET Norway</a> (<a href="https://creativecommons.org/licenses/by/4.0/">CC BY 4.0</a>). Condiciones traducidas.</small>
            <?php else: ?>
                <small>Se comparte una ubicación aproximada con <a href="https://openweathermap.org/">OpenWeather</a>.</small>
            <?php endif; ?>
            </details>
        <?php endif; ?>
    </div>
</aside>
