<!DOCTYPE html>
<html lang="ro"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= e($title) ?></title>
<link rel="stylesheet" href="<?= asset('app.css') ?>"><script src="<?= asset('qrcode.js') ?>" defer></script><script src="<?= asset('app.js') ?>" defer></script></head>
<body class="print"><div class="print-bar"><button class="btn primary" type="button" data-print><?= icon('print') ?>Tipărește</button><button class="btn" type="button" data-back>Înapoi</button></div><?= $content ?></body></html>
