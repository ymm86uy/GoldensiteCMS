(() => {
    const widgets = [...document.querySelectorAll('[data-gs-weather-widget]')];
    if (!widgets.length) return;
    const effects = ['none', 'sun', 'cloud', 'rain', 'snow', 'storm', 'wind', 'fog'];
    const locale = document.documentElement.lang || 'es';
    const clock = new Intl.DateTimeFormat(locale, { hour: '2-digit', minute: '2-digit' });
    const zone = clock.resolvedOptions().timeZone?.replaceAll('_', ' ').replaceAll('/', ' / ') || '';
    const tick = () => {
        const now = new Date();
        for (const widget of widgets) {
            const time = widget.querySelector('[data-gs-clock]');
            if (!time) continue;
            time.dateTime = now.toISOString();
            time.textContent = clock.format(now);
        }
    };
    tick();
    setInterval(tick, 30000);
    for (const widget of widgets) {
        const zoneLabel = widget.querySelector('[data-gs-zone]');
        if (zoneLabel) zoneLabel.textContent = zone;
        const button = widget.querySelector('[data-gs-weather-request]');
        const status = widget.querySelector('[data-gs-weather-status]');
        button?.addEventListener('click', () => {
            if (button.dataset.providerReady === '0') { status.textContent = 'El administrador debe configurar el servicio meteorológico para consultar el clima de tu zona.'; return; }
            if (!navigator.geolocation) { status.textContent = 'La ubicación requiere un navegador compatible y una conexión segura.'; return; }
            button.disabled = true;
            widget.dataset.effect = 'none';
            status.textContent = 'Consultando la ubicación…';
            navigator.geolocation.getCurrentPosition(async ({coords}) => {
                try {
                    const body = new URLSearchParams({lat: coords.latitude.toFixed(1), lon: coords.longitude.toFixed(1)});
                    const response = await fetch('/weather-time/current', {
                        method: 'POST', body, headers: {'X-CSRF-Token': button.dataset.csrf}, signal: AbortSignal.timeout(6500),
                    });
                    const data = await response.json();
                    if (!response.ok) { status.textContent = data.message || 'El clima no está disponible.'; return; }
                    if (!Number.isFinite(data.temperature) || Math.abs(data.temperature) > 100 || typeof data.condition !== 'string' || data.condition.length > 160) throw new Error('Invalid forecast');
                    const fahrenheit = widget.dataset.unit === 'f';
                    const value = fahrenheit ? data.temperature * 1.8 + 32 : data.temperature;
                    const formatted = new Intl.NumberFormat(locale, {maximumFractionDigits: 1}).format(value);
                    const validAt = data.valid_at ? new Date(data.valid_at) : null;
                    const forecast = validAt && !Number.isNaN(validAt.valueOf()) ? ` · Pronóstico para las ${clock.format(validAt)}` : '';
                    const wind = Number.isFinite(data.wind_speed) && data.wind_speed >= 0 && data.wind_speed <= 150 ? ` · Viento ${new Intl.NumberFormat(locale, {maximumFractionDigits: 0}).format(data.wind_speed * 3.6)} km/h` : '';
                    status.textContent = `${formatted} °${fahrenheit ? 'F' : 'C'} · ${data.condition}${wind}${forecast}`;
                    widget.dataset.effect = effects.includes(data.effect) ? data.effect : 'none';
                } catch {
                    status.textContent = 'El clima no está disponible en este momento.';
                } finally {
                    button.disabled = false;
                }
            }, (error) => {
                status.textContent = error.code === 1 ? 'Permiso de ubicación denegado.' : 'No se pudo determinar la ubicación.';
                button.disabled = false;
            }, {enableHighAccuracy: false, timeout: 8000, maximumAge: 300000});
        });
    }
    // One native widget serves the backend preview and the public site.
    const form = document.getElementById('gs-weather-config');
    const preview = document.querySelector('[data-gs-weather-preview]');
    const example = document.querySelector('[data-gs-weather-example]');
    if (!form || !preview) return;
    const refresh = () => {
        const data = new FormData(form);
        for (const [key, allowed] of Object.entries({size:['compact','standard','spacious'],align:['left','center','right'],palette:['theme','light','dark','custom'],animation:['off','subtle']})) {
            if (allowed.includes(data.get(key))) preview.dataset[key] = data.get(key);
        }
        for (const [key, variable, min, max] of [['width','--weather-width',240,1200],['clock_size','--weather-clock',18,64]]) {
            const value = Number(data.get(key));
            if (Number.isInteger(value) && value >= min && value <= max) preview.style.setProperty(variable, `${value}px`);
        }
        for (const key of ['background','text','accent']) {
            const value = data.get(key);
            if (/^#[a-f0-9]{6}$/i.test(value)) preview.style.setProperty(`--weather-custom-${{background:'bg',text:'ink',accent:'accent'}[key]}`,value);
        }
        const effect = effects.includes(example?.value) ? example.value : 'none';
        preview.dataset.effect = effect;
        preview.querySelector('[data-gs-weather-status]').textContent = `Vista previa · 18 °${data.get('unit') === 'f' ? 'F' : 'C'} · ${example?.selectedOptions[0]?.textContent || 'Sin datos'}`;
    };
    form.addEventListener('input', refresh);
    form.addEventListener('change', refresh);
    example?.addEventListener('change', refresh);
})();
