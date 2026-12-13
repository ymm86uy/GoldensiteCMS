<?= $assets ?>
<section class="gs-carousel" aria-label="<?= $escape($title) ?>" aria-roledescription="carrusel" data-effect="<?= $escape($effect) ?>" <?php foreach($options as $key=>$value): ?>data-<?= $escape($key) ?>="<?= $escape($value) ?>" <?php endforeach ?>>
    <div class="gs-carousel-header"><h2><?= $escape($title) ?></h2>
        <?php if(count($cards)>1): ?><div class="gs-carousel-controls" hidden>
            <button type="button" data-carousel-step="-1" aria-label="Tarjeta anterior">←</button>
            <button type="button" data-carousel-step="1" aria-label="Tarjeta siguiente">→</button>
            <?php if($options['autoplay']==='1'): ?><button type="button" data-carousel-play aria-label="Pausar reproducción automática">Pausar</button><?php endif ?>
        </div><?php endif ?>
    </div>
    <ul class="gs-carousel-track" tabindex="0" aria-label="Tarjetas de <?= $escape($title) ?>">
        <?php foreach($cards as $index=>[$image,$label,$link]): ?><li class="gs-carousel-item">
            <?php if($link!==''): ?><a href="<?= $escape($link) ?>" aria-label="<?= $escape($label!==''?$label:'Abrir tarjeta '.($index+1)) ?>"><?php endif ?>
            <img src="<?= $escape($image) ?>" alt="<?= $link===''?$escape($label):'' ?>" width="800" height="1000" loading="lazy" decoding="async" referrerpolicy="no-referrer">
            <?php if($label!==''): ?><span><?= $escape($label) ?></span><?php endif ?>
            <?php if($link!==''): ?></a><?php endif ?>
        </li><?php endforeach ?>
    </ul>
    <p class="gs-carousel-status" role="status" aria-live="polite" aria-atomic="true"></p>
</section>
