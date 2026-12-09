<?php
/**
 * Siteye özel temel teknik ayarlar.
 * Çoğu site ayarı (başlık, tema, renk, hakkımızda vb.) ilk kurulumda
 * veya admin panelindeki Ayarlar bölümünden veritabanına kaydedilir.
 */

return [
    // Admin klasörünün adı (güvenlik ve farklılık için klasörü yeniden adlandırıp burayı güncelleyebilirsiniz)
    'admin_path' => 'admin',

    // Saat dilimi
    'timezone' => 'Europe/Istanbul',

    // SQLite veritabanı dosyası (storage klasörü .htaccess ile web erişimine kapalıdır)
    'db_path' => __DIR__ . '/storage/blog.sqlite',

    // Yüklenen görsellerin klasörü
    'uploads_dir' => __DIR__ . '/uploads',

    // Görsel yükleme sınırları
    'max_upload_bytes' => 5 * 1024 * 1024, // 5 MB
    'max_image_width' => 1400,             // Daha geniş görseller otomatik küçültülür (GD varsa)

    // Hata ayıklama (canlı hostingde mutlaka false bırakın)
    'debug' => false,
];
