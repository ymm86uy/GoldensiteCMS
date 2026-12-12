<?php
declare(strict_types=1);
$data+=\App\Core\CompositionStudio::HERO_DEFAULTS;
$headerButton=\App\Core\CompositionStudio::button($data,'header',$data['cta'],$data['url']);
$dark=$data['preset']==='consulting';
$background=$dark?'#111a1b':'#f4f2ec'; $ink=\App\Core\AdminTheme::contrast($background);
$accentInk=\App\Core\AdminTheme::contrast($data['accent']);
$font=\App\Core\Typography::stack($data['font']);
if(($data['follow_theme']??'0')==='1'){$theme=\App\Core\ThemeService::context();$background=$theme['bgColor'];$ink=\App\Core\AdminTheme::contrast($background);$data['accent']=$theme['primaryColor'];$accentInk=\App\Core\AdminTheme::contrast($data['accent']);}
$type=\App\Core\Typography::style(false,['typography_json'=>json_encode(['font'=>$data['font'],'size'=>16,'heading'=>80])]);
?>
<!doctype html><html lang="<?= $e(\App\Core\Locale::language()) ?>"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="description" content="<?= $e(mb_substr($studioPage['meta_description']??$data['description'],0,160)) ?>"><title><?= $e($studioPage?($studioPage['title'].' · '.$data['name']):$data['name']) ?></title>
<style><?= file_get_contents(dirname(__DIR__,2).'/public/assets/studio/site.css') ?></style>
<style><?= file_get_contents(dirname(__DIR__,2).'/public/assets/studio/blocks.css') ?></style>
<?= $type ?>
</head><body class="nx-public gs-site <?= $dark?'gs-consulting':'gs-agency' ?>" style="--gs-bg:<?= $background ?>;--gs-ink:<?= $ink ?>;--gs-accent:<?= $e($data['accent']) ?>;--gs-accent-ink:<?= $accentInk ?>;--gs-font:<?= $e($font) ?>">
<header class="gs-header gs-wrap" data-header-layout="<?= $e($data['header_layout']??'spread') ?>" data-header-sticky="<?= ($data['header_sticky']??'0')==='1'?'1':'0' ?>"><a class="gs-brand" href="/" aria-label="<?= $e($data['name']) ?>, inicio"><?php if ($data['logo']!==''): ?><img class="gs-brand-logo" src="<?= $e($data['logo']) ?>" alt="" width="40" height="40"><?php else: ?><span class="gs-mark" aria-hidden="true">✳</span><?php endif ?><?= $e($data['name']) ?></a>
<nav aria-label="Navegación del sitio"><?php if(($data['navigation_source']??'composition')==='menus'): ?><?= \App\Core\Navigation::links() ?><?php else: ?><?php if ($studioPage || ($data['site_mode']??'single')==='multipage'): ?><a href="/">Inicio</a><?php endif ?><?php foreach ($links as $section=>$url): ?><a href="<?= $e($url) ?>"><?= $e(\App\Core\CompositionStudio::SECTIONS[$section]['label']) ?></a><?php endforeach ?><a class="gs-nav-cta" href="<?= $e($headerButton['url']) ?>"><?= $e($headerButton['text']) ?> <span aria-hidden="true">↗</span></a><?php endif; ?></nav></header>
<main>
<?php if ($studioPage): ?>
<?php if (empty($studioPage['hide_heading'])): ?><header class="gs-wrap gs-page-title"><p class="gs-eyebrow"><?= $e($data['name']) ?></p><h1><?= $e($studioPage['title']) ?></h1></header><?php endif ?>
<div class="gs-page-content"><?= $studioPage['content'] ?></div>
<?php else: ?>
<section class="gs-hero gs-wrap" data-hero-layout="<?= $e($data['hero_layout']) ?>" data-hero-image-ratio="<?= $e($data['hero_image_ratio']) ?>" data-hero-image-fit="<?= $e($data['hero_image_fit']) ?>" data-hero-image-focus="<?= $e($data['hero_image_focus']) ?>" data-block-effect="<?= $e($data['hero_effect']) ?>" data-block-tempo="<?= $e($data['hero_tempo']) ?>"><div class="gs-hero-copy"><p class="gs-eyebrow"><span></span><?= $e($data['eyebrow']) ?></p><h1><?= $e($data['headline']) ?></h1><p class="gs-lead"><?= nl2br($e($data['description'])) ?></p><a class="gs-button" href="<?= $e($data['url']) ?>"><?= $e($data['cta']) ?><span aria-hidden="true">↗</span></a><?= \App\Core\StudioBlocks::renderButtons($data['hero_buttons']??[]) ?></div>
<div class="gs-hero-art"><?php if ($data['image']!==''): ?><img src="<?= $e($data['image']) ?>" alt="<?= $e($data['image_alt']) ?>" width="1000" height="1200" fetchpriority="high"><?php else: ?><div class="gs-sculpture" aria-hidden="true"><div class="gs-orbit"></div><div class="gs-sphere"></div><span class="gs-art-index">POSIBILIDADES</span><span class="gs-art-note">Ideas que<br>toman forma.</span></div><?php endif ?><span class="gs-art-caption"><?= $e($data['name']) ?> <span aria-hidden="true">↗</span></span></div></section>
<?php if (($data['site_mode']??'single')==='multipage'): ?>
<section class="gs-section gs-wrap"><div class="gs-services"><?php foreach ($links as $section=>$url): $pageButton=\App\Core\CompositionStudio::button($data,'page_'.$section,'Conocer más',$url); ?><article><h2><?= $e($data[$section.'_title']) ?></h2><p><?= $e(mb_substr($section==='services'?$data['service_1_text']:($data[$section.'_text']??''),0,180)) ?></p><a class="gs-button" href="<?= $e($pageButton['url']) ?>"><?= $e($pageButton['text']) ?> <span aria-hidden="true">↗</span></a></article><?php endforeach ?></div></section>
<?php else: require __DIR__.'/partials/studio-sections.php'; endif; ?>
<?= \App\Core\StudioBlocks::render($data['block_rows']??[]) ?>
<?php endif; ?>
</main><footer class="gs-footer gs-wrap"><a class="gs-brand" href="/"><?= $e($data['name']) ?></a><span>© <?= date('Y') ?> · Todos los derechos reservados.</span><a href="/politica-cookies">Privacidad y cookies ↗</a></footer>
</body></html>
