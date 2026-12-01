<?php foreach ($data['sections'] as $section): ?>
<?php if ($section==='services'): ?>
<section class="gs-section gs-wrap" id="services"><div class="gs-section-heading"><p class="gs-eyebrow">01 / SERVICIOS</p><h2><?= $e($data['services_title']) ?></h2></div><div class="gs-services">
<?php for ($i=1;$i<=3;$i++): if ($data['service_'.$i.'_title']==='') continue; ?><article><span class="gs-number">0<?= $i ?></span><span class="gs-service-arrow" aria-hidden="true">↗</span><h3><?= $e($data['service_'.$i.'_title']) ?></h3><p><?= $e($data['service_'.$i.'_text']) ?></p></article><?php endfor ?></div></section>
<?php elseif ($section==='about'): ?>
<section class="gs-about" id="about"><div class="gs-wrap gs-about-grid"><p class="gs-eyebrow">02 / NOSOTROS</p><div><h2><?= $e($data['about_title']) ?></h2><p><?= nl2br($e($data['about_text'])) ?></p></div><div class="gs-about-symbol" aria-hidden="true">✳</div></div></section>
<?php elseif ($section==='contact'): ?>
<section class="gs-section gs-wrap gs-contact" id="contact"><p class="gs-eyebrow">03 / CONVERSEMOS</p><h2><?= $e($data['contact_title']) ?></h2><p class="gs-lead"><?= nl2br($e($data['contact_text'])) ?></p>
<?php if ((int)$data['form_id']>0): ?><div class="gs-form-slot">[goldensite_form id="<?= (int)$data['form_id'] ?>"]</div><?php else: ?><a class="gs-button" href="<?= $e($data['url']) ?>"><?= $e($data['cta']) ?><span aria-hidden="true">↗</span></a><?php endif ?></section>
<?php endif; endforeach ?>
