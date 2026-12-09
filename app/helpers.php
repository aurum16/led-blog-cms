<?php
/**
 * Yardımcı fonksiyonlar: kaçış, Türkçe slug, CSRF, HTML temizleme,
 * İçindekiler (TOC) üretimi, güvenli görsel yükleme ve tarih formatlama.
 */

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access denied.');
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function mb_strlen_safe(string $str): int
{
    return function_exists('mb_strlen') ? mb_strlen($str, 'UTF-8') : strlen($str);
}

function mb_substr_safe(string $str, int $start, ?int $length = null): string
{
    if (function_exists('mb_substr')) {
        return $length === null ? mb_substr($str, $start, null, 'UTF-8') : mb_substr($str, $start, $length, 'UTF-8');
    }
    return $length === null ? substr($str, $start) : substr($str, $start, $length);
}

function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (!empty($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
        return true;
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strpos(strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']), 'https') === 0) {
        return true;
    }
    if (!empty($_SERVER['HTTP_CF_VISITOR']) && strpos((string) $_SERVER['HTTP_CF_VISITOR'], 'https') !== false) {
        return true;
    }
    return false;
}

function base_path(): string
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $dir = dirname($script);

    if (defined('IS_ADMIN_ENTRY') && IS_ADMIN_ENTRY) {
        $dir = dirname($dir);
    }

    $dir = str_replace('\\', '/', $dir);
    $dir = rtrim($dir, '/');
    if ($dir === '.' || $dir === '/') {
        $dir = '';
    }

    $cached = $dir;
    return $cached;
}

function rel_url(string $path = ''): string
{
    $base = base_path();
    $clean = ltrim($path, '/');
    if ($clean === '') {
        return $base === '' ? '/' : $base . '/';
    }
    return $base . '/' . $clean;
}

function site_url(string $path = ''): string
{
    $scheme = is_https() ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    // Host başlığından geçersiz karakterleri temizle
    $host = preg_replace('/[^a-zA-Z0-9\.\-:\[\]]/', '', $host);
    return $scheme . '://' . $host . rel_url($path);
}

function redirect_to(string $url, int $status = 302): void
{
    header('Location: ' . $url, true, $status);
    exit;
}

function slugify(string $text, string $fallback = 'yazi'): string
{
    $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $map = [
        'Ç' => 'c', 'ç' => 'c',
        'Ğ' => 'g', 'ğ' => 'g',
        'İ' => 'i', 'I' => 'i', 'ı' => 'i',
        'Ö' => 'o', 'ö' => 'o',
        'Ş' => 's', 'ş' => 's',
        'Ü' => 'u', 'ü' => 'u',
        'Â' => 'a', 'â' => 'a',
        'Î' => 'i', 'î' => 'i',
        'Û' => 'u', 'û' => 'u',
    ];
    $text = strtr($text, $map);
    $text = strtolower($text);
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    $text = trim((string) $text, '-');
    $text = preg_replace('/-+/', '-', $text);

    return $text !== '' ? substr($text, 0, 120) : $fallback;
}

function make_excerpt(string $html, int $limit = 165): string
{
    $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/\s+/u', ' ', trim($text));
    if (mb_strlen_safe($text) <= $limit) {
        return $text;
    }
    $cut = mb_substr_safe($text, 0, $limit);
    $lastSpace = strrpos($cut, ' ');
    if ($lastSpace !== false && $lastSpace > 40) {
        $cut = substr($cut, 0, $lastSpace);
    }
    return rtrim($cut, " \t\n\r\0\x0B.,;:-") . '…';
}

function reading_time(string $html): int
{
    $text = trim(strip_tags($html));
    if ($text === '') {
        return 1;
    }
    $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
    $count = is_array($words) ? count($words) : 0;
    return max(1, (int) ceil($count / 200));
}

function format_date_tr(string $datetime): string
{
    $ts = strtotime($datetime);
    if ($ts === false) {
        return $datetime;
    }
    $months = [
        1 => 'Ocak', 2 => 'Şubat', 3 => 'Mart', 4 => 'Nisan',
        5 => 'Mayıs', 6 => 'Haziran', 7 => 'Temmuz', 8 => 'Ağustos',
        9 => 'Eylül', 10 => 'Ekim', 11 => 'Kasım', 12 => 'Aralık',
    ];
    $m = (int) date('n', $ts);
    return date('j', $ts) . ' ' . ($months[$m] ?? '') . ' ' . date('Y', $ts);
}

function format_iso_date(string $datetime): string
{
    $ts = strtotime($datetime);
    return $ts !== false ? date('c', $ts) : date('c');
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['_csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(?string $token): bool
{
    if (!is_string($token) || $token === '' || empty($_SESSION['_csrf_token'])) {
        return false;
    }
    return hash_equals((string) $_SESSION['_csrf_token'], $token);
}

function flash_set(string $type, string $message): void
{
    $_SESSION['_flash'] = ['type' => $type, 'message' => $message];
}

function flash_get(): ?array
{
    if (empty($_SESSION['_flash']) || !is_array($_SESSION['_flash'])) {
        return null;
    }
    $flash = $_SESSION['_flash'];
    unset($_SESSION['_flash']);
    return $flash;
}

function sanitize_hex_color(string $color, string $default = '#1d4ed8'): string
{
    $color = trim($color);
    if (preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
        return strtolower($color);
    }
    return $default;
}

function sanitize_google_verification(string $input): string
{
    $input = trim($input);
    if ($input === '') {
        return '';
    }
    // Kullanıcı tam meta etiketi yapıştırdıysa content değerini çıkar
    if (preg_match('/content\s*=\s*["\']([a-zA-Z0-9_\-]{10,120})["\']/i', $input, $m)) {
        return $m[1];
    }
    // Sadece doğrulama kodunu yapıştırdıysa temizle
    if (preg_match('/^[a-zA-Z0-9_\-]{10,120}$/', $input)) {
        return $input;
    }
    return '';
}

function is_safe_url(string $url, bool $allowMailto = true): bool
{
    $url = trim($url);
    if ($url === '') {
        return false;
    }
    if ($url[0] === '/' || $url[0] === '#') {
        // Protokol-göreceli (//evil.com) engelle
        return strpos($url, '//') !== 0;
    }
    $lower = strtolower($url);
    if (strpos($lower, 'https://') === 0 || strpos($lower, 'http://') === 0) {
        return true;
    }
    if ($allowMailto && strpos($lower, 'mailto:') === 0) {
        return true;
    }
    return false;
}

/**
 * Yazı içeriğini güvenli HTML etiketleri ve nitelikleriyle temizler.
 * Script, iframe, inline event (onclick/onerror) ve tehlikeli protokolleri engeller.
 */
function sanitize_html(string $html): string
{
    $html = trim($html);
    if ($html === '') {
        return '';
    }

    if (!class_exists('DOMDocument')) {
        $allowed = '<p><br><h2><h3><h4><strong><b><em><i><u><s><ul><ol><li><blockquote><pre><code><a><img><figure><figcaption><hr><table><thead><tbody><tr><th><td><div><span>';
        return strip_tags($html, $allowed);
    }

    $allowedTags = [
        'p', 'br', 'h2', 'h3', 'h4',
        'strong', 'b', 'em', 'i', 'u', 's',
        'ul', 'ol', 'li', 'blockquote', 'pre', 'code',
        'a', 'img', 'figure', 'figcaption', 'hr',
        'table', 'thead', 'tbody', 'tr', 'th', 'td',
        'div', 'span',
    ];
    $dropCompletely = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'svg', 'math'];
    $allowedClasses = ['callout', 'callout-info', 'callout-tip', 'callout-warn', 'table-wrap', 'note-box'];
    $allowedRel = ['nofollow', 'sponsored', 'ugc', 'noopener', 'noreferrer'];

    $dom = new DOMDocument('1.0', 'UTF-8');
    $prevErrors = libxml_use_internal_errors(true);
    $wrapped = '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body><div id="__clean_root">' . $html . '</div></body></html>';
    $dom->loadHTML($wrapped);
    libxml_clear_errors();
    libxml_use_internal_errors($prevErrors);

    $root = $dom->getElementById('__clean_root');
    if (!$root) {
        return '';
    }

    $cleanNode = function (DOMNode $node) use (&$cleanNode, $allowedTags, $dropCompletely, $allowedClasses, $allowedRel) {
        $children = [];
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child->nodeType === XML_COMMENT_NODE) {
                $node->removeChild($child);
                continue;
            }
            if ($child->nodeType !== XML_ELEMENT_NODE) {
                continue;
            }

            /** @var DOMElement $child */
            $tag = strtolower($child->tagName);

            if (in_array($tag, $dropCompletely, true)) {
                $node->removeChild($child);
                continue;
            }

            // Önce alt elemanları temizle
            $cleanNode($child);

            if (!in_array($tag, $allowedTags, true)) {
                // Etiketi kaldır ama içindeki metni/elemanları koru
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }

            // Nitelikleri temizle
            $attrsToRemove = [];
            foreach ($child->attributes as $attr) {
                $attrsToRemove[] = $attr->name;
            }
            $kept = [];

            if ($tag === 'a') {
                $href = trim((string) $child->getAttribute('href'));
                if (is_safe_url($href, true)) {
                    $kept['href'] = $href;
                }
                $target = trim((string) $child->getAttribute('target'));
                $relTokens = [];
                $rawRel = preg_split('/\s+/', strtolower(trim((string) $child->getAttribute('rel'))), -1, PREG_SPLIT_NO_EMPTY);
                if (is_array($rawRel)) {
                    foreach ($rawRel as $tok) {
                        if (in_array($tok, $allowedRel, true)) {
                            $relTokens[$tok] = true;
                        }
                    }
                }
                if ($target === '_blank') {
                    $kept['target'] = '_blank';
                    $relTokens['noopener'] = true;
                }
                if (!empty($relTokens)) {
                    $kept['rel'] = implode(' ', array_keys($relTokens));
                }
                $title = trim((string) $child->getAttribute('title'));
                if ($title !== '') {
                    $kept['title'] = $title;
                }
            } elseif ($tag === 'img') {
                $src = trim((string) $child->getAttribute('src'));
                if (!is_safe_url($src, false)) {
                    $node->removeChild($child);
                    continue;
                }
                $kept['src'] = $src;
                $kept['alt'] = trim((string) $child->getAttribute('alt'));
                $kept['loading'] = 'lazy';
                $kept['decoding'] = 'async';
                $title = trim((string) $child->getAttribute('title'));
                if ($title !== '') {
                    $kept['title'] = $title;
                }
            } elseif (in_array($tag, ['h2', 'h3', 'h4'], true)) {
                $id = trim((string) $child->getAttribute('id'));
                if ($id !== '' && preg_match('/^[a-z0-9\-]+$/', $id)) {
                    $kept['id'] = $id;
                }
            } elseif (in_array($tag, ['div', 'figure', 'table'], true)) {
                $rawClass = preg_split('/\s+/', trim((string) $child->getAttribute('class')), -1, PREG_SPLIT_NO_EMPTY);
                $safeClasses = [];
                if (is_array($rawClass)) {
                    foreach ($rawClass as $cls) {
                        if (in_array($cls, $allowedClasses, true)) {
                            $safeClasses[] = $cls;
                        }
                    }
                }
                if (!empty($safeClasses)) {
                    $kept['class'] = implode(' ', array_unique($safeClasses));
                }
            } elseif (in_array($tag, ['th', 'td'], true)) {
                $cs = (int) $child->getAttribute('colspan');
                $rs = (int) $child->getAttribute('rowspan');
                if ($cs > 1 && $cs <= 12) {
                    $kept['colspan'] = (string) $cs;
                }
                if ($rs > 1 && $rs <= 20) {
                    $kept['rowspan'] = (string) $rs;
                }
            }

            foreach ($attrsToRemove as $attrName) {
                $child->removeAttribute($attrName);
            }
            foreach ($kept as $k => $v) {
                $child->setAttribute($k, $v);
            }
        }
    };

    $cleanNode($root);

    $out = '';
    foreach ($root->childNodes as $child) {
        $out .= $dom->saveHTML($child);
    }
    return trim($out);
}

/**
 * H2 ve H3 başlıklarına otomatik Türkçe slug ID ekler ve İçindekiler (TOC) listesi üretir.
 */
function build_toc_and_html(string $html): array
{
    $toc = [];
    $usedIds = [];

    $processed = preg_replace_callback(
        '/<(h[23])([^>]*)>(.*?)<\/\1>/is',
        function ($m) use (&$toc, &$usedIds) {
            $tag = strtolower($m[1]);
            $attrs = $m[2];
            $inner = $m[3];
            $text = trim(html_entity_decode(strip_tags($inner), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            if ($text === '') {
                return $m[0];
            }

            $id = '';
            if (preg_match('/\bid\s*=\s*["\']([a-z0-9\-]+)["\']/i', $attrs, $idMatch)) {
                $id = strtolower($idMatch[1]);
            }
            if ($id === '') {
                $id = slugify($text, 'bolum');
            }
            $baseId = $id;
            $n = 2;
            while (isset($usedIds[$id])) {
                $id = $baseId . '-' . $n;
                $n++;
            }
            $usedIds[$id] = true;

            $toc[] = [
                'level' => ($tag === 'h2') ? 2 : 3,
                'id' => $id,
                'text' => $text,
            ];

            $cleanAttrs = preg_replace('/\s*\bid\s*=\s*["\'][^"\']*["\']/i', '', $attrs);
            return '<' . $tag . $cleanAttrs . ' id="' . e($id) . '">' . $inner . '</' . $tag . '>';
        },
        $html
    );

    return [
        'html' => is_string($processed) ? $processed : $html,
        'toc' => $toc,
    ];
}

/**
 * Güvenli görsel yükleme: MIME kontrolü, boyut sınırı, GD varsa yeniden işleme ve WebP dönüşümü.
 */
function handle_image_upload(array $file, array $config): array
{
    if (!isset($file['error']) || is_array($file['error'])) {
        return ['ok' => false, 'error' => 'Geçersiz dosya yükleme isteği.'];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors = [
            UPLOAD_ERR_INI_SIZE => 'Dosya sunucu yükleme limitini aşıyor.',
            UPLOAD_ERR_FORM_SIZE => 'Dosya izin verilen boyutu aşıyor.',
            UPLOAD_ERR_PARTIAL => 'Dosya kısmen yüklendi, tekrar deneyin.',
            UPLOAD_ERR_NO_FILE => 'Lütfen bir görsel seçin.',
        ];
        return ['ok' => false, 'error' => $errors[$file['error']] ?? 'Dosya yüklenemedi.'];
    }

    $maxBytes = (int) ($config['max_upload_bytes'] ?? (5 * 1024 * 1024));
    if (($file['size'] ?? 0) <= 0 || $file['size'] > $maxBytes) {
        return ['ok' => false, 'error' => 'Görsel boyutu en fazla ' . round($maxBytes / 1048576, 1) . ' MB olabilir.'];
    }

    $tmp = (string) $file['tmp_name'];
    if (!is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'Yüklenen dosya doğrulanamadı.'];
    }

    $info = @getimagesize($tmp);
    if ($info === false || empty($info['mime'])) {
        return ['ok' => false, 'error' => 'Yalnızca geçerli JPG, PNG veya WebP görselleri yüklenebilir.'];
    }

    $mime = $info['mime'];
    if (function_exists('finfo_open')) {
        $fi = @finfo_open(FILEINFO_MIME_TYPE);
        if ($fi) {
            $detected = @finfo_file($fi, $tmp);
            @finfo_close($fi);
            if (is_string($detected) && $detected !== '') {
                $mime = $detected;
            }
        }
    }

    $allowedMimes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($allowedMimes[$mime])) {
        return ['ok' => false, 'error' => 'Desteklenmeyen format. Sadece JPG, PNG veya WebP yükleyin.'];
    }

    $uploadsRoot = rtrim((string) $config['uploads_dir'], '/\\');
    $subDir = date('Y') . '/' . date('m');
    $targetDir = $uploadsRoot . '/' . $subDir;

    if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true)) {
        return ['ok' => false, 'error' => 'uploads klasörü oluşturulamadı. Klasör yazma izinlerini (755) kontrol edin.'];
    }

    $origBase = pathinfo((string) ($file['name'] ?? 'gorsel'), PATHINFO_FILENAME);
    $safeName = slugify($origBase, 'gorsel');
    $safeName = substr($safeName, 0, 50) . '-' . bin2hex(random_bytes(4));

    $maxWidth = (int) ($config['max_image_width'] ?? 1400);
    $srcW = (int) $info[0];
    $srcH = (int) $info[1];

    // GD kuruluysa görseli yeniden oluştur (EXIF temizler, boyut küçültür, mümkünse WebP yapar)
    $gdOk = extension_loaded('gd');
    if ($gdOk) {
        $srcImg = null;
        if ($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg')) {
            $srcImg = @imagecreatefromjpeg($tmp);
        } elseif ($mime === 'image/png' && function_exists('imagecreatefrompng')) {
            $srcImg = @imagecreatefrompng($tmp);
        } elseif ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
            $srcImg = @imagecreatefromwebp($tmp);
        }

        if ($srcImg) {
            $dstW = $srcW;
            $dstH = $srcH;
            if ($srcW > $maxWidth && $srcW > 0) {
                $dstW = $maxWidth;
                $dstH = max(1, (int) round($srcH * ($maxWidth / $srcW)));
            }

            $dstImg = imagecreatetruecolor($dstW, $dstH);
            if ($mime === 'image/png' || $mime === 'image/webp') {
                imagealphablending($dstImg, false);
                imagesavealpha($dstImg, true);
                $transparent = imagecolorallocatealpha($dstImg, 0, 0, 0, 127);
                imagefilledrectangle($dstImg, 0, 0, $dstW, $dstH, $transparent);
            }
            imagecopyresampled($dstImg, $srcImg, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);
            imagedestroy($srcImg);

            $saved = false;
            $finalExt = $allowedMimes[$mime];

            if (function_exists('imagewebp')) {
                $finalExt = 'webp';
                $destPath = $targetDir . '/' . $safeName . '.' . $finalExt;
                $saved = @imagewebp($dstImg, $destPath, 84);
            }
            if (!$saved) {
                $finalExt = $allowedMimes[$mime];
                $destPath = $targetDir . '/' . $safeName . '.' . $finalExt;
                if ($mime === 'image/png') {
                    $saved = @imagepng($dstImg, $destPath, 7);
                } else {
                    $finalExt = 'jpg';
                    $destPath = $targetDir . '/' . $safeName . '.jpg';
                    $saved = @imagejpeg($dstImg, $destPath, 85);
                }
            }
            imagedestroy($dstImg);

            if ($saved) {
                return [
                    'ok' => true,
                    'path' => 'uploads/' . $subDir . '/' . $safeName . '.' . $finalExt,
                ];
            }
        }
    }

    // GD yoksa veya işleme başarısızsa doğrulanmış dosyayı güvenle taşı
    $ext = $allowedMimes[$mime];
    $destPath = $targetDir . '/' . $safeName . '.' . $ext;
    if (!@move_uploaded_file($tmp, $destPath)) {
        return ['ok' => false, 'error' => 'Görsel kaydedilemedi. uploads klasörü izinlerini kontrol edin.'];
    }

    return [
        'ok' => true,
        'path' => 'uploads/' . $subDir . '/' . $safeName . '.' . $ext,
    ];
}
