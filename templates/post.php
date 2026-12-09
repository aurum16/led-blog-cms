<?php
if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit;
}
$hasToc = count($toc) >= 2;
$isSidebarToc = ($theme === 'teknik' && $hasToc);
?>

<?php if (!empty($isDraftPreview)): ?>
    <div class="draft-banner">
        <strong>Taslak Önizleme:</strong> Bu yazı henüz yayında değil ve arama motorları tarafından indexlenmez.
    </div>
<?php endif; ?>

<nav class="breadcrumb" aria-label="Konum">
    <a href="<?= e(rel_url('')) ?>">Ana Sayfa</a>
    <span aria-hidden="true">/</span>
    <a href="<?= e(rel_url('kategori/' . $post['category_slug'])) ?>"><?= e($post['category']) ?></a>
    <span aria-hidden="true">/</span>
    <span><?= e($post['title']) ?></span>
</nav>

<div class="article-shell <?= $isSidebarToc ? 'has-side-toc' : '' ?>">
    <article class="article-main">
        <header class="article-header">
            <a href="<?= e(rel_url('kategori/' . $post['category_slug'])) ?>" class="article-cat"><?= e($post['category']) ?></a>
            <h1 class="article-title"><?= e($post['title']) ?></h1>
            <div class="article-meta">
                <span><?= e($settings['author_name']) ?></span>
                <span class="meta-dot">&middot;</span>
                <time datetime="<?= e(format_iso_date($post['published_at'])) ?>"><?= e(format_date_tr($post['published_at'])) ?></time>
                <span class="meta-dot">&middot;</span>
                <span><?= (int) $readMinutes ?> dk okuma</span>
            </div>
        </header>

        <?php if ($post['cover_image'] !== ''): ?>
            <figure class="article-cover">
                <img src="<?= e(rel_url($post['cover_image'])) ?>" alt="<?= e($post['cover_alt'] !== '' ? $post['cover_alt'] : $post['title']) ?>">
            </figure>
        <?php endif; ?>

        <?php if ($hasToc && !$isSidebarToc): ?>
            <nav class="toc-inline" aria-label="İçindekiler">
                <div class="toc-heading">İçindekiler</div>
                <ul>
                    <?php foreach ($toc as $item): ?>
                        <li class="toc-l<?= (int) $item['level'] ?>">
                            <a href="#<?= e($item['id']) ?>"><?= e($item['text']) ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </nav>
        <?php endif; ?>

        <div class="prose">
            <?= $postHtml ?>
        </div>
    </article>

    <?php if ($isSidebarToc): ?>
        <aside class="toc-sidebar" aria-label="İçindekiler">
            <div class="toc-sticky">
                <div class="toc-heading">İçindekiler</div>
                <ul>
                    <?php foreach ($toc as $item): ?>
                        <li class="toc-l<?= (int) $item['level'] ?>">
                            <a href="#<?= e($item['id']) ?>"><?= e($item['text']) ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </aside>
    <?php endif; ?>
</div>

<?php if (!empty($relatedPosts)): ?>
    <section class="related-section">
        <h2 class="related-heading">İlginizi Çekebilecek Diğer Rehberler</h2>
        <div class="related-grid">
            <?php foreach ($relatedPosts as $rp): ?>
                <article class="related-card">
                    <div class="card-meta">
                        <a href="<?= e(rel_url('kategori/' . $rp['category_slug'])) ?>" class="meta-cat"><?= e($rp['category']) ?></a>
                        <span class="meta-dot">&middot;</span>
                        <time datetime="<?= e(format_iso_date($rp['published_at'])) ?>"><?= e(format_date_tr($rp['published_at'])) ?></time>
                    </div>
                    <h3>
                        <a href="<?= e(rel_url('yazi/' . $rp['slug'])) ?>"><?= e($rp['title']) ?></a>
                    </h3>
                    <p><?= e($rp['excerpt']) ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>
