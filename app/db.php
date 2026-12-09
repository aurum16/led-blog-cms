<?php
/**
 * SQLite veritabanı katmanı (PDO_SQLITE).
 * İlk çalışmada tabloları ve varsayılan site ayarlarını otomatik oluşturur.
 */

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access denied.');
}

function db_connect(array $config): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (!extension_loaded('pdo_sqlite')) {
        http_response_code(500);
        exit('Sunucuda PHP PDO SQLite eklentisi (pdo_sqlite) aktif değil. Hosting panelinizden (Select PHP Version / PHP Extensions) pdo_sqlite eklentisini etkinleştirin.');
    }

    $dbPath = (string) $config['db_path'];
    $dir = dirname($dbPath);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        http_response_code(500);
        exit('storage klasörü oluşturulamadı. Klasör yazma izinlerini (755) kontrol edin.');
    }

    try {
        $pdo = new PDO('sqlite:' . $dbPath, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec('PRAGMA busy_timeout = 5000;');
        $pdo->exec('PRAGMA foreign_keys = ON;');

        // Türkçe karakter duyarlı küçük harf arama fonksiyonu
        if (method_exists($pdo, 'sqliteCreateFunction')) {
            $pdo->sqliteCreateFunction('tr_lower', function ($str) {
                $str = (string) $str;
                $str = strtr($str, ['İ' => 'i', 'I' => 'ı', 'Ğ' => 'ğ', 'Ü' => 'ü', 'Ş' => 'ş', 'Ö' => 'ö', 'Ç' => 'ç']);
                return function_exists('mb_strtolower') ? mb_strtolower($str, 'UTF-8') : strtolower($str);
            }, 1);
        }
    } catch (Throwable $e) {
        http_response_code(500);
        $msg = !empty($config['debug']) ? $e->getMessage() : 'Veritabanı bağlantısı kurulamadı. storage klasörünün yazılabilir (755) olduğundan emin olun.';
        exit(e($msg));
    }

    db_init_schema($pdo);
    return $pdo;
}

function db_init_schema(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS settings (
            key TEXT PRIMARY KEY,
            value TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT UNIQUE NOT NULL,
            password_hash TEXT NOT NULL,
            created_at TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS posts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT NOT NULL,
            slug TEXT UNIQUE NOT NULL,
            category TEXT NOT NULL DEFAULT 'Genel',
            category_slug TEXT NOT NULL DEFAULT 'genel',
            excerpt TEXT NOT NULL DEFAULT '',
            content TEXT NOT NULL DEFAULT '',
            cover_image TEXT NOT NULL DEFAULT '',
            cover_alt TEXT NOT NULL DEFAULT '',
            meta_title TEXT NOT NULL DEFAULT '',
            meta_description TEXT NOT NULL DEFAULT '',
            status TEXT NOT NULL DEFAULT 'draft',
            published_at TEXT NOT NULL,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        );

        CREATE INDEX IF NOT EXISTS idx_posts_status_pub ON posts (status, published_at DESC);
        CREATE INDEX IF NOT EXISTS idx_posts_cat_status ON posts (category_slug, status);

        CREATE TABLE IF NOT EXISTS login_attempts (
            ip TEXT PRIMARY KEY,
            attempts INTEGER NOT NULL DEFAULT 0,
            locked_until INTEGER NOT NULL DEFAULT 0
        );
    ");
}

function default_settings(): array
{
    return [
        'site_title' => 'Ekran & LED Bilgi Rehberi',
        'site_tagline' => 'Televizyon LED sistemleri, ekran teknolojileri ve arıza rehberleri',
        'site_description' => 'Televizyon LED aydınlatma sistemleri, ekran arıza teşhisi ve teknik bakım üzerine tarafsız, anlaşılır rehberler.',
        'theme' => 'dergi', // dergi | teknik | minimal
        'accent_color' => '#b45309',
        'author_name' => 'Editör',
        'contact_email' => 'iletisim@ornekdomain.com',
        'footer_text' => 'Bilgilendirme amaçlı bağımsız teknik yayın.',
        'posts_per_page' => '10',
        'google_verification' => '',
        'about_html' => '<p>Bu yayın; televizyon arka aydınlatma sistemleri, LED bar teknolojileri ve ekran arızaları hakkında sade, anlaşılır ve pratik bilgilendirme içerikleri sunmak amacıyla hazırlanmıştır.</p><p>Yayınlanan tüm rehberler genel bilgilendirme niteliğindedir. Elektronik cihaz müdahalelerinde gerekli güvenlik önlemlerinin alınması ve ihtiyaç halinde yetkili teknik servis desteği alınması önerilir.</p>',
        'privacy_html' => '<p>Ziyaretçilerimizin gizliliğine önem veriyoruz. Bu site yalnızca bilgilendirme amaçlı içerik sunar; üyelik veya ödeme bilgisi toplamaz.</p><h3>Çerezler ve İstatistikler</h3><p>Sitenin doğru çalışması için temel teknik çerezler kullanılabilir. Tarayıcı ayarlarınızdan çerez tercihlerinizi dilediğiniz zaman değiştirebilirsiniz.</p><h3>Dış Bağlantılar</h3><p>Yazılarımızda kaynak veya ürün bilgisi amacıyla üçüncü taraf web sitelerine bağlantılar yer alabilir. Bu sitelerin gizlilik uygulamalarından ilgili site sorumludur.</p><h3>İletişim</h3><p>Gizlilik politikamızla ilgili sorularınız için iletişim sayfamız üzerinden bize ulaşabilirsiniz.</p>',
    ];
}

function get_all_settings(PDO $pdo): array
{
    $defaults = default_settings();
    $stmt = $pdo->query('SELECT key, value FROM settings');
    $rows = $stmt->fetchAll();
    foreach ($rows as $row) {
        $defaults[$row['key']] = $row['value'];
    }
    return $defaults;
}

function save_settings(PDO $pdo, array $values): void
{
    $stmt = $pdo->prepare('INSERT OR REPLACE INTO settings (key, value) VALUES (:k, :v)');
    foreach ($values as $k => $v) {
        $stmt->execute([':k' => (string) $k, ':v' => (string) $v]);
    }
}

function ensure_unique_slug(PDO $pdo, string $desiredSlug, ?int $excludeId = null): string
{
    $base = slugify($desiredSlug, 'yazi');
    $slug = $base;
    $n = 2;

    while (true) {
        if ($excludeId !== null) {
            $stmt = $pdo->prepare('SELECT id FROM posts WHERE slug = :s AND id != :id LIMIT 1');
            $stmt->execute([':s' => $slug, ':id' => $excludeId]);
        } else {
            $stmt = $pdo->prepare('SELECT id FROM posts WHERE slug = :s LIMIT 1');
            $stmt->execute([':s' => $slug]);
        }
        if (!$stmt->fetch()) {
            return $slug;
        }
        $slug = $base . '-' . $n;
        $n++;
    }
}

function db_get_published_posts(PDO $pdo, int $limit = 10, int $offset = 0, ?string $categorySlug = null): array
{
    if ($categorySlug !== null && $categorySlug !== '') {
        $stmt = $pdo->prepare('
            SELECT * FROM posts
            WHERE status = "published" AND category_slug = :cat
            ORDER BY published_at DESC, id DESC
            LIMIT :lim OFFSET :off
        ');
        $stmt->bindValue(':cat', $categorySlug, PDO::PARAM_STR);
    } else {
        $stmt = $pdo->prepare('
            SELECT * FROM posts
            WHERE status = "published"
            ORDER BY published_at DESC, id DESC
            LIMIT :lim OFFSET :off
        ');
    }
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function db_count_published_posts(PDO $pdo, ?string $categorySlug = null): int
{
    if ($categorySlug !== null && $categorySlug !== '') {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM posts WHERE status = "published" AND category_slug = :cat');
        $stmt->execute([':cat' => $categorySlug]);
        return (int) $stmt->fetchColumn();
    }
    return (int) $pdo->query('SELECT COUNT(*) FROM posts WHERE status = "published"')->fetchColumn();
}

function db_get_post_by_slug(PDO $pdo, string $slug, bool $includeDraft = false): ?array
{
    if ($includeDraft) {
        $stmt = $pdo->prepare('SELECT * FROM posts WHERE slug = :s LIMIT 1');
    } else {
        $stmt = $pdo->prepare('SELECT * FROM posts WHERE slug = :s AND status = "published" LIMIT 1');
    }
    $stmt->execute([':s' => $slug]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function db_get_post_by_id(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM posts WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function db_get_related_posts(PDO $pdo, int $excludeId, string $categorySlug, int $limit = 3): array
{
    $stmt = $pdo->prepare('
        SELECT id, title, slug, category, category_slug, excerpt, cover_image, cover_alt, published_at, content
        FROM posts
        WHERE status = "published" AND id != :id
        ORDER BY CASE WHEN category_slug = :cat THEN 0 ELSE 1 END, published_at DESC, id DESC
        LIMIT :lim
    ');
    $stmt->bindValue(':id', $excludeId, PDO::PARAM_INT);
    $stmt->bindValue(':cat', $categorySlug, PDO::PARAM_STR);
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function db_get_categories(PDO $pdo, bool $publishedOnly = true): array
{
    $where = $publishedOnly ? 'WHERE status = "published"' : '';
    $stmt = $pdo->query("
        SELECT category, category_slug, COUNT(*) AS total
        FROM posts
        {$where}
        GROUP BY category_slug
        ORDER BY total DESC, category ASC
    ");
    return $stmt->fetchAll();
}

function db_search_posts(PDO $pdo, string $query, int $limit = 30): array
{
    $q = trim($query);
    if ($q === '') {
        return [];
    }
    $lowerQ = strtr($q, ['İ' => 'i', 'I' => 'ı', 'Ğ' => 'ğ', 'Ü' => 'ü', 'Ş' => 'ş', 'Ö' => 'ö', 'Ç' => 'ç']);
    $lowerQ = function_exists('mb_strtolower') ? mb_strtolower($lowerQ, 'UTF-8') : strtolower($lowerQ);
    $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $lowerQ) . '%';

    try {
        $stmt = $pdo->prepare("
            SELECT * FROM posts
            WHERE status = 'published'
              AND (tr_lower(title) LIKE :q1 ESCAPE '\\' OR tr_lower(excerpt) LIKE :q2 ESCAPE '\\' OR tr_lower(content) LIKE :q3 ESCAPE '\\' OR tr_lower(category) LIKE :q4 ESCAPE '\\')
            ORDER BY published_at DESC, id DESC
            LIMIT :lim
        ");
        $stmt->bindValue(':q1', $like, PDO::PARAM_STR);
        $stmt->bindValue(':q2', $like, PDO::PARAM_STR);
        $stmt->bindValue(':q3', $like, PDO::PARAM_STR);
        $stmt->bindValue(':q4', $like, PDO::PARAM_STR);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        $fallbackLike = '%' . $q . '%';
        $stmt = $pdo->prepare("
            SELECT * FROM posts
            WHERE status = 'published'
              AND (title LIKE :q1 OR excerpt LIKE :q2 OR content LIKE :q3)
            ORDER BY published_at DESC, id DESC
            LIMIT :lim
        ");
        $stmt->bindValue(':q1', $fallbackLike, PDO::PARAM_STR);
        $stmt->bindValue(':q2', $fallbackLike, PDO::PARAM_STR);
        $stmt->bindValue(':q3', $fallbackLike, PDO::PARAM_STR);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}

function db_admin_list_posts(PDO $pdo, string $statusFilter = '', string $search = ''): array
{
    $clauses = [];
    $params = [];

    if ($statusFilter === 'published' || $statusFilter === 'draft') {
        $clauses[] = 'status = :status';
        $params[':status'] = $statusFilter;
    }
    if (trim($search) !== '') {
        $qLike = '%' . trim($search) . '%';
        $clauses[] = '(title LIKE :q1 OR category LIKE :q2 OR slug LIKE :q3)';
        $params[':q1'] = $qLike;
        $params[':q2'] = $qLike;
        $params[':q3'] = $qLike;
    }

    $where = !empty($clauses) ? ('WHERE ' . implode(' AND ', $clauses)) : '';
    $stmt = $pdo->prepare("SELECT id, title, slug, category, status, published_at, updated_at FROM posts {$where} ORDER BY updated_at DESC, id DESC");
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function db_save_post(PDO $pdo, array $data, ?int $id = null): int
{
    $now = date('Y-m-d H:i:s');
    $title = trim((string) ($data['title'] ?? ''));
    $category = trim((string) ($data['category'] ?? ''));
    if ($category === '') {
        $category = 'Genel';
    }
    $categorySlug = slugify($category, 'genel');

    $rawSlug = trim((string) ($data['slug'] ?? ''));
    $slug = ensure_unique_slug($pdo, $rawSlug !== '' ? $rawSlug : $title, $id);

    $content = sanitize_html((string) ($data['content'] ?? ''));
    $excerpt = trim((string) ($data['excerpt'] ?? ''));
    if ($excerpt === '') {
        $excerpt = make_excerpt($content, 165);
    }

    $coverImage = trim((string) ($data['cover_image'] ?? ''));
    $coverAlt = trim((string) ($data['cover_alt'] ?? ''));
    $metaTitle = trim((string) ($data['meta_title'] ?? ''));
    $metaDescription = trim((string) ($data['meta_description'] ?? ''));
    $status = (($data['status'] ?? 'draft') === 'published') ? 'published' : 'draft';

    $publishedAt = trim((string) ($data['published_at'] ?? ''));
    if ($publishedAt === '' || strtotime($publishedAt) === false) {
        $publishedAt = $now;
    } else {
        $publishedAt = date('Y-m-d H:i:s', strtotime($publishedAt));
    }

    if ($id !== null) {
        $stmt = $pdo->prepare('
            UPDATE posts SET
                title = :title,
                slug = :slug,
                category = :category,
                category_slug = :category_slug,
                excerpt = :excerpt,
                content = :content,
                cover_image = :cover_image,
                cover_alt = :cover_alt,
                meta_title = :meta_title,
                meta_description = :meta_description,
                status = :status,
                published_at = :published_at,
                updated_at = :updated_at
            WHERE id = :id
        ');
        $stmt->execute([
            ':title' => $title,
            ':slug' => $slug,
            ':category' => $category,
            ':category_slug' => $categorySlug,
            ':excerpt' => $excerpt,
            ':content' => $content,
            ':cover_image' => $coverImage,
            ':cover_alt' => $coverAlt,
            ':meta_title' => $metaTitle,
            ':meta_description' => $metaDescription,
            ':status' => $status,
            ':published_at' => $publishedAt,
            ':updated_at' => $now,
            ':id' => $id,
        ]);
        return $id;
    }

    $stmt = $pdo->prepare('
        INSERT INTO posts (
            title, slug, category, category_slug, excerpt, content,
            cover_image, cover_alt, meta_title, meta_description,
            status, published_at, created_at, updated_at
        ) VALUES (
            :title, :slug, :category, :category_slug, :excerpt, :content,
            :cover_image, :cover_alt, :meta_title, :meta_description,
            :status, :published_at, :created_at, :updated_at
        )
    ');
    $stmt->execute([
        ':title' => $title,
        ':slug' => $slug,
        ':category' => $category,
        ':category_slug' => $categorySlug,
        ':excerpt' => $excerpt,
        ':content' => $content,
        ':cover_image' => $coverImage,
        ':cover_alt' => $coverAlt,
        ':meta_title' => $metaTitle,
        ':meta_description' => $metaDescription,
        ':status' => $status,
        ':published_at' => $publishedAt,
        ':created_at' => $now,
        ':updated_at' => $now,
    ]);
    return (int) $pdo->lastInsertId();
}

function db_delete_post(PDO $pdo, int $id): void
{
    $stmt = $pdo->prepare('DELETE FROM posts WHERE id = :id');
    $stmt->execute([':id' => $id]);
}

function db_seed_sample_draft(PDO $pdo): void
{
    $count = (int) $pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn();
    if ($count > 0) {
        return;
    }

    $sampleHtml = <<<'HTML'
<p>Televizyonunuzu açtığınızda ses net bir şekilde geliyor ancak ekran tamamen siyah kalıyorsa, en yaygın nedenlerden biri <strong>LED bar (arka aydınlatma) arızasıdır</strong>. Bu rehberde arızayı evde nasıl tespit edebileceğinizi adım adım inceliyoruz.</p>
<h2>Fener Testi ile LED Bar Arızası Nasıl Anlaşılır?</h2>
<p>Ekran panelinin sağlam olup olmadığını anlamak için karanlık bir odada telefonunuzun flaşını ekrana yaklaştırarak açılı şekilde tutun. Ekranda silik de olsa menü veya görüntü hareketi seçebiliyorsanız LCD panel çalışıyor, ancak arka aydınlatmayı sağlayan LED şeritler yanmıyor demektir.</p>
<div class="callout callout-tip"><strong>İpucu:</strong> Tek bir LED çipinin bile yanması seri bağlı barlarda tüm arka aydınlatmanın kesilmesine yol açabilir. Parça değişimi yapılırken yalnızca tek şeridi değil tüm seti değiştirmek uzun ömür açısından daha sağlıklıdır.</div>
<h2>LED Barlar Neden Bozulur?</h2>
<ul>
<li><strong>Yüksek arka ışık ayarı:</strong> Arka ışık seviyesini sürekli %100'de kullanmak LED'lerin aşırı ısınmasına yol açar.</li>
<li><strong>Yetersiz havalandırma:</strong> Televizyonun duvara çok yakın veya kapalı niş içinde konumlandırılması ısı birikimini artırır.</li>
<li><strong>Voltaj dalgalanmaları:</strong> Besleme kartındaki dalgalanmalar LED sürücü devresini zorlayabilir.</li>
</ul>
<h2>Doğru Yedek Parça Nasıl Belirlenir?</h2>
<p>Aynı televizyon modelinde dahi farklı üretim serilerinde değişik panel ve LED bar kodları bulunabilir. Bu yüzden parça seçmeden önce TV arka etiketindeki tam model kodunun ve mümkünse mevcut bar üzerindeki seri kodunun kontrol edilmesi gerekir.</p>
<h3>Önleyici Bakım Önerisi</h3>
<p>Yeni LED bar takıldıktan sonra televizyonun görüntü menüsünden <em>Arka Işık (Backlight)</em> değerini %70–%80 aralığına çekmek, yeni barların kullanım ömrünü belirgin şekilde uzatır.</p>
HTML;

    db_save_post($pdo, [
        'title' => 'Televizyonda Ses Var Görüntü Yok: LED Bar Arızası Nasıl Anlaşılır?',
        'slug' => 'televizyonda-ses-var-goruntu-yok-led-bar-arizasi',
        'category' => 'Arıza Rehberi',
        'excerpt' => 'TV açıldığında ses gelmesine rağmen ekran karanlık kalıyorsa fener testi ile LED bar arızasını nasıl tespit edebileceğinizi ve dikkat edilmesi gerekenleri öğrenin.',
        'content' => $sampleHtml,
        'meta_title' => 'TV Ses Var Görüntü Yok: LED Bar Arızası Tespit Rehberi',
        'meta_description' => 'Televizyonda ses var görüntü yok sorunu neden olur? Fener testi ile LED bar arızasını anlama ve doğru parça seçimi hakkında pratik rehber.',
        'status' => 'draft',
    ]);
}
