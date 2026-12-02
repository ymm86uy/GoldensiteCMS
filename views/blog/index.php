<link rel="stylesheet" href="/assets/public-pages.css?v=<?= \App\Core\View::e(\App\Core\ReleaseUpdate::version()) ?>">
<section class="gs-public">
    <h1>Blog</h1>
    <?php if (!$posts): ?><p>Todavía no hay artículos publicados.</p><?php endif; ?>
    <?php foreach ($posts as $post): ?>
        <article class="gs-blog-card">
            <h2><a href="/blog/<?= rawurlencode($post['slug']) ?>"><?= htmlspecialchars($post['title'], ENT_QUOTES, 'UTF-8') ?></a></h2>
            <p style="margin-top:0.75rem;"><?= htmlspecialchars($post['excerpt'] ?? '', ENT_QUOTES, 'UTF-8') ?></p>
        </article>
    <?php endforeach; ?>
</section>
