<?php
if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit;
}
?>

<header class="archive-header">
    <h1>Site İçi Arama</h1>
    <form action="<?= e(rel_url('ara')) ?>" method="get" class="search-page-form" role="search">
        <input type="search" name="q" placeholder="Örn: LED bar, ses var görüntü yok, Vestel, LG..." value="<?= e($query) ?>" autofocus>
        <button type="submit">Ara</button>
    </form>
</header>

<?php if ($query !== ''): ?>
    <?php if (empty($posts)): ?>
        <div class="empty-state">
            <p><strong>&ldquo;<?= e($query) ?>&rdquo;</strong> ile eşleşen bir yazı bulunamadı.</p>
            <p>Daha kısa veya farklı bir anahtar kelime deneyebilirsiniz.</p>
        </div>
    <?php else: ?>
        <p class="search-count"><strong>&ldquo;<?= e($query) ?>&rdquo;</strong> için <?= count($posts) ?> sonuç bulundu.</p>
        <section class="archive-list">
            <?php foreach ($posts as $p): ?>
                <article class="post-card">
                    <div class="card-body">
                        <div class="card-meta">
                            <a href="<?= e(rel_url('kategori/' . $p['category_slug'])) ?>" class="meta-cat"><?= e($p['category']) ?></a>
                            <span class="meta-dot">&middot;</span>
                            <time datetime="<?= e(format_iso_date($p['published_at'])) ?>"><?= e(format_date_tr($p['published_at'])) ?></time>
                        </div>
                        <h2 class="card-title">
                            <a href="<?= e(rel_url('yazi/' . $p['slug'])) ?>"><?= e($p['title']) ?></a>
                        </h2>
                        <p class="card-excerpt"><?= e($p['excerpt']) ?></p>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
<?php endif; ?>
