<form method="post" class="card login"><?= csrf_field() ?>
<h1>Autentificare</h1>
<?php if (!empty($error)): ?><p class="err-text" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if (Ldap::mode() !== 'local'): ?><p class="muted small">Folosește contul de Windows al companiei<?= Ldap::mode() === 'mixt' ? ' sau contul primit de la administrator' : '' ?>.</p><?php endif ?>
<label>Utilizator<input name="username" autocomplete="username" autocapitalize="none" required <?= empty($username) ? 'autofocus' : '' ?> value="<?= e($username ?? '') ?>"></label>
<label>Parolă<input type="password" name="password" autocomplete="current-password" required <?= empty($username) ? '' : 'autofocus' ?>></label>
<?php if ($days = Auth::rememberDays()): ?><label class="check"><input type="checkbox" name="remember" value="1"<?= !empty($remember) ? ' checked' : '' ?>>Păstrează-mă autentificat <?= nr($days, 'zi', 'zile') ?></label><?php endif ?>
<button class="btn primary">Intră în cont</button></form>
<?php if (setting('privacy_text') !== ''): ?><p class="guest-foot"><a href="<?= url('/confidentialitate') ?>">Informare privind datele personale</a></p><?php endif ?>
