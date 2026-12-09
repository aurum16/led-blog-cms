<?php
if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit;
}
?>

<article class="static-page">
    <header class="archive-header">
        <h1><?= e($pageHeading) ?></h1>
    </header>
    <div class="prose">
        <?= $pageBodyHtml ?>
    </div>
</article>
