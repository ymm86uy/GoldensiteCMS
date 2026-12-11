<link rel="stylesheet" href="/assets/public-pages.css?v=<?= \App\Core\View::e(\App\Core\ReleaseUpdate::version()) ?>">
<article data-nx-content class="nx-editorial gs-public">
    <a href="/blog">Volver al blog</a>
    <h1 style="font-size:2rem;margin:1.5rem 0;"><?= htmlspecialchars($post['title'], ENT_QUOTES, 'UTF-8') ?></h1>
    <div><?= \App\Core\FrontendEngine::renderShortcodes(\App\Core\PaywallEngine::parse($post['content'] ?? '')) ?></div>
<?= \Modules\GoldensiteStickers\Widget::publication($post['_sticker_kind']??'post',(int)$post['id']) ?>
</article>
