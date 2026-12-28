<form method="post" class="card login"><?= csrf_field() ?>
<h1>Cod de verificare</h1><p>Introdu codul de 6 cifre din aplicația de autentificare.</p>
<?php if (!empty($error)): ?><p class="err-text" role="alert"><?= e($error) ?></p><?php endif ?>
<label>Cod<input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" required autofocus></label>
<button class="btn primary">Verifică</button><p><a href="<?= url('/login') ?>">Înapoi la autentificare</a></p></form>
