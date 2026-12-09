<?php
if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit;
}
$accent = sanitize_hex_color((string) ($settings['accent_color'] ?? '#1d4ed8'), '#1d4ed8');
$gsc = trim((string) ($settings['google_verification'] ?? ''));
$assetVer = '1.0.0';
$topCats = array_slice($categories, 0, 5);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($metaTitle) ?></title>
    <meta name="description" content="<?= e($metaDescription) ?>">
    <meta name="robots" content="<?= e($robotsMeta) ?>">
    <link rel="canonical" href="<?= e($canonicalUrl) ?>">
    <link rel="alternate" type="application/rss+xml" title="<?= e($settings['site_title']) ?> RSS" href="<?= e(site_url('rss.xml')) ?>">
<?php if ($gsc !== ''): ?>
    <meta name="google-site-verification" content="<?= e($gsc) ?>">
<?php endif; ?>

    <!-- Open Graph / Sosyal Medya -->
    <meta property="og:locale" content="tr_TR">
    <meta property="og:site_name" content="<?= e($settings['site_title']) ?>">
    <meta property="og:type" content="<?= e($ogType) ?>">
    <meta property="og:title" content="<?= e($metaTitle) ?>">
    <meta property="og:description" content="<?= e($metaDescription) ?>">
    <meta property="og:url" content="<?= e($canonicalUrl) ?>">
<?php if (!empty($ogImage)): ?>
    <meta property="og:image" content="<?= e($ogImage) ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:image" content="<?= e($ogImage) ?>">
<?php else: ?>
    <meta name="twitter:card" content="summary">
<?php endif; ?>
    <meta name="twitter:title" content="<?= e($metaTitle) ?>">
    <meta name="twitter:description" content="<?= e($metaDescription) ?>">

    <style>:root { --accent: <?= e($accent) ?>; }</style>
    <link rel="stylesheet" href="<?= e(rel_url('assets/css/base.css?v=' . $assetVer)) ?>">
    <link rel="stylesheet" href="<?= e(rel_url('assets/css/theme-' . $theme . '.css?v=' . $assetVer)) ?>">
<?php if (!empty($jsonLd)): ?>
    <script type="application/ld+json"><?= $jsonLd ?></script>
<?php endif; ?>
</head>
<body class="theme-<?= e($theme) ?>">

<header class="site-header">
    <div class="container header-inner">
        <div class="brand-wrap">
            <a href="<?= e(rel_url('')) ?>" class="site-brand"><?= e($settings['site_title']) ?></a>
            <?php if ($theme === 'dergi' && $settings['site_tagline'] !== ''): ?>
                <p class="site-tagline"><?= e($settings['site_tagline']) ?></p>
            <?php endif; ?>
        </div>

        <nav class="site-nav" aria-label="Ana menü">
            <a href="<?= e(rel_url('')) ?>" class="<?= ($activeNav ?? '') === 'home' ? 'is-active' : '' ?>">Yazılar</a>
            <?php foreach ($topCats as $cat): ?>
                <a href="<?= e(rel_url('kategori/' . $cat['category_slug'])) ?>" class="<?= ($activeNav ?? '') === ('cat:' . $cat['category_slug']) ? 'is-active' : '' ?>"><?= e($cat['category']) ?></a>
            <?php endforeach; ?>
            <a href="<?= e(rel_url('hakkimizda')) ?>" class="<?= ($activeNav ?? '') === 'hakkimizda' ? 'is-active' : '' ?>">Hakkımızda</a>
            <?php if ($theme !== 'teknik'): ?>
                <a href="<?= e(rel_url('ara')) ?>" class="nav-search-link <?= ($activeNav ?? '') === 'search' ? 'is-active' : '' ?>">Ara</a>
            <?php endif; ?>
        </nav>

        <?php if ($theme === 'teknik'): ?>
            <form action="<?= e(rel_url('ara')) ?>" method="get" class="header-search" role="search">
                <input type="search" name="q" placeholder="Rehber ara..." aria-label="Rehber ara" value="<?= e($_GET['q'] ?? '') ?>">
            </form>
        <?php endif; ?>
    </div>
</header>

<main class="site-main">
    <div class="container">
        <?= $pageContent ?>
    </div>
</main>

<footer class="site-footer">
    <div class="container footer-inner">
        <div class="footer-left">
            <strong class="footer-brand"><?= e($settings['site_title']) ?></strong>
            <?php if ($settings['footer_text'] !== ''): ?>
                <p class="footer-note"><?= e($settings['footer_text']) ?></p>
            <?php endif; ?>
        </div>
        <nav class="footer-nav" aria-label="Alt menü">
            <a href="<?= e(rel_url('hakkimizda')) ?>">Hakkımızda</a>
            <a href="<?= e(rel_url('iletisim')) ?>">İletişim</a>
            <a href="<?= e(rel_url('gizlilik-politikasi')) ?>">Gizlilik Politikası</a>
            <a href="<?= e(rel_url('rss.xml')) ?>">RSS</a>
        </nav>
    </div>
    <div class="container footer-copy">
        &copy; <?= date('Y') ?> <?= e($settings['site_title']) ?>. Tüm hakları saklıdır.
    </div>
</footer>

</body>
</html>
