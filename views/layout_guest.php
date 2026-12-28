<!DOCTYPE html>
<html lang="ro"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= e($title) ?> · <?= APP_NAME ?></title>
<link rel="stylesheet" href="<?= asset('app.css') ?>"><?= favicon_tags() ?></head>
<body class="guest"><main>
<?php if ($logo = logo_url()): ?><img class="guest-logo" src="<?= e($logo) ?>" alt="<?= e(setting('company_name')) ?>"><?php endif ?><div class="stamp"><span><?= e(setting('company_name')) ?></span><b><?= APP_NAME ?></b><span><?= e(APP_TAGLINE) ?></span><span>Data <?= date('d.m.Y') ?></span></div>
<?php foreach ($_SESSION['flash'] ?? [] as [$t, $m]): ?><div class="flash <?= e($t) ?>" role="status"><?= icon('warn') ?><span><?= e($m) ?></span></div><?php endforeach; unset($_SESSION['flash']); ?>
<?= $content ?></main></body></html>
