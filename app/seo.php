<?php
/**
 * Teknik SEO yardımcıları:
 * - JSON-LD yapısal veriler (WebSite, BlogPosting, BreadcrumbList)
 * - Dinamik /sitemap.xml
 * - Dinamik /robots.txt
 * - Dinamik /rss.xml
 */

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access denied.');
}

function seo_json_ld_website(array $settings): string
{
    $data = [
        '@context' => 'https://schema.org',
        '@type' => 'WebSite',
        'name' => $settings['site_title'],
        'description' => $settings['site_description'],
        'url' => site_url(''),
        'inLanguage' => 'tr-TR',
        'potentialAction' => [
            '@type' => 'SearchAction',
            'target' => site_url('ara') . '?q={search_term_string}',
            'query-input' => 'required name=search_term_string',
        ],
    ];
    return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function seo_json_ld_post(array $post, array $settings): string
{
    $postUrl = site_url('yazi/' . $post['slug']);
    $desc = $post['meta_description'] !== '' ? $post['meta_description'] : $post['excerpt'];

    $article = [
        '@context' => 'https://schema.org',
        '@type' => 'BlogPosting',
        'headline' => $post['title'],
        'description' => $desc,
        'inLanguage' => 'tr-TR',
        'mainEntityOfPage' => [
            '@type' => 'WebPage',
            '@id' => $postUrl,
        ],
        'datePublished' => format_iso_date($post['published_at']),
        'dateModified' => format_iso_date($post['updated_at']),
        'author' => [
            '@type' => 'Person',
            'name' => $settings['author_name'] !== '' ? $settings['author_name'] : $settings['site_title'],
        ],
        'publisher' => [
            '@type' => 'Organization',
            'name' => $settings['site_title'],
        ],
        'articleSection' => $post['category'],
    ];

    if ($post['cover_image'] !== '') {
        $article['image'] = [site_url($post['cover_image'])];
    }

    $breadcrumb = [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
            [
                '@type' => 'ListItem',
                'position' => 1,
                'name' => 'Ana Sayfa',
                'item' => site_url(''),
            ],
            [
                '@type' => 'ListItem',
                'position' => 2,
                'name' => $post['category'],
                'item' => site_url('kategori/' . $post['category_slug']),
            ],
            [
                '@type' => 'ListItem',
                'position' => 3,
                'name' => $post['title'],
                'item' => $postUrl,
            ],
        ],
    ];

    return json_encode([$article, $breadcrumb], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function seo_render_sitemap(PDO $pdo): void
{
    header('Content-Type: application/xml; charset=utf-8');
    $posts = $pdo->query('SELECT slug, updated_at FROM posts WHERE status = "published" ORDER BY published_at DESC')->fetchAll();
    $cats = db_get_categories($pdo, true);

    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

    $staticUrls = [
        ['loc' => site_url(''), 'priority' => '1.0', 'changefreq' => 'daily'],
        ['loc' => site_url('hakkimizda'), 'priority' => '0.4', 'changefreq' => 'monthly'],
        ['loc' => site_url('iletisim'), 'priority' => '0.4', 'changefreq' => 'monthly'],
        ['loc' => site_url('gizlilik-politikasi'), 'priority' => '0.3', 'changefreq' => 'yearly'],
    ];

    foreach ($staticUrls as $item) {
        echo "  <url>\n";
        echo '    <loc>' . e($item['loc']) . "</loc>\n";
        echo '    <changefreq>' . $item['changefreq'] . "</changefreq>\n";
        echo '    <priority>' . $item['priority'] . "</priority>\n";
        echo "  </url>\n";
    }

    foreach ($cats as $cat) {
        echo "  <url>\n";
        echo '    <loc>' . e(site_url('kategori/' . $cat['category_slug'])) . "</loc>\n";
        echo "    <changefreq>weekly</changefreq>\n";
        echo "    <priority>0.6</priority>\n";
        echo "  </url>\n";
    }

    foreach ($posts as $p) {
        $lastmod = date('Y-m-d', strtotime($p['updated_at']) ?: time());
        echo "  <url>\n";
        echo '    <loc>' . e(site_url('yazi/' . $p['slug'])) . "</loc>\n";
        echo '    <lastmod>' . $lastmod . "</lastmod>\n";
        echo "    <changefreq>monthly</changefreq>\n";
        echo "    <priority>0.8</priority>\n";
        echo "  </url>\n";
    }

    echo "</urlset>\n";
    exit;
}

function seo_render_robots(array $config): void
{
    header('Content-Type: text/plain; charset=utf-8');
    $adminPath = trim((string) ($config['admin_path'] ?? 'admin'), '/');
    echo "User-agent: *\n";
    echo "Disallow: /{$adminPath}/\n";
    echo "Disallow: /app/\n";
    echo "Disallow: /storage/\n";
    echo "Disallow: /ara\n\n";
    echo "Sitemap: " . site_url('sitemap.xml') . "\n";
    exit;
}

function seo_render_rss(PDO $pdo, array $settings): void
{
    header('Content-Type: application/rss+xml; charset=utf-8');
    $posts = db_get_published_posts($pdo, 20, 0);

    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<rss version="2.0">' . "\n";
    echo "  <channel>\n";
    echo '    <title>' . e($settings['site_title']) . "</title>\n";
    echo '    <link>' . e(site_url('')) . "</link>\n";
    echo '    <description>' . e($settings['site_description']) . "</description>\n";
    echo "    <language>tr</language>\n";

    foreach ($posts as $p) {
        $link = site_url('yazi/' . $p['slug']);
        $pubDate = date(DATE_RSS, strtotime($p['published_at']) ?: time());
        echo "    <item>\n";
        echo '      <title>' . e($p['title']) . "</title>\n";
        echo '      <link>' . e($link) . "</link>\n";
        echo '      <guid>' . e($link) . "</guid>\n";
        echo '      <pubDate>' . $pubDate . "</pubDate>\n";
        echo '      <category>' . e($p['category']) . "</category>\n";
        echo '      <description>' . e($p['excerpt']) . "</description>\n";
        echo "    </item>\n";
    }

    echo "  </channel>\n";
    echo "</rss>\n";
    exit;
}
