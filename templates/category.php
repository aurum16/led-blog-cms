<?php
if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit;
}
?>

<header class="archive-header">
    <p class="archive-kicker">Kategori</p>
    <h1><?= e($categoryName) ?></h1>
    <p class="archive-sub"><?= (int) $totalPosts ?> bilgilendirici yazı listeleniyor.</p>
</header>

<section class="archive-list">
    <?php foreach ($posts as $p): ?>
        <article class="post-card">
            <?php if ($p['cover_image'] !== ''): ?>
                <a href="<?= e(rel_url('yazi/' . $p['slug'])) ?>" class="card-thumb-link">
                    <img src="<?= e(rel_url($p['cover_image'])) ?>" alt="<?= e($p['cover_alt'] !== '' ? $p['cover_alt'] : $p['title']) ?>" loading="lazy" class="card-thumb">
                </a>
            <?php endif; ?>
            <div class="card-body">
                <div class="card-meta">
                    <time datetime="<?= e(format_iso_date($p['published_at'])) ?>"><?= e(format_date_tr($p['published_at'])) ?></time>
                    <span class="meta-dot">&middot;</span>
                    <span><?= reading_time($p['content']) ?> dk okuma</span>
                </div>
                <h2 class="card-title">
                    <a href="<?= e(rel_url('yazi/' . $p['slug'])) ?>"><?= e($p['title']) ?></a>
                </h2>
                <p class="card-excerpt"><?= e($p['excerpt']) ?></p>
            </div>
        </article>
    <?php endforeach; ?>
</section>

<?php if ($totalPages > 1): ?>
    <nav class="pagination" aria-label="Sayfalama">
        <?php if ($page > 1): ?>
            <a href="<?= e(rel_url('kategori/' . $categorySlug) . ($page > 2 ? '?sayfa=' . ($page - 1) : '')) ?>" class="page-btn">&larr; Önceki</a>
        <?php else: ?>
            <span></span>
        <?php endif; ?>
        <span class="page-info">Sayfa <?= $page ?> / <?= $totalPages ?></span>
        <?php if ($page < $totalPages): ?>
            <a href="<?= e(rel_url('kategori/' . $categorySlug) . '?sayfa=' . ($page + 1)) ?>" class="page-btn">Sonraki &rarr;</a>
        <?php else: ?>
            <span></span>
        <?php endif; ?>
    </nav>
<?php endif; ?>
