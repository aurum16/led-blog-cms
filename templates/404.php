<?php
if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit;
}
?>

<section class="empty-state not-found">
    <p class="nf-code">404</p>
    <h1>Aradığınız Sayfa Bulunamadı</h1>
    <p>İçerik taşınmış, silinmiş veya adres hatalı yazılmış olabilir.</p>
    <a href="<?= e(rel_url('')) ?>" class="btn-outline">&larr; Ana Sayfaya Dön</a>
</section>
