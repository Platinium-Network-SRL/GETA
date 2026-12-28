<?php
// valorile: din formularul retrimis (la eroare), apoi din contract
$v = isset($old) ? $old : ($c ?? []);
$g = fn(string $k, string $def = '') => e(isset($v[$k]) ? (string) $v[$k] : $def);
$custom = isset($old) ? (array) ($old['f'] ?? []) : (json_decode($c['custom'] ?? '[]', true) ?: []);
$renew = (string) ($v['auto_renew'] ?? '') === '1';
$val = isset($old) ? (string) ($old['value'] ?? '') : (($c['value'] ?? null) === null ? '' : number_format((float) $c['value'], 2, ',', '.'));
?>
<header class="page-h"><div><h1><?= e($title) ?></h1><?php if (!$c): ?><p>Contractul primește un dosar în care adaugi apoi fișiere și documente din registratură.</p><?php endif ?></div></header>
<?php if (!empty($error)): ?><div class="flash err" role="alert"><?= icon('warn') ?><span><?= e($error) ?><?= !$c && !empty($_FILES['files']['name'][0]) ? ' Fișierele trebuie alese din nou.' : '' ?></span></div><?php endif ?>
<form method="post" enctype="multipart/form-data" class="doc-form" data-guard><?= csrf_field() ?>
<?php if ($c): ?><input type="hidden" name="version" value="<?= (int) $c['version'] ?>"><?php endif ?>
<div class="cols"><div class="card stack">
  <h2>Contractul</h2>
  <label class="req">Partener<span class="ac"><input name="partner_name" value="<?= $g('partner_name') ?>" maxlength="200" autocomplete="off" required <?= $c ? '' : 'autofocus' ?> data-ac="<?= url('/api/corespondenti') ?>" role="combobox" aria-expanded="false" aria-controls="ac-list" aria-autocomplete="list"><input type="hidden" name="correspondent_id" value="<?= $g('correspondent_id') ?>"><ul id="ac-list" role="listbox" hidden></ul></span><small>Scrie denumirea sau CUI-ul. Dacă nu există printre corespondenți, se adaugă.</small></label>
  <label class="req">Obiectul contractului<textarea name="subject" rows="2" maxlength="500" required><?= $g('subject') ?></textarea></label>
  <div class="grid3"><label>Număr intern<input name="number" value="<?= $g('number') ?>" maxlength="60"></label><label>Număr la partener<input name="partner_number" value="<?= $g('partner_number') ?>" maxlength="60"></label>
  <label>Partenerul este<select name="side"><?= options(Contracts::SIDES, $v['side'] ?? 'furnizor') ?></select></label></div>
  <div class="grid3"><label>Data semnării<input type="date" name="sign_date" value="<?= $g('sign_date') ?>"></label><label>În vigoare de la<input type="date" name="start_date" value="<?= $g('start_date') ?>"></label>
  <label>Expiră la<input type="date" name="end_date" value="<?= $g('end_date') ?>"><small>Gol = durată nedeterminată.</small></label></div>
  <fieldset><legend>Prelungire și avertizare</legend>
  <label class="check"><input type="checkbox" name="auto_renew" value="1"<?= $renew ? ' checked' : '' ?>>Se prelungește automat dacă nu este denunțat</label>
  <div class="grid3"><label>Prelungire cu (luni)<input type="number" min="1" max="120" name="renew_months" value="<?= $g('renew_months', '12') ?>"></label>
  <label>Denunțare cu (zile înainte)<input type="number" min="1" max="730" name="notice_days" value="<?= $g('notice_days') ?>"><small>Termenul până la care poți opri prelungirea.</small></label>
  <label>Avertizare cu (zile înainte)<input type="number" min="1" max="365" name="alert_days" value="<?= $g('alert_days', (string) Contracts::defaultAlertDays()) ?>"></label></div>
  <p class="muted small">Responsabilul primește notificare și e-mail înainte de expirare, iar la contractele cu prelungire automată, înainte de termenul de denunțare.</p></fieldset>
  <h2>Valoare și facturare</h2>
  <div class="grid3"><label>Valoare<input name="value" value="<?= e($val) ?>" inputmode="decimal" placeholder="ex. 12.500,00"></label><label>Moneda<select name="currency"><?= options(array_combine(Contracts::CURRENCIES, Contracts::CURRENCIES), $v['currency'] ?? 'RON') ?></select></label>
  <label>Facturare<select name="billing"><?= options(Contracts::BILLING, $v['billing'] ?? '') ?></select></label></div>
  <label>Garanții<textarea name="guarantees" rows="2" maxlength="2000" placeholder="ex. scrisoare de garanție bancară 10%, valabilă până la…"><?= $g('guarantees') ?></textarea></label>
<?php if ($fields): ?>  <h2>Alte informații</h2><div class="grid2">
<?php foreach ($fields as $f): $k = (string) $f['id']; $x = $custom[$k] ?? ''; $n = 'f[' . $k . ']'; $req = $f['required'] && $f['kind'] !== 'checkbox' ? ' required' : ''; ?>
  <?php if ($f['kind'] === 'checkbox'): ?><label class="check"><input type="checkbox" name="<?= $n ?>" value="1"<?= $x ? ' checked' : '' ?>><?= e($f['label']) ?></label>
  <?php elseif ($f['kind'] === 'textarea'): ?><label class="span2<?= $req ? ' req' : '' ?>"><?= e($f['label']) ?><textarea name="<?= $n ?>" rows="2" maxlength="5000"<?= $req ?>><?= e($x) ?></textarea></label>
  <?php elseif ($f['kind'] === 'select'): ?><label class="<?= $req ? 'req' : '' ?>"><?= e($f['label']) ?><select name="<?= $n ?>"<?= $req ?>><?= options(array_combine(Contracts::options($f), Contracts::options($f)) ?: [], (string) $x, 'Alege') ?></select></label>
  <?php else: ?><label class="<?= $req ? 'req' : '' ?>"><?= e($f['label']) ?><input name="<?= $n ?>" value="<?= e(is_bool($x) ? '' : $x) ?>"<?= $f['kind'] === 'date' ? ' type="date"' : ($f['kind'] === 'number' ? ' inputmode="decimal"' : ' maxlength="500"') ?><?= $req ?>></label><?php endif ?>
<?php endforeach ?></div>
<?php endif ?>
  <label>Observații<textarea name="notes" rows="3" maxlength="5000"><?= $g('notes') ?></textarea></label>
</div><div class="card stack">
  <h2>Cine urmărește</h2>
  <label>Responsabil<select name="responsible_id"><?= options($users, $v['responsible_id'] ?? ($c ? '' : Auth::id()), 'Nimeni') ?></select><small>Primește avertizările. Fără responsabil, le primește cel care a adăugat contractul.</small></label>
  <label>Departament<select name="department_id"><?= options($deps, $v['department_id'] ?? '', 'Niciunul') ?></select></label>
<?php if (!$c): ?>  <h2>Fișiere</h2><label class="drop" data-drop><?= icon('upload') ?><span>Trage aici contractul scanat și anexele sau <u>alege-le</u></span><input type="file" name="files[]" multiple accept="<?= Files::accept() ?>"></label><ul class="picked"></ul>
  <p class="muted small">PDF, imagini, Office, e-mail. Maximum <?= (int) cfg('max_upload_mb') ?> MB pe fișier. După salvare poți adăuga oricând alte fișiere și documente din registratură.</p><?php endif ?>
</div></div>
<p class="small muted req-note">Câmpurile marcate cu <span aria-hidden="true">*</span> sunt obligatorii.</p>
<div class="form-act"><button class="btn primary"><?= $c ? 'Salvează modificările' : 'Adaugă contractul' ?></button><a class="btn ghost" href="<?= url($c ? "/contracte/{$c['id']}" : '/contracte') ?>">Renunță</a></div>
</form>
