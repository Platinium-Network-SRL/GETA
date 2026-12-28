<?php
$q = array_filter(array_intersect_key($_GET, array_flip(['q', 'stare', 'responsabil', 'departament', 'tip', 'sort'])), fn($v) => is_string($v) && $v !== '');
$states = ['' => 'Active (inclusiv expirate)', 'active' => 'În vigoare', 'curand' => 'Expiră curând', 'expirate' => 'Expirate', 'inchise' => 'Încetate sau reziliate', 'toate' => 'Toate'];
?>
<header class="page-h"><div><h1>Contracte</h1><p><?= nr($total, 'contract', 'contracte') ?></p></div>
<div class="actions"><?php if ($total && (Auth::can('report.export') || Contracts::canManage())): ?><a class="btn" href="<?= url('/contracte/export', $q) ?>"><?= icon('down') ?>Excel</a><?php endif ?>
<?php if (Auth::can('settings.manage')): ?><a class="btn" href="<?= url('/contracte/campuri') ?>"><?= icon('set') ?>Câmpuri</a><?php endif ?>
<?php if (Contracts::canManage()): ?><a class="btn primary" href="<?= url('/contracte/nou') ?>"><?= icon('plus') ?>Adaugă contract</a><?php endif ?></div></header>
<form class="filters" action="<?= url('/contracte') ?>">
  <div class="f-main"><label class="grow">Caută<input type="search" name="q" value="<?= e($q['q'] ?? '') ?>" placeholder="partener, CUI, număr, obiect, text din fișiere"></label>
  <label>Situație<select name="stare"><?= options($states, $q['stare'] ?? '') ?></select></label>
  <button class="btn primary">Caută</button></div>
  <details class="f-more"<?= array_diff_key($q, ['q' => 1, 'stare' => 1]) ? ' open' : '' ?>><summary><?= icon('filter') ?>Mai multe filtre</summary><div class="grid4">
  <label>Partenerul este<select name="tip"><?= options(Contracts::SIDES, $q['tip'] ?? '', 'Oricare') ?></select></label>
  <label>Responsabil<select name="responsabil"><?= options($users, $q['responsabil'] ?? '', 'Oricare') ?></select></label>
  <label>Departament<select name="departament"><?= options($deps, $q['departament'] ?? '', 'Oricare') ?></select></label>
  <label>Ordine<select name="sort"><?= options(['expira' => 'După data expirării', 'partener' => 'După partener', 'recent' => 'Adăugate recent'], $q['sort'] ?? 'expira') ?></select></label></div></details>
</form>
<?php if (!$rows): ?><div class="empty"><h2>Niciun contract găsit</h2><p><?= $q ? 'Încearcă alte cuvinte sau altă situație.' : (Contracts::canManage() ? 'Adaugă primul contract cu butonul „Adaugă contract”.' : 'Nu ai încă niciun contract în grijă.') ?></p></div>
<?php else: ?><div class="table-wrap"><table class="docs"><thead><tr><th>Partener și obiect</th><th>Număr</th><th>Expiră</th><th>Valoare</th><th>Responsabil</th></tr></thead><tbody>
<?php foreach ($rows as $c): [$st, $stText] = Contracts::state($c); ?><tr>
<td><a href="<?= url("/contracte/{$c['id']}") ?>"><b><?= e($c['partner_name']) ?></b></a><small><?= e(mb_strimwidth($c['subject'], 0, 140, '…')) ?></small></td>
<td><?= e($c['number'] ?: '—') ?><?php if ($c['partner_number'] !== ''): ?><small>la partener: <?= e($c['partner_number']) ?></small><?php endif ?></td>
<td><span class="ct ct-<?= $st ?>"><?= e($stText) ?></span><?php if ($c['auto_renew']): ?><small>prelungire automată</small><?php endif ?></td>
<td class="num"><?= e(Contracts::money($c['value'], $c['currency'])) ?><?php if ($c['billing'] !== ''): ?><small><?= e(mb_strtolower(Contracts::BILLING[$c['billing']] ?? '')) ?></small><?php endif ?></td>
<td><?= e($c['responsible_name'] ?? '—') ?><?php if ($c['department_name']): ?><small><?= e($c['department_name']) ?></small><?php endif ?></td></tr>
<?php endforeach ?></tbody></table></div><?= partial('_pager', compact('page', 'pages')) ?><?php endif ?>
