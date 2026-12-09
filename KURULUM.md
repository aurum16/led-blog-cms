# Minimal PHP Blog Sistemi — Kurulum ve Kullanım Rehberi

WordPress veya ağır CMS'ler olmadan, klasik bir PHP hostingde (**cPanel / Plesk / DirectAdmin / LiteSpeed / Apache**) saniyeler içinde çalışan, MySQL kurulumu gerektirmeyen (**SQLite** tabanlı), SEO uyumlu minimal blog altyapısıdır.

---

## Gereksinimler

* **PHP 7.4 veya 8.x** (8.1 / 8.2 / 8.3 önerilir)
* **PDO SQLite (`pdo_sqlite`)** eklentisi *(klasik PHP hostinglerin neredeyse tamamında varsayılan olarak açıktır)*
* **Apache `mod_rewrite`** *(temiz URL'ler için; LiteSpeed ve cPanel hostinglerde standarttır)*
* **GD eklentisi** *(opsiyonel — açıksa yüklediğiniz görselleri otomatik küçültür ve WebP formatına çevirir)*

---

## 2 Dakikada Hosting Kurulumu

1. Bu klasördeki tüm dosya ve alt klasörleri (`.htaccess` dahil!) hostinginizin ana dizinine (`public_html/` veya `httpdocs/`) yükleyin.
   > **Not:** cPanel Dosya Yöneticisi'nde `.htaccess` dosyasını görebilmek için sağ üstteki *Ayarlar* menüsünden **"Gizli Dosyaları Göster (dotfiles)"** seçeneğini işaretleyin.
2. `storage/` ve `uploads/` klasörlerinin yazma izninin **`755`** olduğundan emin olun.
3. Tarayıcıdan **`https://siteniz.com/admin/`** adresine gidin.
4. Açılan tek seferlik **İlk Kurulum** ekranında:
   * Site adını ve kısa sloganı yazın,
   * Görünüm temasını seçin (**Dergi**, **Teknik Rehber** veya **Minimal**),
   * Yönetici kullanıcı adı ve güçlü bir şifre belirleyin.
5. Kurulum tamamlandığında doğrudan **Blog Yazıları** ekranına yönlendirilirsiniz.

---

## Birden Fazla Doğal Blog Sitesi Açarken Öneriler

Aynı altyapıyı birden fazla domainde kullanırken sitelerin birbirinin kopyası gibi görünmemesi için:

1. **Farklı Tema & Vurgu Rengi Seçin:**
   * 1. sitede **Dergi** (sıcak tonlar), 2. sitede **Teknik Rehber** (mavi/gri + yan menü), 3. sitede **Minimal** (tek sütun + zümrüt/kömür) kullanın.
2. **Admin Yolunu Özelleştirin (Güvenlik + Farklılık):**
   * `admin` klasörünün adını örneğin `yonetim-48` veya `panel-ekran` yapın.
   * `config.php` dosyasındaki `'admin_path' => 'admin'` satırını yeni klasör adıyla güncelleyin (`robots.txt` yeni yolu otomatik olarak arama motorlarına kapatır).
3. **Kurumsal Sayfaları Benzersiz Yazın:**
   * Admin panelindeki **Site Ayarları** bölümünden her site için özgün bir *Hakkımızda*, *İletişim e-postası*, *Yazar adı* ve *Alt Bilgi* metni girin.
4. **Doğal Linkleme:**
   * Editördeki **Link Ekle** butonunda `rel="nofollow"` ve `rel="sponsored"` seçenekleri hazırdır. Ana sitenize yönlendirme yaparken her yazıda değil, gerçekten okuyucuya parça/ürün ihtiyacı doğan bölümlerde doğal metinlerle bağlantı verin.

---

## Kurulum Sonrası SEO Kontrolleri

* **HTTPS Zorunlu Yönlendirme:** SSL sertifikanız (Let's Encrypt / AutoSSL) aktif olduktan sonra ana `.htaccess` dosyasındaki `# RewriteCond %{HTTPS} !=on` ile başlayan 3 satırın başındaki `#` işaretlerini kaldırın.
* **Google Search Console:**
  1. Search Console'dan alacağınız HTML doğrulama kodunu **Admin > Site Ayarları > Google Search Console Doğrulama Kodu** alanına yapıştırın.
  2. Doğrulama sonrası **Site Haritaları** bölümüne `sitemap.xml` yazıp gönderin.
* **Hazır Teknik SEO Uç Noktaları:**
  * `https://siteniz.com/sitemap.xml` (yazı ekledikçe otomatik güncellenir)
  * `https://siteniz.com/robots.txt`
  * `https://siteniz.com/rss.xml`

---

## Out Plane (Docker / PaaS) Kurulumu

Projenin kök dizininde **Out Plane** uyumlu `Dockerfile` hazırdır (`php:8.3-apache`, `gd` + WebP, `pdo_sqlite`, dinamik `$PORT` ve kalıcı disk desteği).

1. Out Plane panelinde **New Application / Deploy from GitHub** ile `led-blog-cms` deponuzu seçin.
2. **Build Method:** `Dockerfile` (otomatik algılanır), **Port:** `8080` (Public HTTP).
3. **Çok Önemli — Kalıcı Disk (Persistent Volume) Ekleyin:**
   * Uygulama ayarlarından **Persistent Volume** ekleyin ve bağlama yolunu (Mount Path) **`/data`** yapın.
   * Instance sayısını **`1`** olarak bırakın (SQLite tek disk üzerinde çalışır).
   * Sistem `/data` klasörünü otomatik algılar; veritabanını (`/data/storage/blog.sqlite`) ve yüklenen görselleri (`/data/uploads`) kalıcı diske bağlar. Böylece yeniden deploy ettiğinizde yazılarınız ve resimleriniz **silinmez**.
4. Deploy tamamlandıktan sonra domaininizi bağlayın (HTTPS otomatik açılır) ve `https://siteniz.com/admin/` üzerinden ilk kurulumu yapın.

---

## Yedekleme

Sistemin tüm verisi yalnızca iki yerdedir:
* `storage/blog.sqlite` (tüm yazılar, ayarlar ve yönetici hesabı)
* `uploads/` (yüklediğiniz görseller)

Düzenli aralıklarla yalnızca bu iki alanı bilgisayarınıza indirerek tam yedek alabilirsiniz.
