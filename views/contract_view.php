<?php
$id = (int) $c['id']; $manage = Contracts::canManage(); [$st, $stText] = Contracts::state($c);
$live = array_values(array_filter($files, fn($f) => !$f['deleted_at']));
$kind = fn(array $f) => ['application/pdf' => 'pdf', 'image/png' => 'img', 'image/jpeg' => 'img'][$f['mime']] ?? 'data';
$custom = json_decode($c['custom'] ?: '[]', true) ?: [];
$notice = Contracts::noticeDate($c);
$row = function (string $l, ?string $v) { if ($v !== null && $v !== '') echo '<div><dt>' . e($l) . '</dt><dd>' . nl2br(e($v)) . '</dd></div>'; };
$acts = ['contract.adaugat' => 'a adăugat contractul', 'contract.modificat' => 'a modificat', 'contract.incetat' => 'a marcat contractul ca încetat', 'contract.reziliat' => 'a marcat contractul ca reziliat',
    'contract.activ' => 'a reactivat contractul', 'contract.prelungit' => 'prelungire', 'contract.fisiere_adaugate' => 'a adăugat fișiere', 'contract.document_adaugat' => 'a adăugat în dosar documentul',
    'contract.document_scos' => 'a scos din dosar documentul', 'fisier.sters' => 'a scos fișierul', 'fisier.sters_definitiv' => 'a șters definitiv un fișier', 'contract.fisiere_eliminate' => 'a eliminat fișierele la expirarea termenului de păstrare', 'fisier.deschis' => 'a deschis fișierul', 'fisier.descarcat' => 'a descărcat fișierul'];
?>
<header class="doc-h"><div class="doc-t"><h1><?= e($c['partner_name']) ?></h1><p class="lead"><?= e($c['subject']) ?></p>
<p><span class="ct ct-<?= $st ?>"><?= e($stText) ?></span><?php if ($c['number'] !== ''): ?><span>Nr. <?= e($c['number']) ?></span><?php endif ?><?php if ($c['partner_number'] !== ''): ?><span>la partener nr. <?= e($c['partner_number']) ?></span><?php endif ?><span><?= e(Contracts::SIDES[$c['side']]) ?></span></p></div>
<div class="actions"><a class="btn" href="<?= url('/contracte') ?>"><?= icon('prev') ?>Contracte</a><?php if ($manage): ?><a class="btn" href="<?= url("/contracte/$id/modifica") ?>"><?= icon('edit') ?>Modifică</a><?php endif ?></div></header>
<div class="cols wide-l"><div class="stack">
  <section class="card"><dl class="props"><?php
    $row('Partener', $c['partner_name']); $row('Obiect', $c['subject']); $row('Număr intern', $c['number']); $row('Număr la partener', $c['partner_number']);
    $row('Semnat la', d($c['sign_date'])); $row('În vigoare de la', d($c['start_date'])); $row('Expiră la', $c['end_date'] ? d($c['end_date']) : 'durată nedeterminată');
    $row('Valoare', Contracts::money($c['value'], $c['currency'])); $row('Facturare', $c['billing'] !== '' ? Contracts::BILLING[$c['billing']] ?? '' : ''); $row('Garanții', $c['guarantees']);
    foreach ($fields as $f) $row($f['label'], Contracts::show($f, $custom[$f['id']] ?? ''));
    $row('Observații', $c['notes']); $row('Adăugat de', $c['creator_name'] . ', ' . dt($c['created_at']));
  ?></dl></section>
  <section class="card"><div class="sec-h"><h2>Fișierele contractului</h2></div>
  <?php if (!$live): ?><p class="muted">Niciun fișier în dosar.</p><?php endif ?>
  <ul class="files"><?php foreach ($live as $f): $k = $kind($f); $src = url("/contracte/fisiere/{$f['id']}", ['vezi' => 1]); ?><li><?= icon('file') ?><div><a href="<?= $k === 'data' ? url("/contracte/fisiere/{$f['id']}") : $src ?>" data-view="<?= $f['id'] ?>" data-kind="<?= $k ?>" data-src="<?= $k === 'data' ? '' : $src ?>" data-api="<?= url("/contracte/fisiere/{$f['id']}/previzualizare") ?>" data-dl="<?= url("/contracte/fisiere/{$f['id']}") ?>"><?= e($f['original_name']) ?></a><small><span class="tag"><?= e(Contracts::KINDS[$f['kind']] ?? $f['kind']) ?></span> <?= human_size((int) $f['size']) ?> · <?= e($f['uploader']) ?>, <?= dt($f['uploaded_at']) ?></small></div>
    <a class="btn icon-only" href="<?= url("/contracte/fisiere/{$f['id']}") ?>" aria-label="Descarcă <?= e($f['original_name']) ?>"><?= icon('down') ?></a>
    <?php if ($manage): ?><details class="menu"><summary class="btn icon-only" aria-label="Scoate <?= e($f['original_name']) ?>"><?= icon('x') ?></summary><form method="post" class="menu-list pad" action="<?= url("/contracte/fisiere/{$f['id']}/sterge") ?>"><?= csrf_field() ?><label>Motivul<input name="reason" required maxlength="255"></label><button class="btn danger">Scoate fișierul</button></form></details><?php endif ?>
    <?php if (Gdpr::can()) echo partial('_erase', ['action' => url("/contracte/fisiere/{$f['id']}/elimina"), 'name' => $f['original_name']]) ?></li><?php endforeach ?></ul>
  <?php if ($c['purged_at']): ?><p class="muted">Fișierele au fost eliminate la expirarea termenului de păstrare.</p><?php endif ?>
  <?php foreach ($files as $f): if ($f['deleted_at'] && !($c['purged_at'] && $f['purged_at'])): ?><div class="gone"><p class="muted small"><?php if ($f['purged_at']): ?>Un fișier a fost șters definitiv la <?= dt($f['purged_at']) ?>: <?= e(preg_replace('/^Șters definitiv: /u', '', $f['deleted_reason'])) ?><?php else: ?><s><?= e($f['original_name']) ?></s> scos la <?= dt($f['deleted_at']) ?>: <?= e($f['deleted_reason']) ?><?php endif ?></p><?php if (!$f['purged_at'] && Gdpr::can()) echo partial('_erase', ['action' => url("/contracte/fisiere/{$f['id']}/elimina"), 'name' => $f['original_name']]) ?></div><?php endif; endforeach ?>
  <?php if ($manage): ?><form method="post" enctype="multipart/form-data" action="<?= url("/contracte/$id/fisiere") ?>" class="stack" data-guard><?= csrf_field() ?>
    <label>Ce adaugi<select name="kind"><?= options(Contracts::KINDS, $live ? 'act_aditional' : 'contract') ?></select></label>
    <label class="drop slim" data-drop><?= icon('upload') ?><span>Trage fișiere aici sau <u>alege-le</u></span><input type="file" name="files[]" multiple required accept="<?= Files::accept() ?>"></label><ul class="picked"></ul><div><button class="btn">Adaugă fișierele</button></div></form><?php endif ?>
  <?php if ($live): ?><button type="button" class="btn" data-view-first><?= icon('eye') ?>Previzualizează<?= count($live) > 1 ? ' (' . count($live) . ')' : '' ?></button><?php endif ?></section>
  <section class="card stack"><h2>Documente din registratură</h2>
  <?php if (!$docs): ?><p class="muted">Niciun document din registratură în dosar.</p><?php else: ?><ul class="clist"><?php foreach ($docs as $r): ?><li><span class="tag"><?= e(Contracts::KINDS[$r['link_kind']] ?? $r['link_kind']) ?></span> <a href="<?= url("/documente/{$r['id']}") ?>">nr. <?= e(doc_no($r)) ?></a> din <?= d($r['reg_date']) ?> · <?= e(mb_strimwidth($r['subject'], 0, 120, '…')) ?><?php if ($r['files']): ?> <small><?= nr((int) $r['files'], 'fișier', 'fișiere') ?></small><?php endif ?>
    <?php if ($manage): ?><form method="post" action="<?= url("/contracte/$id/document/sterge") ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="document_id" value="<?= $r['id'] ?>"><button class="btn icon-only" aria-label="Scoate din dosar nr. <?= e(doc_no($r)) ?>"><?= icon('x') ?></button></form><?php endif ?></li><?php endforeach ?></ul><?php endif ?>
  <?php if ($hidden): ?><p class="muted small">Mai <?= $hidden === 1 ? 'există un document' : 'există ' . nr($hidden, 'document', 'documente') ?> la care nu ai acces.</p><?php endif ?>
  <?php if ($manage): ?><details><summary>Adaugă un document înregistrat</summary><form method="post" action="<?= url("/contracte/$id/document") ?>" class="grid3"><?= csrf_field() ?>
    <label>Nr. de înregistrare<input name="ref" required placeholder="125/<?= date('Y') ?>"></label><label>Ce este<select name="kind"><?= options(Contracts::KINDS, 'act_aditional') ?></select></label><div class="bottom"><button class="btn">Adaugă</button></div></form>
    <p class="muted small">Actele adiționale, facturile sau corespondența cu partenerul, înregistrate deja în registratură. Fișierele lor rămân în documentul din registru.</p></details><?php endif ?></section>
  <section class="card"><h2>Istoric</h2><ol class="history"><?php foreach ($events as $ev): $det = json_decode($ev['details'], true) ?: []; ?><li><small><?= dt($ev['at']) ?></small><div><b><?= e($ev['who']) ?></b> <?= e($acts[$ev['action']] ?? $ev['action']) ?><?php
    foreach ($det as $k => $x) { if ($k === 'sha256' || $ev['action'] === 'contract.adaugat' && $k !== 'fisiere') continue;
      if ($k === 'fisiere' && is_array($x)) { echo '<span class="det">' . e(implode(', ', array_column($x, 'nume'))) . '</span>'; continue; }
      echo '<span class="det">' . e($k) . ': ' . (is_array($x) ? '<s>' . e($x[0] !== '' ? $x[0] : 'gol') . '</s> → ' . e($x[1] !== '' ? $x[1] : 'gol') : e($x)) . '</span>'; } ?></div></li><?php endforeach ?></ol></section>
</div><aside class="stack">
  <section class="card stack"><h2>Termene</h2><dl class="props compact"><?php
    $row('Expiră la', $c['end_date'] ? d($c['end_date']) : 'nedeterminat');
    $row('Prelungire automată', $c['auto_renew'] ? 'da, cu ' . nr((int) $c['renew_months'], 'lună', 'luni') : 'nu');
    $row('Termen de denunțare', $notice ? d($notice) . ' (cu ' . nr((int) $c['notice_days'], 'zi', 'zile') . ' înainte)' : '');
    $row('Avertizare', $c['end_date'] && $c['status'] === 'activ' ? 'cu ' . nr((int) $c['alert_days'], 'zi', 'zile') . ' înainte' : '');
    $row('Păstrare până la', ($u = Gdpr::contractUntil($c)) ? d($u) : '');
    $row('Responsabil', $c['responsible_name'] ?? 'nimeni (avertizările merg la ' . $c['creator_name'] . ')'); $row('Departament', $c['department_name']);
  ?></dl></section>
  <?php if ($manage): $f = fn(string $to) => '<form method="post" data-guard action="' . url("/contracte/$id/stare") . '" class="stack">' . csrf_field() . '<input type="hidden" name="to" value="' . $to . '">'; ?><section class="card stack acts"><h2>Situație</h2>
  <?php if ($c['status'] === 'activ'): ?>
    <details><summary>Încetat (la termen sau prin acord)</summary><?= $f('incetat') ?><label>Data încetării<input type="date" name="date" value="<?= e(min(date('Y-m-d'), $c['end_date'] ?: date('Y-m-d'))) ?>"></label><label>Observații<input name="reason" maxlength="500"></label><button class="btn">Marchează încetat</button></form></details>
    <details><summary>Reziliat</summary><?= $f('reziliat') ?><label>Data rezilierii<input type="date" name="date" value="<?= date('Y-m-d') ?>"></label><label>Motivul<input name="reason" required maxlength="500"></label><button class="btn danger">Marchează reziliat</button></form></details>
    <p class="muted small">Contractele încetate sau reziliate nu mai primesc avertizări.</p>
  <?php else: ?><p><?= e(Contracts::STATUSES[$c['status']]) ?> la <?= d($c['closed_date']) ?>.</p><?= $f('activ') ?><button class="btn">Reactivează</button></form><?php endif ?></section><?php endif ?>
</aside></div>
<?php if ($live) echo partial('_viewer') ?>
