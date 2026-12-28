<?php
$g = fn(string $k) => e($v[$k] ?? ''); $in = $dir === 'IN'; $int = $dir === 'INT'; $new = !$doc;
$open = $new ? array_filter([$v['tracking_no'] ?? '', $v['pages'] ?? '', $v['annexes'] ?? '', $v['location'] ?? '']) : true;
?>
<header class="page-h"><div class="with-dir"><span class="dir lg dir-<?= $dir ?>"><?= icon(strtolower($dir)) ?></span><div><h1><?= e($title) ?></h1><?php if ($new): ?><p>Numărul și data se atribuie automat la salvare.</p><?php endif ?></div></div></header>
<?php if (!empty($error)): ?><div class="flash err" role="alert"><?= icon('warn') ?><span><?= e($error) ?>
<?php if (!empty($dup)): ?> <?= $dup['visible'] ? 'Vezi <a href="' . url("/documente/{$dup['id']}") . '" target="_blank">nr. ' . e(doc_no($dup)) . '</a>.' : '' ?> Dacă este totuși un document diferit, bifează confirmarea de mai jos.<?php endif ?>
<?php if (!empty($hadFiles)): ?> Fișierele trebuie alese din nou.<?php endif ?></span></div><?php endif ?>
<form method="post" enctype="multipart/form-data" class="doc-form" data-guard<?= $new ? '' : ' data-autosave' ?>><?= csrf_field() ?>
<?php if ($new): echo once_field(); ?><input type="hidden" name="dir" value="<?= $dir ?>"><?php else: ?><input type="hidden" name="version" value="<?= $g('version') ?>"><?php endif ?>
<?php if ($related): ?><input type="hidden" name="related_id" value="<?= (int) $related['id'] ?>"><p class="note"><?= icon('link') ?>Se leagă de nr. <?= e(doc_no($related)) ?>: <?= e($related['subject']) ?></p><?php endif ?>
<div class="cols"><div class="card stack">
  <?php if ($new && count($registers) !== 1): ?><label>Registru<select name="register_id" required><?= options($registers, $v['register_id'] ?? array_key_first($registers)) ?></select></label><?php elseif ($new): ?><input type="hidden" name="register_id" value="<?= array_key_first($registers) ?>"><?php endif ?>
  <label class="req"><?= $in ? 'Expeditor' : ($int ? 'Emitent / destinatar intern' : 'Destinatar') ?><span class="ac"><input name="correspondent_name" value="<?= $g('correspondent_name') ?>" maxlength="190" autocomplete="off" <?= $int ? '' : 'required' ?> <?= $new && !$related ? 'autofocus' : '' ?> data-ac="<?= url('/api/corespondenti') ?>" role="combobox" aria-expanded="false" aria-controls="ac-list" aria-autocomplete="list"><input type="hidden" name="correspondent_id" value="<?= $g('correspondent_id') ?>"><ul id="ac-list" role="listbox" hidden></ul></span><small>Scrie denumirea sau CUI-ul. Dacă nu există în listă, se adaugă.</small></label>
  <label class="req">Obiect<input name="subject" value="<?= $g('subject') ?>" maxlength="500" required placeholder="Pe scurt, despre ce este documentul"></label>
  <div class="grid3"><label>Tip document<select name="doc_type_id" data-types><option value="">Alege</option><?php foreach ($types as $t): ?><option value="<?= $t['id'] ?>" data-days="<?= $in ? e($t['due_days']) : '' ?>"<?= (string) $t['id'] === (string) ($v['doc_type_id'] ?? '') ? ' selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach ?></select></label>
  <label><?= $in ? 'Nr. document expeditor' : 'Nr. propriu document' ?><input name="ext_number" value="<?= $g('ext_number') ?>" maxlength="60"></label>
  <label>Data documentului<input type="date" name="ext_date" value="<?= $g('ext_date') ?>"></label></div>
  <label>Cuvinte cheie<input name="keywords" value="<?= $g('keywords') ?>" maxlength="500" placeholder="separate prin virgulă"><small>Se caută împreună cu obiectul, descrierea și textul din fișiere.</small></label>
  <label>Descriere<textarea name="description" rows="4" maxlength="10000"><?= $g('description') ?></textarea></label>
</div><div class="stack">
  <?php if ($new): ?><div class="card"><h2>Fișiere</h2><label class="drop" data-drop><?= icon('upload') ?><span>Trage fișierele aici sau <u>alege-le</u></span><input type="file" name="files[]" multiple accept="<?= Files::accept() ?>"><small>PDF, imagini, Office, e-mail. Maximum <?= (int) cfg('max_upload_mb') ?> MB pe fișier.</small></label><ul class="picked"></ul></div><?php endif ?>
  <div class="card stack">
  <div class="grid2"><?php if (!$int): ?><label><?= $in ? 'Primit la' : 'Expediat la' ?><input type="date" name="handled_date" value="<?= $g('handled_date') ?>"></label>
  <label><?= $in ? 'Primit prin' : 'Trimis prin' ?><select name="channel"><?= options(CHANNELS, $v['channel'] ?? '') ?></select></label><?php endif ?>
  <label>Termen<input type="date" name="due_date" value="<?= $g('due_date') ?>"></label>
  <label>Acces<select name="confidentiality"><?= options(CONFIDENTIALITY, $v['confidentiality'] ?? 'normal') ?></select></label></div>
  <details<?= $open ? ' open' : '' ?>><summary>Expediere, volum și arhivă</summary><div class="grid2">
  <label class="span2">AWB / nr. recomandată<input name="tracking_no" value="<?= $g('tracking_no') ?>" maxlength="80"></label>
  <label>Pagini<input type="number" min="0" max="60000" name="pages" value="<?= $g('pages') ?>"></label><label>Anexe<input type="number" min="0" max="60000" name="annexes" value="<?= $g('annexes') ?>"></label>
  <label>Dosar<input name="dossier" value="<?= $g('dossier') ?>" maxlength="120"></label><label>Locul originalului<input name="location" value="<?= $g('location') ?>" maxlength="120" placeholder="raft, biblioraft"></label></div></details>
  </div></div></div>
<?php if (!empty($dup)): ?><label class="check"><input type="checkbox" name="confirm_dup" value="1">Este un document diferit, înregistrează-l</label><?php endif ?>
<p class="small muted req-note">Câmpurile marcate cu <span aria-hidden="true">*</span> sunt obligatorii.</p>
<div class="form-act"><?php if (!$new): ?><p class="autosave" data-autosave-status role="status" aria-live="polite">Modificările se salvează automat.</p><?php endif ?><button class="btn primary"<?= $new ? '' : ' data-autosave-submit' ?>><?= $new ? 'Înregistrează' : 'Salvează modificările' ?></button><?php if ($new && !$related): ?><button class="btn" name="next" value="nou">Înregistrează și continuă cu altul</button><?php endif ?><a class="btn ghost" href="<?= $doc ? url("/documente/{$doc['id']}") : url('/documente') ?>"><?= $new ? 'Renunță' : 'Înapoi la document' ?></a></div>
</form>
