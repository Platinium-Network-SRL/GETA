<?php
$names = ['dir' => DIRECTIONS, 'register' => $registers, 'year' => $years, 'type' => $types, 'status' => ['deschise' => 'Nefinalizate'] + STATUSES, 'dep' => $deps, 'user' => $users, 'channel' => CHANNELS, 'conf' => CONFIDENTIALITY, 'files' => ['1' => 'Cu fișiere', '0' => 'Fără fișiere'], 'due' => ['depasit' => 'Termen depășit', '7zile' => 'Termen în 7 zile']];
$labels = ['dir' => 'Direcție', 'register' => 'Registru', 'year' => 'An', 'type' => 'Tip', 'status' => 'Stare', 'dep' => 'Departament', 'user' => 'Responsabil', 'channel' => 'Canal', 'conf' => 'Confidențialitate', 'files' => 'Fișiere', 'due' => 'Termen', 'from' => 'De la', 'to' => 'Până la', 'corr' => 'Corespondent'];
$sorts = ['nou' => 'Cele mai noi', 'vechi' => 'Cele mai vechi', 'termen' => 'După termen', 'corespondent' => 'După corespondent'];
$chips = array_diff_key($filters, ['q' => 1, 'sort' => 1]);
?>
<header class="page-h"><div><h1><?= isset($filters['q']) ? 'Rezultate pentru „' . e($filters['q']) . '”' : 'Documente' ?></h1><p><?= nr($total, 'document', 'documente') ?></p></div>
<div class="actions"><?php if (Auth::can('report.export') && $total): ?><a class="btn" href="<?= url('/documente/export', $filters) ?>"><?= icon('down') ?>Excel</a><?php endif ?></div></header>
<form class="filters" action="<?= url('/documente') ?>">
  <div class="f-main"><label class="grow">Cuvinte cheie<input type="search" name="q" value="<?= e($filters['q'] ?? '') ?>" placeholder='ex. contract mentenanță, "act adițional", -storno'></label>
  <label>Direcție<select name="dir"><?= options(DIRECTIONS, $filters['dir'] ?? '', 'Toate') ?></select></label>
  <label>Stare<select name="status"><?= options($names['status'], $filters['status'] ?? '', 'Toate') ?></select></label>
  <label>De la<input type="date" name="from" value="<?= e($filters['from'] ?? '') ?>"></label><label>Până la<input type="date" name="to" value="<?= e($filters['to'] ?? '') ?>"></label>
  <button class="btn primary">Caută</button></div>
  <details class="f-more"<?= array_diff_key($chips, ['dir' => 1, 'status' => 1, 'from' => 1, 'to' => 1]) ? ' open' : '' ?>><summary><?= icon('filter') ?>Mai multe filtre</summary><div class="grid4">
  <?php foreach (['register', 'year', 'type', 'dep', 'user', 'channel', 'due', 'files', 'conf'] as $k): if ($k === 'register' && count($registers) < 2) continue; ?><label><?= $labels[$k] ?><select name="<?= $k ?>"><?= options($k === 'channel' ? array_filter(CHANNELS, fn($x) => $x !== '', ARRAY_FILTER_USE_KEY) : $names[$k], $filters[$k] ?? '', 'Oricare') ?></select></label><?php endforeach ?>
  <label>Ordine<select name="sort"><?= options($sorts, $filters['sort'] ?? 'nou') ?></select></label></div></details>
  <?php if (isset($filters['corr'])): ?><input type="hidden" name="corr" value="<?= e($filters['corr']) ?>"><?php endif ?>
</form>
<?php if ($saved || $filters): ?><div class="chips">
<?php foreach ($chips as $k => $v): $val = $k === 'corr' ? $corrName : (in_array($k, ['from', 'to'], true) ? d($v) : ($names[$k][$v] ?? $v)); ?><a class="chip" href="<?= url('/documente', array_diff_key($filters, [$k => 1])) ?>" aria-label="Elimină filtrul <?= e($labels[$k]) ?>"><?= e($labels[$k]) ?>: <b><?= e($val) ?></b><?= icon('x') ?></a><?php endforeach ?>
<?php if ($filters): ?><details class="menu"><summary class="chip"><?= icon('save') ?>Salvează căutarea</summary><form method="post" class="menu-list pad" action="<?= url('/cautari') ?>"><?= csrf_field() ?><input type="hidden" name="query" value="<?= e(http_build_query($filters)) ?>"><label>Nume<input name="name" required maxlength="80"></label><button class="btn primary">Salvează</button></form></details><?php endif ?>
<?php foreach ($saved as $s): ?><span class="chip saved"><a href="<?= url('/documente') . '?' . e($s['query']) ?>"><?= icon('save') ?><?= e($s['name']) ?></a><form method="post" action="<?= url("/cautari/{$s['id']}/sterge") ?>"><?= csrf_field() ?><button aria-label="Șterge căutarea <?= e($s['name']) ?>"><?= icon('x') ?></button></form></span><?php endforeach ?>
</div><?php endif ?>
<?php if ($error): ?><p class="flash err" role="alert"><?= icon('warn') ?><span><?= e($error) ?></span></p>
<?php elseif (!$rows): ?><div class="empty"><h2><?= e(geta('Niciun document găsit', 'N-am găsit așa ceva.')) ?></h2><p><?= e(geta('Încearcă mai puține cuvinte sau renunță la câteva filtre. Vezi doar documentele la care ai acces.', 'Sigur e înregistrat? Încearcă mai puține cuvinte sau renunță la câteva filtre. Vezi doar documentele la care ai acces.')) ?></p></div>
<?php else: echo partial('_docs_table', compact('rows', 'terms')), partial('_pager', compact('page', 'pages')); endif ?>
