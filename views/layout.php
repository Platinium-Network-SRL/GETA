<?php
$u = Auth::user(); $path = '/' . ltrim(substr((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), strlen(base_path())), '/');
$unread = (int) Db::val('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL', [$u['id']]);
$create = array_filter(['IN' => Auth::can('doc.create_in'), 'OUT' => Auth::can('doc.create_out'), 'INT' => Auth::can('doc.create_int')]);
$nav = [['/', 'home', 'Astăzi', true], ['/documente', 'docs', 'Documente', true], ['/contracte', 'contract', 'Contracte', Contracts::anyAccess()], ['/corespondenti', 'corr', 'Corespondenți', Auth::can('nomen.manage')], ['/rapoarte', 'report', 'Rapoarte', Auth::can('report.view')], ['/ajutor', 'help', 'Ajutor', true]];
$adm = [['/admin/utilizatori', 'users', 'Utilizatori', Auth::can('user.manage')], ['/admin/roluri', 'role', 'Roluri și drepturi', Auth::can('user.manage')], ['/admin/departamente', 'dep', 'Departamente', Auth::can('user.manage')],
    ['/admin/registre', 'reg', 'Registre', Auth::can('settings.manage')], ['/admin/tipuri', 'type', 'Tipuri de documente', Auth::can('settings.manage')], ['/admin/setari', 'set', 'Setări', Auth::can('settings.manage')], ['/admin/audit', 'audit', 'Jurnal de audit', Auth::can('audit.view')]];
$item = function (array $n) use ($path) {
    if (!$n[3]) return;
    $on = $n[0] === '/' ? $path === '/' : str_starts_with($path, $n[0]);
    echo '<a href="' . url($n[0]) . '"' . ($on ? ' aria-current="page"' : '') . '>' . icon($n[1]) . '<span>' . e($n[2]) . '</span></a>';
};
?><!DOCTYPE html>
<html lang="ro">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?> · <?= APP_NAME ?></title>
<link rel="stylesheet" href="<?= asset('app.css') ?>"><?= favicon_tags() ?>
<?php if (!empty($setup)): ?><script src="<?= asset('qrcode.js') ?>" defer></script><?php endif ?>
<script src="<?= asset('app.js') ?>" defer></script>
</head>
<body>
<a class="skip" href="#continut">Sari la conținut</a>
<aside class="side" id="meniu">
  <a class="brand" href="<?= url('/') ?>" title="<?= e(APP_NAME . ' – ' . APP_TAGLINE) ?>"><?php if ($logo = logo_url()): ?><img class="brand-logo" src="<?= e($logo) ?>" alt=""><?php else: ?><img class="brand-mark" src="<?= asset('favicon.svg') ?>" alt=""><?php endif ?><span class="brand-name"><b><?= APP_NAME ?></b><small><?= e(setting('company_name')) ?></small></span></a>
  <nav aria-label="Meniu principal"><?php array_map($item, $nav); ?>
  <?php if (array_filter(array_column($adm, 3))): ?><p class="nav-h">Administrare</p><?php array_map($item, $adm); endif ?></nav>
  <?php $b = app_build(); ?><p class="side-ver"><?php if (Auth::can('settings.manage')): ?><a href="<?= url('/admin/setari') ?>#despre" title="Despre aplicație"><?= e(version_label()) ?></a><?php else: ?><span title="<?= $b ? e("build {$b['commit']} din " . d($b['date'])) : '' ?>"><?= e(version_label()) ?></span><?php endif ?> · <a href="<?= e(source_url()) ?>" target="_blank" rel="noopener">Cod sursă</a><?php if (setting('privacy_text') !== ''): ?> · <a href="<?= url('/confidentialitate') ?>">Confidențialitate</a><?php endif ?></p>
</aside>
<header class="top">
  <button class="btn icon-only menu-btn" type="button" data-toggle="meniu" aria-expanded="false" aria-label="Meniu"><?= icon('menu') ?></button>
  <form class="gsearch" action="<?= url('/documente') ?>" role="search"><?= icon('search') ?><input type="search" name="q" id="gq" value="<?= $path === '/documente' ? e(in('q')) : '' ?>" placeholder="<?= e(geta('Caută număr, obiect, firmă, text din fișiere', 'Ce căutăm, dragă?')) ?>" aria-label="Caută în documente"><kbd>/</kbd></form>
  <?php if ($create): ?><details class="menu"><summary class="btn primary"><?= icon('plus') ?><span>Înregistrează</span></summary><div class="menu-list">
    <?php foreach ($create as $k => $_): ?><a href="<?= url('/documente/nou', ['dir' => $k]) ?>"><span class="dir dir-<?= $k ?>"><?= icon(strtolower($k)) ?></span><?= ['IN' => 'Intrare', 'OUT' => 'Ieșire', 'INT' => 'Document intern'][$k] ?></a><?php endforeach ?>
  </div></details><?php endif ?>
  <?php $help = function_exists('help_for') ? help_for($path) : null; ?><details class="menu help-menu"><summary class="btn icon-only" aria-label="Ajutor pentru această pagină" title="Ajutor"><?= icon('help') ?></summary><div class="menu-list help-pop">
    <?php if ($help): ?><h2><?= e($help['title']) ?></h2><div class="help"><?= md_html($help['md'], false, 1) ?></div><a class="btn" href="<?= url('/ajutor') ?>#<?= $help['slug'] ?>">Deschide în manual</a>
    <?php else: ?><p>Manualul explică pe scurt fiecare parte a aplicației.</p><a class="btn" href="<?= url('/ajutor') ?>">Deschide manualul</a><?php endif ?>
  </div></details>
  <a class="btn icon-only bell" href="<?= url('/notificari') ?>" aria-label="Notificări<?= $unread ? ", $unread necitite" : '' ?>"><?= icon('bell') ?><?php if ($unread): ?><b><?= $unread > 99 ? '99+' : $unread ?></b><?php endif ?></a>
  <details class="menu"><summary class="btn icon-only" aria-label="Contul meu"><?= icon('user') ?></summary><div class="menu-list">
    <p><b><?= e($u['full_name']) ?></b><small><?= e($u['role_name']) ?><?= $u['department_name'] ? ' · ' . e($u['department_name']) : '' ?></small></p>
    <a href="<?= url('/profil') ?>"><?= icon('set') ?>Profil și securitate</a>
    <a href="<?= url('/ajutor') ?>"><?= icon('help') ?>Ajutor</a>
    <form method="post" action="<?= url('/logout') ?>"><?= csrf_field() ?><button><?= icon('logout') ?>Ieși din cont</button></form>
  </div></details>
</header>
<main id="continut">
<?php foreach ($_SESSION['flash'] ?? [] as [$t, $m]): ?><div class="flash <?= e($t) ?>" role="<?= $t === 'err' ? 'alert' : 'status' ?>"><?= icon($t === 'ok' ? 'check' : 'warn') ?><span><?= e($m) ?></span></div><?php endforeach; unset($_SESSION['flash']); ?>
<?= $content ?>
</main>
</body></html>
