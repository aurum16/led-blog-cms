<?php
if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit;
}
$adminPath = trim((string) ($config['admin_path'] ?? 'admin'), '/');
?>

<?php if ($page > 1): ?>
    <header class="archive-header">
        <h1><?= e($settings['site_title']) ?> — Sayfa <?= (int) $page ?></h1>
    </header>
<?php elseif ($theme !== 'dergi' && $settings['site_tagline'] !== ''): ?>
    <section class="intro-banner">
        <h1><?= e($settings['site_title']) ?></h1>
        <p><?= e($settings['site_tagline']) ?></p>
    </section>
<?php endif; ?>

<?php if (empty($posts)): ?>
    <section class="empty-state">
        <?php if (!empty($needsSetup)): ?>
            <h2>Blog Kurulumuna Hazırsınız</h2>
            <p>İlk yönetici hesabınızı ve site başlığınızı oluşturmak için yönetim paneline geçin.</p>
            <a href="<?= e(rel_url($adminPath . '/')) ?>" class="btn-outline">Kurulumu Başlat &rarr;</a>
        <?php else: ?>
            <h2>Henüz Yayınlanmış Yazı Yok</h2>
            <p>Yakında burada bilgilendirici rehberler ve teknik içerikler paylaşılacaktır.</p>
        <?php endif; ?>
    </section>
<?php else: ?>

    <?php if ($theme === 'teknik'): ?>
        <div class="layout-with-sidebar">
            <section class="post-feed">
                <?php foreach ($posts as $p): ?>
                    <article class="post-card">
                        <?php if ($p['cover_image'] !== ''): ?>
                            <a href="<?= e(rel_url('yazi/' . $p['slug'])) ?>" class="card-thumb-link">
                                <img src="<?= e(rel_url($p['cover_image'])) ?>" alt="<?= e($p['cover_alt'] !== '' ? $p['cover_alt'] : $p['title']) ?>" loading="lazy" class="card-thumb">
                            </a>
                        <?php endif; ?>
                        <div class="card-body">
                            <div class="card-meta">
                                <a href="<?= e(rel_url('kategori/' . $p['category_slug'])) ?>" class="meta-cat"><?= e($p['category']) ?></a>
                                <span class="meta-dot">&middot;</span>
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

            <aside class="home-sidebar">
                <?php if (!empty($categories)): ?>
                    <div class="side-widget">
                        <h3>Kategoriler</h3>
                        <ul class="cat-list">
                            <?php foreach ($categories as $cat): ?>
                                <li>
                                    <a href="<?= e(rel_url('kategori/' . $cat['category_slug'])) ?>">
                                        <span><?= e($cat['category']) ?></span>
                                        <span class="cat-count"><?= (int) $cat['total'] ?></span>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <div class="side-widget">
                    <h3>Hakkında</h3>
                    <p><?= e($settings['site_description']) ?></p>
                    <a href="<?= e(rel_url('hakkimizda')) ?>" class="side-more">Detaylı bilgi &rarr;</a>
                </div>
            </aside>
        </div>

    <?php elseif ($theme === 'minimal'): ?>
        <section class="minimal-list">
            <?php foreach ($posts as $p): ?>
                <article class="minimal-item">
                    <div class="minimal-meta">
                        <time datetime="<?= e(format_iso_date($p['published_at'])) ?>"><?= e(format_date_tr($p['published_at'])) ?></time>
                        <span class="meta-dot">&middot;</span>
                        <a href="<?= e(rel_url('kategori/' . $p['category_slug'])) ?>" class="meta-cat"><?= e($p['category']) ?></a>
                        <span class="meta-dot">&middot;</span>
                        <span><?= reading_time($p['content']) ?> dk</span>
                    </div>
                    <h2 class="minimal-title">
                        <a href="<?= e(rel_url('yazi/' . $p['slug'])) ?>"><?= e($p['title']) ?></a>
                    </h2>
                    <p class="minimal-excerpt"><?= e($p['excerpt']) ?></p>
                </article>
            <?php endforeach; ?>
        </section>

    <?php else: /* dergi (editoryal) */ ?>
        <?php
        $featured = ($page === 1 && count($posts) > 0) ? $posts[0] : null;
        $gridPosts = ($page === 1 && count($posts) > 0) ? array_slice($posts, 1) : $posts;
        ?>
        <?php if ($featured): ?>
            <article class="featured-card <?= $featured['cover_image'] !== '' ? 'has-cover' : '' ?>">
                <?php if ($featured['cover_image'] !== ''): ?>
                    <a href="<?= e(rel_url('yazi/' . $featured['slug'])) ?>" class="featured-thumb-link">
                        <img src="<?= e(rel_url($featured['cover_image'])) ?>" alt="<?= e($featured['cover_alt'] !== '' ? $featured['cover_alt'] : $featured['title']) ?>" class="featured-thumb">
                    </a>
                <?php endif; ?>
                <div class="featured-body">
                    <div class="card-meta">
                        <a href="<?= e(rel_url('kategori/' . $featured['category_slug'])) ?>" class="meta-cat"><?= e($featured['category']) ?></a>
                        <span class="meta-dot">&middot;</span>
                        <time datetime="<?= e(format_iso_date($featured['published_at'])) ?>"><?= e(format_date_tr($featured['published_at'])) ?></time>
                        <span class="meta-dot">&middot;</span>
                        <span><?= reading_time($featured['content']) ?> dk okuma</span>
                    </div>
                    <h1 class="featured-title">
                        <a href="<?= e(rel_url('yazi/' . $featured['slug'])) ?>"><?= e($featured['title']) ?></a>
                    </h1>
                    <p class="featured-excerpt"><?= e($featured['excerpt']) ?></p>
                    <a href="<?= e(rel_url('yazi/' . $featured['slug'])) ?>" class="read-more">Yazıyı Oku &rarr;</a>
                </div>
            </article>
        <?php endif; ?>

        <?php if (!empty($gridPosts)): ?>
            <section class="editorial-grid">
                <?php foreach ($gridPosts as $p): ?>
                    <article class="post-card">
                        <?php if ($p['cover_image'] !== ''): ?>
                            <a href="<?= e(rel_url('yazi/' . $p['slug'])) ?>" class="card-thumb-link">
                                <img src="<?= e(rel_url($p['cover_image'])) ?>" alt="<?= e($p['cover_alt'] !== '' ? $p['cover_alt'] : $p['title']) ?>" loading="lazy" class="card-thumb">
                            </a>
                        <?php endif; ?>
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

    <?php if ($totalPages > 1): ?>
        <nav class="pagination" aria-label="Sayfalama">
            <?php if ($page > 1): ?>
                <a href="<?= e(rel_url('') . ($page > 2 ? '?sayfa=' . ($page - 1) : '')) ?>" class="page-btn">&larr; Yeni Yazılar</a>
            <?php else: ?>
                <span></span>
            <?php endif; ?>
            <span class="page-info">Sayfa <?= $page ?> / <?= $totalPages ?></span>
            <?php if ($page < $totalPages): ?>
                <a href="<?= e(rel_url('') . '?sayfa=' . ($page + 1)) ?>" class="page-btn">Eski Yazılar &rarr;</a>
            <?php else: ?>
                <span></span>
            <?php endif; ?>
        </nav>
    <?php endif; ?>

<?php endif; ?>
