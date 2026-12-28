<?php // Meniul „⋯” al unui fișier: retragere (rămâne în istoric) și ștergere definitivă (GDPR)
if (!$retract && !$erase) return; ?>
<details class="menu"><summary class="btn icon-only" aria-label="Alte acțiuni pentru <?= e($name) ?>" title="Alte acțiuni"><?= icon('more') ?></summary><div class="menu-list pad file-menu">
<?php if ($retract): ?><details><summary><?= icon('x') ?><?= e($retractLabel) ?></summary><form method="post" class="stack" action="<?= e($retract) ?>"><?= csrf_field() ?><p class="small muted">Fișierul nu mai apare în listă, dar rămâne păstrat și vizibil în istoric.</p><label>Motivul<input name="reason" required maxlength="255"></label><button class="btn"><?= e($retractLabel) ?></button></form></details><?php endif ?>
<?php if ($erase): ?><details><summary class="danger-ghost"><?= icon('trash') ?>Șterge definitiv…</summary><form method="post" class="stack" action="<?= e($erase) ?>"><?= csrf_field() ?>
<p class="small muted">Pentru fișiere urcate din greșeală sau o cerere de ștergere a datelor personale. Fișierul dispare de pe server (rămâne cel mult până expiră copiile de siguranță); în istoric rămâne doar mențiunea ștergerii.</p>
<label>Motivul<input name="reason" required maxlength="200" placeholder="ex. cererea nr. 12/2026"></label><label class="check"><input type="checkbox" name="confirm" value="1" required>Înțeleg că nu poate fi recuperat</label><button class="btn danger">Șterge definitiv</button></form></details><?php endif ?>
</div></details>
