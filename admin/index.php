<?php
/**
 * Minimal Blog Yönetim Paneli
 * Yalnızca yazı ekleme/düzenleme/silme ve temel site kimliği ayarlarını içerir.
 */

define('IS_ADMIN_ENTRY', true);
require_once dirname(__DIR__) . '/app/bootstrap.php';

header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Robots-Tag: noindex, nofollow', true);

$action = (string) ($_GET['action'] ?? 'list');
$needsSetup = auth_needs_setup($pdo);

// İlk kurulum tamamlanmadıysa yalnızca setup ekranına izin ver
if ($needsSetup && $action !== 'setup') {
    redirect_to('?action=setup');
}
if (!$needsSetup && $action === 'setup') {
    redirect_to('?action=login');
}

// -----------------------------------------------------------------------------
// İLK KURULUM (Tek seferlik)
// -----------------------------------------------------------------------------
$setupError = '';
if ($action === 'setup' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['_csrf'] ?? null)) {
        $setupError = 'Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.';
    } else {
        $siteTitle = trim((string) ($_POST['site_title'] ?? ''));
        $siteTagline = trim((string) ($_POST['site_tagline'] ?? ''));
        $themeChoice = (string) ($_POST['theme'] ?? 'dergi');
        if (!in_array($themeChoice, ['dergi', 'teknik', 'minimal'], true)) {
            $themeChoice = 'dergi';
        }
        $defaultAccents = [
            'dergi' => '#b45309',
            'teknik' => '#1d4ed8',
            'minimal' => '#047857',
        ];
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $password2 = (string) ($_POST['password2'] ?? '');

        if ($siteTitle === '') {
            $setupError = 'Lütfen site adını girin.';
        } elseif ($password !== $password2) {
            $setupError = 'Girilen şifreler birbiriyle eşleşmiyor.';
        } else {
            $res = auth_create_user($pdo, $username, $password);
            if (!$res['ok']) {
                $setupError = $res['error'];
            } else {
                save_settings($pdo, [
                    'site_title' => $siteTitle,
                    'site_tagline' => $siteTagline,
                    'site_description' => $siteTagline !== '' ? $siteTagline : ($siteTitle . ' bilgilendirici rehberler ve yazılar.'),
                    'theme' => $themeChoice,
                    'accent_color' => $defaultAccents[$themeChoice],
                ]);
                if (!empty($_POST['seed_sample'])) {
                    db_seed_sample_draft($pdo);
                }
                auth_attempt_login($pdo, $username, $password);
                flash_set('success', 'Kurulum tamamlandı! İlk blog yazınızı hemen ekleyebilirsiniz.');
                redirect_to('?action=list');
            }
        }
    }
}

// -----------------------------------------------------------------------------
// GİRİŞ / ÇIKIŞ
// -----------------------------------------------------------------------------
$loginError = '';
if ($action === 'login') {
    if (auth_is_logged_in()) {
        redirect_to('?action=list');
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!verify_csrf($_POST['_csrf'] ?? null)) {
            $loginError = 'Oturum anahtarı geçersiz. Lütfen tekrar deneyin.';
        } else {
            $res = auth_attempt_login($pdo, (string) ($_POST['username'] ?? ''), (string) ($_POST['password'] ?? ''));
            if ($res['ok']) {
                redirect_to('?action=list');
            }
            $loginError = $res['error'];
        }
    }
}

if ($action === 'logout' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (verify_csrf($_POST['_csrf'] ?? null)) {
        auth_logout();
    }
    redirect_to('?action=login');
}

// Giriş gerektiren tüm işlemler için kontrol
if (!in_array($action, ['setup', 'login'], true) && !auth_is_logged_in()) {
    if ($action === 'upload_image') {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Oturum süresi doldu.']);
        exit;
    }
    redirect_to('?action=login');
}

// -----------------------------------------------------------------------------
// AJAX GÖRSEL YÜKLEME (Editör içi görsel ekleme)
// -----------------------------------------------------------------------------
if ($action === 'upload_image' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    if (!verify_csrf($_POST['_csrf'] ?? null)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Geçersiz güvenlik anahtarı.']);
        exit;
    }
    if (empty($_FILES['image'])) {
        echo json_encode(['ok' => false, 'error' => 'Dosya bulunamadı.']);
        exit;
    }
    $up = handle_image_upload($_FILES['image'], $config);
    if (!$up['ok']) {
        echo json_encode(['ok' => false, 'error' => $up['error']]);
        exit;
    }
    echo json_encode([
        'ok' => true,
        'path' => $up['path'],
        'url' => rel_url($up['path']),
    ]);
    exit;
}

// -----------------------------------------------------------------------------
// YAZI SİLME
// -----------------------------------------------------------------------------
if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['_csrf'] ?? null)) {
        flash_set('error', 'Güvenlik doğrulaması başarısız.');
        redirect_to('?action=list');
    }
    $id = (int) ($_POST['id'] ?? 0);
    if ($id > 0) {
        db_delete_post($pdo, $id);
        flash_set('success', 'Yazı silindi.');
    }
    redirect_to('?action=list');
}

// -----------------------------------------------------------------------------
// YAZI KAYDETME (Yeni / Düzenle)
// -----------------------------------------------------------------------------
$formError = '';
$editPost = null;

if ($action === 'edit') {
    $id = (int) ($_GET['id'] ?? 0);
    $editPost = $id > 0 ? db_get_post_by_id($pdo, $id) : null;
    if (!$editPost) {
        flash_set('error', 'Düzenlenecek yazı bulunamadı.');
        redirect_to('?action=list');
    }
}

if (($action === 'new' || $action === 'edit') && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['_csrf'] ?? null)) {
        $formError = 'Güvenlik anahtarı geçersiz. Lütfen tekrar deneyin.';
    } else {
        $postId = ($action === 'edit') ? (int) ($_POST['id'] ?? 0) : null;
        if ($action === 'edit' && $postId <= 0) {
            $postId = null;
        }
        $title = trim((string) ($_POST['title'] ?? ''));
        $coverPath = trim((string) ($_POST['existing_cover'] ?? ''));

        if (!empty($_POST['remove_cover'])) {
            $coverPath = '';
        }

        // Yeni kapak görseli yüklendiyse işle
        if (!empty($_FILES['cover_file']) && ($_FILES['cover_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $up = handle_image_upload($_FILES['cover_file'], $config);
            if (!$up['ok']) {
                $formError = 'Kapak görseli yüklenemedi: ' . $up['error'];
            } else {
                $coverPath = $up['path'];
            }
        }

        // Hangi kaydet butonuna basıldı?
        $status = (string) ($_POST['status'] ?? 'draft');
        if (isset($_POST['save_mode']) && in_array($_POST['save_mode'], ['published', 'draft'], true)) {
            $status = $_POST['save_mode'];
        }

        $submittedData = [
            'title' => $title,
            'slug' => trim((string) ($_POST['slug'] ?? '')),
            'category' => trim((string) ($_POST['category'] ?? 'Genel')),
            'excerpt' => trim((string) ($_POST['excerpt'] ?? '')),
            'content' => sanitize_html((string) ($_POST['content'] ?? '')),
            'cover_image' => $coverPath,
            'cover_alt' => trim((string) ($_POST['cover_alt'] ?? '')),
            'meta_title' => trim((string) ($_POST['meta_title'] ?? '')),
            'meta_description' => trim((string) ($_POST['meta_description'] ?? '')),
            'status' => $status,
            'published_at' => str_replace('T', ' ', trim((string) ($_POST['published_at'] ?? ''))),
        ];

        if ($title === '') {
            $formError = 'Lütfen yazı başlığını girin.';
        }

        if ($formError === '') {
            $savedId = db_save_post($pdo, $submittedData, $postId);
            $msg = ($status === 'published') ? 'Yazı kaydedildi ve yayınlandı.' : 'Yazı taslak olarak kaydedildi.';
            flash_set('success', $msg);
            redirect_to('?action=edit&id=' . $savedId);
        } else {
            $editPost = array_merge($editPost ?: [], $submittedData);
            if ($postId) {
                $editPost['id'] = $postId;
            }
        }
    }
}

// -----------------------------------------------------------------------------
// SİTE AYARLARI (Tema, site adı, Google doğrulama, şifre güncelleme)
// -----------------------------------------------------------------------------
$settingsError = '';
if ($action === 'settings' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['_csrf'] ?? null)) {
        $settingsError = 'Güvenlik anahtarı geçersiz.';
    } else {
        $themeChoice = (string) ($_POST['theme'] ?? $settings['theme']);
        if (!in_array($themeChoice, ['dergi', 'teknik', 'minimal'], true)) {
            $themeChoice = 'dergi';
        }
        $perPage = max(3, min(30, (int) ($_POST['posts_per_page'] ?? 10)));

        $newSettings = [
            'site_title' => trim((string) ($_POST['site_title'] ?? $settings['site_title'])),
            'site_tagline' => trim((string) ($_POST['site_tagline'] ?? '')),
            'site_description' => trim((string) ($_POST['site_description'] ?? '')),
            'theme' => $themeChoice,
            'accent_color' => sanitize_hex_color((string) ($_POST['accent_color'] ?? ''), '#1d4ed8'),
            'author_name' => trim((string) ($_POST['author_name'] ?? 'Editör')),
            'contact_email' => trim((string) ($_POST['contact_email'] ?? '')),
            'footer_text' => trim((string) ($_POST['footer_text'] ?? '')),
            'posts_per_page' => (string) $perPage,
            'google_verification' => sanitize_google_verification((string) ($_POST['google_verification'] ?? '')),
            'about_html' => sanitize_html((string) ($_POST['about_html'] ?? '')),
            'privacy_html' => sanitize_html((string) ($_POST['privacy_html'] ?? '')),
        ];

        if ($newSettings['site_title'] === '') {
            $settingsError = 'Site adı boş bırakılamaz.';
        }

        // İsteğe bağlı şifre değişikliği
        $newPass = (string) ($_POST['new_password'] ?? '');
        $newPass2 = (string) ($_POST['new_password2'] ?? '');
        if ($settingsError === '' && $newPass !== '') {
            if ($newPass !== $newPass2) {
                $settingsError = 'Yeni şifreler eşleşmiyor.';
            } else {
                $pRes = auth_update_password($pdo, (int) $_SESSION['_admin_user_id'], $newPass);
                if (!$pRes['ok']) {
                    $settingsError = $pRes['error'];
                }
            }
        }

        if ($settingsError === '') {
            save_settings($pdo, $newSettings);
            flash_set('success', 'Site ayarları güncellendi.');
            redirect_to('?action=settings');
        } else {
            $settings = array_merge($settings, $newSettings);
        }
    }
}

$flash = flash_get();
$existingCategories = db_get_categories($pdo, false);
$assetVer = '1.0.0';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Yönetim — <?= e($settings['site_title']) ?></title>
    <link rel="stylesheet" href="<?= e(rel_url('assets/css/admin.css?v=' . $assetVer)) ?>">
</head>
<body class="admin-body">

<?php if ($action === 'setup'): ?>
    <div class="auth-wrap">
        <div class="auth-card auth-card-wide">
            <h1>Blog İlk Kurulumu</h1>
            <p class="muted">Tek seferlik bu adımla sitenizin görünümünü ve yönetici girişini belirleyin.</p>

            <?php if ($setupError !== ''): ?>
                <div class="alert alert-error"><?= e($setupError) ?></div>
            <?php endif; ?>

            <form method="post" action="?action=setup" class="stack">
                <?= csrf_field() ?>

                <div class="field">
                    <label for="site_title">Site Adı *</label>
                    <input type="text" id="site_title" name="site_title" required placeholder="Örn: Ekran &amp; LED Bilgi Rehberi" value="<?= e($_POST['site_title'] ?? '') ?>">
                </div>

                <div class="field">
                    <label for="site_tagline">Kısa Açıklama / Slogan</label>
                    <input type="text" id="site_tagline" name="site_tagline" placeholder="Örn: TV LED sistemleri, ekran teknolojileri ve arıza rehberleri" value="<?= e($_POST['site_tagline'] ?? '') ?>">
                </div>

                <div class="field">
                    <label>Görünüm Teması Seçin <span class="hint">(Her site için farklı tema seçmeniz doğal görünüm sağlar)</span></label>
                    <div class="theme-picker">
                        <?php
                        $selTheme = (string) ($_POST['theme'] ?? 'dergi');
                        $themes = [
                            'dergi' => ['Dergi / Editoryal', 'Sıcak tonlar, serif başlıklar, öne çıkan büyük yazı + 2 sütun grid'],
                            'teknik' => ['Teknik Rehber', 'Keskin mavi/gri, sağ menü, sabit İçindekiler, dokümantasyon havası'],
                            'minimal' => ['Minimal Okuma', 'Tek sütun beyaz tasarım, dikkat dağıtmayan sade yazı listesi'],
                        ];
                        foreach ($themes as $tKey => $tInfo):
                        ?>
                        <label class="theme-option">
                            <input type="radio" name="theme" value="<?= e($tKey) ?>" <?= $selTheme === $tKey ? 'checked' : '' ?>>
                            <span class="theme-card">
                                <strong><?= e($tInfo[0]) ?></strong>
                                <small><?= e($tInfo[1]) ?></small>
                            </span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <hr class="sep">

                <div class="grid-2">
                    <div class="field">
                        <label for="username">Yönetici Kullanıcı Adı *</label>
                        <input type="text" id="username" name="username" required autocomplete="username" placeholder="ornek: editor" value="<?= e($_POST['username'] ?? '') ?>">
                    </div>
                    <div class="field">
                        <label for="password">Şifre (En az 8 karakter) *</label>
                        <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password">
                    </div>
                </div>

                <div class="field">
                    <label for="password2">Şifre Tekrar *</label>
                    <input type="password" id="password2" name="password2" required minlength="8" autocomplete="new-password">
                </div>

                <label class="checkbox-row">
                    <input type="checkbox" name="seed_sample" value="1" checked>
                    <span>1 adet örnek TV LED arıza rehberi yazısını <strong>Taslak</strong> olarak ekle (yayınlanmaz)</span>
                </label>

                <button type="submit" class="btn btn-primary btn-lg">Kurulumu Tamamla ve Başla</button>
            </form>
        </div>
    </div>

<?php elseif ($action === 'login'): ?>
    <div class="auth-wrap">
        <div class="auth-card">
            <h1><?= e($settings['site_title']) ?></h1>
            <p class="muted">Blog yönetim paneline giriş yapın.</p>

            <?php if ($loginError !== ''): ?>
                <div class="alert alert-error"><?= e($loginError) ?></div>
            <?php endif; ?>

            <form method="post" action="?action=login" class="stack">
                <?= csrf_field() ?>
                <div class="field">
                    <label for="username">Kullanıcı Adı</label>
                    <input type="text" id="username" name="username" required autofocus autocomplete="username" value="<?= e($_POST['username'] ?? '') ?>">
                </div>
                <div class="field">
                    <label for="password">Şifre</label>
                    <input type="password" id="password" name="password" required autocomplete="current-password">
                </div>
                <button type="submit" class="btn btn-primary btn-lg">Giriş Yap</button>
            </form>
            <p class="auth-back"><a href="<?= e(rel_url('')) ?>">&larr; Siteye Dön</a></p>
        </div>
    </div>

<?php else: ?>
    <!-- ÜST MENÜ -->
    <header class="topbar">
        <div class="topbar-inner">
            <div class="topbar-left">
                <a href="?action=list" class="brand"><?= e($settings['site_title']) ?></a>
                <a href="<?= e(rel_url('')) ?>" target="_blank" rel="noopener" class="view-site">Siteyi Gör &#8599;</a>
            </div>
            <nav class="topbar-nav">
                <a href="?action=list" class="<?= $action === 'list' ? 'active' : '' ?>">Yazılar</a>
                <a href="?action=new" class="btn btn-primary btn-sm">+ Yeni Yazı</a>
                <a href="?action=settings" class="<?= $action === 'settings' ? 'active' : '' ?>">Site Ayarları</a>
                <form method="post" action="?action=logout" class="inline-form">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn-link">Çıkış</button>
                </form>
            </nav>
        </div>
    </header>

    <main class="admin-main">
        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
        <?php endif; ?>

        <?php if ($action === 'list'): ?>
            <?php
            $statusFilter = (string) ($_GET['status'] ?? '');
            $q = trim((string) ($_GET['q'] ?? ''));
            $posts = db_admin_list_posts($pdo, $statusFilter, $q);
            $allCount = (int) $pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn();
            $pubCount = (int) $pdo->query('SELECT COUNT(*) FROM posts WHERE status = "published"')->fetchColumn();
            $draftCount = $allCount - $pubCount;
            ?>
            <div class="page-head">
                <div>
                    <h1>Blog Yazıları</h1>
                    <p class="muted">Toplam <?= $allCount ?> yazı (<?= $pubCount ?> yayında, <?= $draftCount ?> taslak)</p>
                </div>
                <a href="?action=new" class="btn btn-primary">+ Yeni Yazı Ekle</a>
            </div>

            <div class="toolbar-row">
                <div class="filter-tabs">
                    <a href="?action=list" class="<?= $statusFilter === '' ? 'active' : '' ?>">Tümü (<?= $allCount ?>)</a>
                    <a href="?action=list&amp;status=published" class="<?= $statusFilter === 'published' ? 'active' : '' ?>">Yayında (<?= $pubCount ?>)</a>
                    <a href="?action=list&amp;status=draft" class="<?= $statusFilter === 'draft' ? 'active' : '' ?>">Taslak (<?= $draftCount ?>)</a>
                </div>
                <form method="get" action="" class="search-inline">
                    <input type="hidden" name="action" value="list">
                    <?php if ($statusFilter !== ''): ?>
                        <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
                    <?php endif; ?>
                    <input type="search" name="q" placeholder="Başlık veya kategori ara..." value="<?= e($q) ?>">
                    <button type="submit" class="btn btn-secondary btn-sm">Ara</button>
                </form>
            </div>

            <?php if (empty($posts)): ?>
                <div class="empty-card">
                    <p>Henüz eşleşen bir blog yazısı yok.</p>
                    <a href="?action=new" class="btn btn-primary">İlk Yazınızı Ekleyin</a>
                </div>
            <?php else: ?>
                <div class="card table-card">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Başlık</th>
                                <th>Kategori</th>
                                <th>Durum</th>
                                <th>Yayın Tarihi</th>
                                <th class="col-actions">İşlemler</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($posts as $p): ?>
                                <tr>
                                    <td>
                                        <a href="?action=edit&amp;id=<?= (int) $p['id'] ?>" class="post-title-link"><?= e($p['title']) ?></a>
                                        <div class="post-slug-sub">/yazi/<?= e($p['slug']) ?></div>
                                    </td>
                                    <td><span class="cat-pill"><?= e($p['category']) ?></span></td>
                                    <td>
                                        <?php if ($p['status'] === 'published'): ?>
                                            <span class="badge badge-pub">Yayında</span>
                                        <?php else: ?>
                                            <span class="badge badge-draft">Taslak</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="nowrap muted"><?= e(format_date_tr($p['published_at'])) ?></td>
                                    <td class="col-actions nowrap">
                                        <a href="?action=edit&amp;id=<?= (int) $p['id'] ?>" class="action-link">Düzenle</a>
                                        <?php if ($p['status'] === 'published'): ?>
                                            <a href="<?= e(rel_url('yazi/' . $p['slug'])) ?>" target="_blank" rel="noopener" class="action-link">Gör</a>
                                        <?php else: ?>
                                            <a href="<?= e(rel_url('yazi/' . $p['slug'] . '?preview=1')) ?>" target="_blank" rel="noopener" class="action-link">Önizle</a>
                                        <?php endif; ?>
                                        <form method="post" action="?action=delete" class="inline-form" onsubmit="return confirm('Bu yazıyı kalıcı olarak silmek istediğinize emin misiniz?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                            <button type="submit" class="action-link action-danger">Sil</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

        <?php elseif ($action === 'new' || $action === 'edit'): ?>
            <?php
            $isEdit = ($action === 'edit' && !empty($editPost['id']));
            $pTitle = (string) ($editPost['title'] ?? '');
            $pSlug = (string) ($editPost['slug'] ?? '');
            $pCat = (string) ($editPost['category'] ?? 'Arıza Rehberi');
            $pExcerpt = (string) ($editPost['excerpt'] ?? '');
            $pContent = (string) ($editPost['content'] ?? '');
            $pCover = (string) ($editPost['cover_image'] ?? '');
            $pCoverAlt = (string) ($editPost['cover_alt'] ?? '');
            $pMetaTitle = (string) ($editPost['meta_title'] ?? '');
            $pMetaDesc = (string) ($editPost['meta_description'] ?? '');
            $pStatus = (string) ($editPost['status'] ?? 'published');
            $pPubRaw = (string) ($editPost['published_at'] ?? date('Y-m-d H:i:s'));
            $pPubInput = date('Y-m-d\TH:i', strtotime($pPubRaw) ?: time());
            ?>
            <div class="page-head">
                <div>
                    <h1><?= $isEdit ? 'Yazıyı Düzenle' : 'Yeni Blog Yazısı' ?></h1>
                </div>
                <div class="head-actions">
                    <?php if ($isEdit && $pSlug !== ''): ?>
                        <?php $viewHref = rel_url('yazi/' . $pSlug . ($pStatus === 'published' ? '' : '?preview=1')); ?>
                        <a href="<?= e($viewHref) ?>" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">
                            <?= $pStatus === 'published' ? 'Yazıyı Gör ↗' : 'Taslağı Önizle ↗' ?>
                        </a>
                    <?php endif; ?>
                    <a href="?action=list" class="btn btn-secondary btn-sm">&larr; Listeye Dön</a>
                </div>
            </div>

            <?php if ($formError !== ''): ?>
                <div class="alert alert-error"><?= e($formError) ?></div>
            <?php endif; ?>

            <form method="post" action="<?= $isEdit ? ('?action=edit&id=' . (int) $editPost['id']) : '?action=new' ?>" enctype="multipart/form-data" id="postForm" class="editor-grid">
                <?= csrf_field() ?>
                <?php if ($isEdit): ?>
                    <input type="hidden" name="id" value="<?= (int) $editPost['id'] ?>">
                <?php endif; ?>
                <input type="hidden" name="existing_cover" value="<?= e($pCover) ?>">

                <!-- SOL ANA YAZIM ALANI -->
                <div class="editor-main stack">
                    <div class="card">
                        <div class="field">
                            <label for="postTitle">Yazı Başlığı *</label>
                            <input type="text" id="postTitle" name="title" required class="input-title" placeholder="Örn: LG TV Ekranı Neden Mavi Gösterir? LED Bar Çözümü" value="<?= e($pTitle) ?>">
                        </div>

                        <div class="field slug-field">
                            <label for="postSlug">Kalıcı URL (Slug)</label>
                            <div class="slug-input-wrap">
                                <span class="slug-prefix"><?= e(site_url('yazi/')) ?></span>
                                <input type="text" id="postSlug" name="slug" placeholder="otomatik-olusturulur" value="<?= e($pSlug) ?>" data-manual="<?= $isEdit ? '1' : '0' ?>">
                            </div>
                        </div>
                    </div>

                    <div class="card editor-card">
                        <div class="editor-toolbar" id="editorToolbar" role="toolbar" aria-label="Yazı biçimlendirme">
                            <button type="button" data-cmd="block" data-val="H2" title="Ana Başlık (H2)">H2</button>
                            <button type="button" data-cmd="block" data-val="H3" title="Alt Başlık (H3)">H3</button>
                            <button type="button" data-cmd="block" data-val="P" title="Normal Paragraf">P</button>
                            <span class="tb-sep"></span>
                            <button type="button" data-cmd="bold" title="Kalın"><strong>K</strong></button>
                            <button type="button" data-cmd="italic" title="İtalik"><em>İ</em></button>
                            <span class="tb-sep"></span>
                            <button type="button" data-cmd="insertUnorderedList" title="Madde İşaretli Liste">&bull; Liste</button>
                            <button type="button" data-cmd="insertOrderedList" title="Numaralı Liste">1. Liste</button>
                            <button type="button" data-cmd="blockquote" title="Alıntı">&ldquo; Alıntı</button>
                            <button type="button" data-cmd="callout" title="Bilgi / İpucu Kutusu">Not Kutusu</button>
                            <span class="tb-sep"></span>
                            <button type="button" data-cmd="link" title="Bağlantı Ekle (nofollow / sponsored seçenekli)">Link Ekle</button>
                            <button type="button" data-cmd="image" title="Yazı İçi Görsel Yükle">Görsel</button>
                            <span class="tb-spacer"></span>
                            <button type="button" id="toggleHtmlBtn" class="tb-html-btn" title="HTML Kaynak Görünümü">&lt;/&gt; HTML</button>
                        </div>

                        <div id="visualEditor" class="visual-editor" contenteditable="true" data-placeholder="Bilgilendirici içeriğinizi buraya yazın... H2 ve H3 başlıkları kullandığınızda İçindekiler tablosu otomatik oluşur."><?= $pContent ?></div>
                        <textarea id="htmlContent" name="content" class="html-editor hidden" rows="18"><?= e($pContent) ?></textarea>
                    </div>

                    <!-- SEO ÖNİZLEME VE META ALANLARI -->
                    <div class="card">
                        <h2 class="card-title">SEO Ayarları &amp; Google Önizleme</h2>

                        <div class="serp-preview">
                            <div class="serp-url" id="serpUrl"><?= e(site_url('yazi/' . ($pSlug !== '' ? $pSlug : 'yazi-url'))) ?></div>
                            <div class="serp-title" id="serpTitle"><?= e($pMetaTitle !== '' ? $pMetaTitle : ($pTitle !== '' ? $pTitle : 'Yazı Başlığı Burada Görünür')) ?></div>
                            <div class="serp-desc" id="serpDesc"><?= e($pMetaDesc !== '' ? $pMetaDesc : ($pExcerpt !== '' ? $pExcerpt : 'Meta açıklama girilmezse yazının ilk cümlelerinden otomatik oluşturulur.')) ?></div>
                        </div>

                        <div class="field">
                            <div class="label-row">
                                <label for="metaTitle">SEO Başlığı (Meta Title)</label>
                                <span class="char-count" id="metaTitleCount">0 / 60</span>
                            </div>
                            <input type="text" id="metaTitle" name="meta_title" maxlength="90" placeholder="Boş bırakırsanız yazı başlığı kullanılır" value="<?= e($pMetaTitle) ?>">
                        </div>

                        <div class="field">
                            <div class="label-row">
                                <label for="metaDesc">SEO Açıklaması (Meta Description)</label>
                                <span class="char-count" id="metaDescCount">0 / 160</span>
                            </div>
                            <textarea id="metaDesc" name="meta_description" rows="2" maxlength="200" placeholder="Boş bırakırsanız kısa özet veya ilk paragraf kullanılır"><?= e($pMetaDesc) ?></textarea>
                        </div>
                    </div>
                </div>

                <!-- SAĞ YAYINLAMA VE DETAY SÜTUNU -->
                <aside class="editor-side stack">
                    <div class="card">
                        <h2 class="card-title">Yayınlama</h2>
                        <div class="field">
                            <span class="hint">Mevcut Durum:</span>
                            <div>
                                <?php if ($isEdit && $pStatus === 'published'): ?>
                                    <span class="badge badge-pub">Yayında</span>
                                <?php elseif ($isEdit): ?>
                                    <span class="badge badge-draft">Taslak (Gizli)</span>
                                <?php else: ?>
                                    <span class="badge badge-draft">Henüz Kaydedilmedi</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="field" style="margin-top: 12px;">
                            <label for="publishedAt">Yayın Tarihi</label>
                            <input type="datetime-local" id="publishedAt" name="published_at" value="<?= e($pPubInput) ?>">
                        </div>
                        <div class="publish-actions">
                            <button type="submit" name="save_mode" value="published" class="btn btn-primary btn-block"><?= ($isEdit && $pStatus === 'published') ? 'Güncelle (Yayında Tut)' : 'Kaydet ve Yayınla' ?></button>
                            <button type="submit" name="save_mode" value="draft" class="btn btn-secondary btn-block">Taslak Olarak Kaydet</button>
                        </div>
                    </div>

                    <div class="card">
                        <h2 class="card-title">Kategori &amp; Özet</h2>
                        <div class="field">
                            <label for="postCategory">Kategori</label>
                            <input type="text" id="postCategory" name="category" list="categoryList" placeholder="Örn: Arıza Rehberi" value="<?= e($pCat) ?>">
                            <datalist id="categoryList">
                                <?php foreach ($existingCategories as $c): ?>
                                    <option value="<?= e($c['category']) ?>">
                                <?php endforeach; ?>
                                <option value="Arıza Rehberi">
                                <option value="LED Bar Bilgisi">
                                <option value="Ekran Teknolojileri">
                                <option value="Teknik İpuçları">
                            </datalist>
                        </div>
                        <div class="field">
                            <label for="postExcerpt">Kısa Özet <span class="hint">(Opsiyonel)</span></label>
                            <textarea id="postExcerpt" name="excerpt" rows="3" placeholder="Boş bırakılırsa yazıdan otomatik alınır"><?= e($pExcerpt) ?></textarea>
                        </div>
                    </div>

                    <div class="card">
                        <h2 class="card-title">Kapak Görseli</h2>
                        <?php if ($pCover !== ''): ?>
                            <div class="cover-preview-wrap" id="coverPreviewWrap">
                                <img src="<?= e(rel_url($pCover)) ?>" alt="" class="cover-preview" id="coverPreviewImg">
                                <label class="checkbox-row remove-cover-row">
                                    <input type="checkbox" name="remove_cover" value="1">
                                    <span>Mevcut görseli kaldır</span>
                                </label>
                            </div>
                        <?php else: ?>
                            <div class="cover-preview-wrap hidden" id="coverPreviewWrap">
                                <img src="" alt="" class="cover-preview" id="coverPreviewImg">
                            </div>
                        <?php endif; ?>

                        <div class="field">
                            <label for="coverFile">Görsel Seç (JPG, PNG, WebP)</label>
                            <input type="file" id="coverFile" name="cover_file" accept="image/jpeg,image/png,image/webp">
                            <small class="hint">Otomatik olarak optimize edilir ve mümkünse WebP formatına çevrilir.</small>
                        </div>
                        <div class="field">
                            <label for="coverAlt">Görsel Alt Metni (SEO)</label>
                            <input type="text" id="coverAlt" name="cover_alt" placeholder="Örn: TV LED bar değişimi örneği" value="<?= e($pCoverAlt) ?>">
                        </div>
                    </div>
                </aside>
            </form>

            <!-- AKILLI LİNK MODALI -->
            <div class="modal-backdrop hidden" id="linkModal" role="dialog" aria-modal="true" aria-labelledby="linkModalTitle">
                <div class="modal-box">
                    <h3 id="linkModalTitle">Bağlantı Ekle</h3>
                    <div class="stack">
                        <div class="field">
                            <label for="modalLinkText">Görünecek Metin</label>
                            <input type="text" id="modalLinkText" placeholder="Örn: uyumlu Vestel LED bar çeşitleri">
                        </div>
                        <div class="field">
                            <label for="modalLinkUrl">Hedef URL *</label>
                            <input type="url" id="modalLinkUrl" placeholder="https://ledteknoloji.com.tr/...">
                        </div>
                        <div class="checkbox-group">
                            <label class="checkbox-row">
                                <input type="checkbox" id="modalLinkBlank" checked>
                                <span>Yeni sekmede aç (<code>target="_blank"</code>)</span>
                            </label>
                            <label class="checkbox-row">
                                <input type="checkbox" id="modalLinkNofollow">
                                <span><code>rel="nofollow"</code> ekle</span>
                            </label>
                            <label class="checkbox-row">
                                <input type="checkbox" id="modalLinkSponsored">
                                <span><code>rel="sponsored"</code> ekle (ticari yönlendirme)</span>
                            </label>
                        </div>
                        <div class="modal-actions">
                            <button type="button" class="btn btn-secondary" id="linkModalCancel">Vazgeç</button>
                            <button type="button" class="btn btn-primary" id="linkModalInsert">Bağlantıyı Ekle</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- İÇERİK İÇİ GÖRSEL YÜKLEME MODALI -->
            <div class="modal-backdrop hidden" id="imageModal" role="dialog" aria-modal="true" aria-labelledby="imageModalTitle">
                <div class="modal-box">
                    <h3 id="imageModalTitle">Yazı İçi Görsel Ekle</h3>
                    <div class="stack">
                        <div class="field">
                            <label for="modalImageFile">Görsel Dosyası (JPG, PNG, WebP) *</label>
                            <input type="file" id="modalImageFile" accept="image/jpeg,image/png,image/webp">
                        </div>
                        <div class="field">
                            <label for="modalImageAlt">Alt Metin (SEO için önerilir)</label>
                            <input type="text" id="modalImageAlt" placeholder="Örn: Direct LED arka aydınlatma şeması">
                        </div>
                        <div class="field">
                            <label for="modalImageCaption">Görsel Altyazısı (Opsiyonel)</label>
                            <input type="text" id="modalImageCaption" placeholder="Görselin altında küçük açıklama">
                        </div>
                        <div id="modalImageError" class="alert alert-error hidden"></div>
                        <div class="modal-actions">
                            <button type="button" class="btn btn-secondary" id="imageModalCancel">Vazgeç</button>
                            <button type="button" class="btn btn-primary" id="imageModalUpload">Yükle ve Ekle</button>
                        </div>
                    </div>
                </div>
            </div>

            <script>
                window.BLOG_ADMIN = {
                    csrf: <?= json_encode(csrf_token()) ?>,
                    uploadUrl: '?action=upload_image',
                    sitePostPrefix: <?= json_encode(site_url('yazi/')) ?>,
                    siteTitle: <?= json_encode($settings['site_title']) ?>
                };
            </script>
            <script src="<?= e(rel_url('assets/js/editor.js?v=' . $assetVer)) ?>"></script>

        <?php elseif ($action === 'settings'): ?>
            <div class="page-head">
                <div>
                    <h1>Site Ayarları</h1>
                    <p class="muted">Her blog sitesi için farklı tema, renk ve yayın bilgileri tanımlayabilirsiniz.</p>
                </div>
                <a href="?action=list" class="btn btn-secondary btn-sm">&larr; Yazılara Dön</a>
            </div>

            <?php if ($settingsError !== ''): ?>
                <div class="alert alert-error"><?= e($settingsError) ?></div>
            <?php endif; ?>

            <form method="post" action="?action=settings" class="stack settings-form">
                <?= csrf_field() ?>

                <div class="card stack">
                    <h2 class="card-title">Yayın Kimliği ve Görünüm</h2>
                    <div class="grid-2">
                        <div class="field">
                            <label for="s_title">Site Adı *</label>
                            <input type="text" id="s_title" name="site_title" required value="<?= e($settings['site_title']) ?>">
                        </div>
                        <div class="field">
                            <label for="s_author">Varsayılan Yazar Adı</label>
                            <input type="text" id="s_author" name="author_name" value="<?= e($settings['author_name']) ?>">
                        </div>
                    </div>

                    <div class="field">
                        <label for="s_tagline">Slogan / Alt Başlık</label>
                        <input type="text" id="s_tagline" name="site_tagline" value="<?= e($settings['site_tagline']) ?>">
                    </div>

                    <div class="field">
                        <label for="s_desc">Site SEO Açıklaması (Ana Sayfa Meta Description)</label>
                        <textarea id="s_desc" name="site_description" rows="2"><?= e($settings['site_description']) ?></textarea>
                    </div>

                    <div class="field">
                        <label>Tema Tasarımı</label>
                        <div class="theme-picker">
                            <?php
                            $themes = [
                                'dergi' => ['Dergi / Editoryal', 'Sıcak krem arka plan, serif başlıklar, büyük öne çıkan kart'],
                                'teknik' => ['Teknik Rehber', 'Açık gri/beyaz kartlar, yan menü, sabit İçindekiler'],
                                'minimal' => ['Minimal Okuma', 'Tek sütun beyaz tasarım, ultra sade liste'],
                            ];
                            foreach ($themes as $tKey => $tInfo):
                            ?>
                            <label class="theme-option">
                                <input type="radio" name="theme" value="<?= e($tKey) ?>" <?= $settings['theme'] === $tKey ? 'checked' : '' ?>>
                                <span class="theme-card">
                                    <strong><?= e($tInfo[0]) ?></strong>
                                    <small><?= e($tInfo[1]) ?></small>
                                </span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="grid-3">
                        <div class="field">
                            <label for="s_accent">Vurgu Rengi</label>
                            <input type="color" id="s_accent" name="accent_color" value="<?= e(sanitize_hex_color($settings['accent_color'], '#1d4ed8')) ?>" class="color-input">
                        </div>
                        <div class="field">
                            <label for="s_perpage">Sayfa Başına Yazı</label>
                            <input type="number" id="s_perpage" name="posts_per_page" min="3" max="30" value="<?= (int) $settings['posts_per_page'] ?>">
                        </div>
                        <div class="field">
                            <label for="s_email">İletişim E-posta</label>
                            <input type="email" id="s_email" name="contact_email" value="<?= e($settings['contact_email']) ?>">
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="field">
                            <label for="s_footer">Alt Bilgi (Footer) Metni</label>
                            <input type="text" id="s_footer" name="footer_text" value="<?= e($settings['footer_text']) ?>">
                        </div>
                        <div class="field">
                            <label for="s_gsc">Google Search Console Doğrulama Kodu</label>
                            <input type="text" id="s_gsc" name="google_verification" placeholder="Meta etiketini veya content kodunu yapıştırın" value="<?= e($settings['google_verification']) ?>">
                        </div>
                    </div>
                </div>

                <div class="card stack">
                    <h2 class="card-title">Hakkımızda &amp; Gizlilik Politikası Sayfaları</h2>
                    <div class="field">
                        <label for="s_about">Hakkımızda İçeriği (HTML destekler)</label>
                        <textarea id="s_about" name="about_html" rows="5"><?= e($settings['about_html']) ?></textarea>
                    </div>
                    <div class="field">
                        <label for="s_privacy">Gizlilik Politikası İçeriği (HTML destekler)</label>
                        <textarea id="s_privacy" name="privacy_html" rows="5"><?= e($settings['privacy_html']) ?></textarea>
                    </div>
                </div>

                <div class="card stack">
                    <h2 class="card-title">Şifre Değiştir <span class="hint">(Değiştirmek istemiyorsanız boş bırakın)</span></h2>
                    <div class="grid-2">
                        <div class="field">
                            <label for="s_pass">Yeni Şifre (En az 8 karakter)</label>
                            <input type="password" id="s_pass" name="new_password" minlength="8" autocomplete="new-password">
                        </div>
                        <div class="field">
                            <label for="s_pass2">Yeni Şifre Tekrar</label>
                            <input type="password" id="s_pass2" name="new_password2" minlength="8" autocomplete="new-password">
                        </div>
                    </div>
                </div>

                <div>
                    <button type="submit" class="btn btn-primary btn-lg">Ayarları Kaydet</button>
                </div>
            </form>
        <?php endif; ?>
    </main>
<?php endif; ?>

</body>
</html>
