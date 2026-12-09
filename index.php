<?php
/**
 * Ön yüz Front Controller.
 * Tüm blog sayfaları, kategori arşivleri, arama, statik sayfalar,
 * sitemap.xml, robots.txt ve rss.xml isteklerini yönetir.
 */

require_once __DIR__ . '/app/bootstrap.php';

$requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$rawPath = (string) (parse_url($requestUri, PHP_URL_PATH) ?? '/');
$basePath = base_path();

if ($basePath !== '' && strpos($rawPath, $basePath) === 0) {
    $rawPath = substr($rawPath, strlen($basePath));
}
$route = trim(rawurldecode($rawPath), '/');

// Teknik SEO uç noktaları
if ($route === 'sitemap.xml') {
    seo_render_sitemap($pdo);
}
if ($route === 'robots.txt') {
    seo_render_robots($config);
}
if ($route === 'rss.xml') {
    seo_render_rss($pdo, $settings);
}

$categories = db_get_categories($pdo, true);
$theme = in_array($settings['theme'], ['dergi', 'teknik', 'minimal'], true) ? $settings['theme'] : 'dergi';
$perPage = max(3, min(30, (int) ($settings['posts_per_page'] ?? 10)));

$render = function (string $view, array $vars = []) use ($settings, $categories, $theme, $config) {
    extract($vars, EXTR_SKIP);
    ob_start();
    require APP_ROOT . '/templates/' . $view . '.php';
    $pageContent = ob_get_clean();
    require APP_ROOT . '/templates/layout.php';
    exit;
};

// Ana sayfa
if ($route === '') {
    $page = max(1, (int) ($_GET['sayfa'] ?? 1));
    $total = db_count_published_posts($pdo);
    $totalPages = max(1, (int) ceil($total / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;
    $posts = db_get_published_posts($pdo, $perPage, $offset);

    $canonical = $page > 1 ? site_url('') . '?sayfa=' . $page : site_url('');
    $pageTitle = $page > 1
        ? $settings['site_title'] . ' - Sayfa ' . $page
        : $settings['site_title'] . ($settings['site_tagline'] !== '' ? ' — ' . $settings['site_tagline'] : '');

    $render('home', [
        'posts' => $posts,
        'page' => $page,
        'totalPages' => $totalPages,
        'totalPosts' => $total,
        'needsSetup' => auth_needs_setup($pdo),
        'metaTitle' => $pageTitle,
        'metaDescription' => $settings['site_description'],
        'canonicalUrl' => $canonical,
        'ogType' => 'website',
        'ogImage' => '',
        'robotsMeta' => 'index, follow',
        'jsonLd' => seo_json_ld_website($settings),
        'activeNav' => 'home',
    ]);
}

// Yazı detay sayfası: /yazi/{slug}
if (preg_match('#^yazi/([^/]+)$#', $route, $m)) {
    $slug = $m[1];
    $allowDraft = false;

    // Admin oturumu varsa taslak önizlemeye izin ver
    if (isset($_GET['preview']) && !empty($_COOKIE['MINIBLOG_SESS'])) {
        if (session_status() === PHP_SESSION_NONE) {
            session_name('MINIBLOG_SESS');
            session_start();
        }
        $allowDraft = auth_is_logged_in();
    }

    $post = db_get_post_by_slug($pdo, $slug, $allowDraft);
    if (!$post) {
        http_response_code(404);
        $render('404', [
            'metaTitle' => 'Sayfa Bulunamadı — ' . $settings['site_title'],
            'metaDescription' => 'Aradığınız içerik bulunamadı.',
            'canonicalUrl' => site_url(''),
            'ogType' => 'website',
            'ogImage' => '',
            'robotsMeta' => 'noindex, follow',
            'jsonLd' => '',
            'activeNav' => '',
        ]);
    }

    $tocData = build_toc_and_html($post['content']);
    $relatedPosts = db_get_related_posts($pdo, (int) $post['id'], (string) $post['category_slug'], 3);
    $readMinutes = reading_time($post['content']);

    $mTitle = $post['meta_title'] !== ''
        ? $post['meta_title']
        : ($post['title'] . ' — ' . $settings['site_title']);
    $mDesc = $post['meta_description'] !== '' ? $post['meta_description'] : $post['excerpt'];
    $isDraft = ($post['status'] !== 'published');

    $render('post', [
        'post' => $post,
        'postHtml' => $tocData['html'],
        'toc' => $tocData['toc'],
        'readMinutes' => $readMinutes,
        'relatedPosts' => $relatedPosts,
        'isDraftPreview' => $isDraft,
        'metaTitle' => $mTitle,
        'metaDescription' => $mDesc,
        'canonicalUrl' => site_url('yazi/' . $post['slug']),
        'ogType' => 'article',
        'ogImage' => $post['cover_image'] !== '' ? site_url($post['cover_image']) : '',
        'robotsMeta' => $isDraft ? 'noindex, nofollow' : 'index, follow',
        'jsonLd' => $isDraft ? '' : seo_json_ld_post($post, $settings),
        'activeNav' => 'cat:' . $post['category_slug'],
    ]);
}

// Kategori arşivi: /kategori/{slug}
if (preg_match('#^kategori/([^/]+)$#', $route, $m)) {
    $catSlug = $m[1];
    $total = db_count_published_posts($pdo, $catSlug);
    if ($total === 0) {
        http_response_code(404);
        $render('404', [
            'metaTitle' => 'Kategori Bulunamadı — ' . $settings['site_title'],
            'metaDescription' => 'Bu kategoride henüz yayınlanmış yazı yok.',
            'canonicalUrl' => site_url(''),
            'ogType' => 'website',
            'ogImage' => '',
            'robotsMeta' => 'noindex, follow',
            'jsonLd' => '',
            'activeNav' => '',
        ]);
    }

    $page = max(1, (int) ($_GET['sayfa'] ?? 1));
    $totalPages = max(1, (int) ceil($total / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;
    $posts = db_get_published_posts($pdo, $perPage, $offset, $catSlug);
    $catName = $posts[0]['category'] ?? ucfirst($catSlug);

    $canonical = site_url('kategori/' . $catSlug) . ($page > 1 ? '?sayfa=' . $page : '');

    $render('category', [
        'categoryName' => $catName,
        'categorySlug' => $catSlug,
        'posts' => $posts,
        'page' => $page,
        'totalPages' => $totalPages,
        'totalPosts' => $total,
        'metaTitle' => $catName . ' Yazıları — ' . $settings['site_title'],
        'metaDescription' => $catName . ' kategorisindeki bilgilendirici rehberler ve teknik yazılar.',
        'canonicalUrl' => $canonical,
        'ogType' => 'website',
        'ogImage' => '',
        'robotsMeta' => 'index, follow',
        'jsonLd' => '',
        'activeNav' => 'cat:' . $catSlug,
    ]);
}

// Site içi arama: /ara?q=...
if ($route === 'ara') {
    $q = trim((string) ($_GET['q'] ?? ''));
    $results = $q !== '' ? db_search_posts($pdo, $q, 30) : [];

    $render('search', [
        'query' => $q,
        'posts' => $results,
        'metaTitle' => ($q !== '' ? '"' . $q . '" Arama Sonuçları' : 'Arama') . ' — ' . $settings['site_title'],
        'metaDescription' => $settings['site_title'] . ' içerisinde rehber ve yazı arama.',
        'canonicalUrl' => site_url('ara'),
        'ogType' => 'website',
        'ogImage' => '',
        'robotsMeta' => 'noindex, follow',
        'jsonLd' => '',
        'activeNav' => 'search',
    ]);
}

// Statik güven sayfaları (Hakkımızda, İletişim, Gizlilik Politikası)
$staticPages = [
    'hakkimizda' => [
        'title' => 'Hakkımızda',
        'body' => $settings['about_html'],
        'desc' => $settings['site_title'] . ' hakkında yayın ilkeleri ve bilgiler.',
    ],
    'iletisim' => [
        'title' => 'İletişim',
        'body' => '<p>Yayınlarımızla ilgili görüş, düzeltme talebi veya konu önerileriniz için aşağıdaki e-posta adresi üzerinden bize ulaşabilirsiniz.</p>'
            . '<div class="callout callout-info"><strong>E-posta:</strong> <a href="mailto:' . e($settings['contact_email']) . '">' . e($settings['contact_email']) . '</a></div>'
            . '<p>Mesajlarınıza genellikle 1–2 iş günü içerisinde dönüş yapılmaktadır.</p>',
        'desc' => $settings['site_title'] . ' iletişim bilgileri.',
    ],
    'gizlilik-politikasi' => [
        'title' => 'Gizlilik Politikası',
        'body' => $settings['privacy_html'],
        'desc' => $settings['site_title'] . ' gizlilik ve çerez politikası.',
    ],
];

if (isset($staticPages[$route])) {
    $sp = $staticPages[$route];
    $render('page', [
        'pageHeading' => $sp['title'],
        'pageBodyHtml' => sanitize_html($sp['body']),
        'metaTitle' => $sp['title'] . ' — ' . $settings['site_title'],
        'metaDescription' => $sp['desc'],
        'canonicalUrl' => site_url($route),
        'ogType' => 'website',
        'ogImage' => '',
        'robotsMeta' => 'index, follow',
        'jsonLd' => '',
        'activeNav' => $route,
    ]);
}

// 404 Bulunamadı
http_response_code(404);
$render('404', [
    'metaTitle' => 'Sayfa Bulunamadı — ' . $settings['site_title'],
    'metaDescription' => 'Aradığınız sayfa bulunamadı.',
    'canonicalUrl' => site_url(''),
    'ogType' => 'website',
    'ogImage' => '',
    'robotsMeta' => 'noindex, follow',
    'jsonLd' => '',
    'activeNav' => '',
]);
