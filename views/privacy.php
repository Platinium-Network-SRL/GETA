<article class="card prose narrow"><h1>Informare privind prelucrarea datelor personale</h1>
<?php foreach (preg_split('/\n\s*\n/', $text) as $block): $block = trim($block); if ($block === '') continue;
  if (str_starts_with($block, '# ')) { [$h, $rest] = array_pad(explode("\n", $block, 2), 2, ''); echo '<h2>' . e(substr($h, 2)) . '</h2>'; $block = trim($rest); if ($block === '') continue; }
  echo '<p>' . nl2br(e($block)) . '</p>'; endforeach ?>
<?php if (!Auth::user()): ?><p><a href="<?= url('/login') ?>">Înapoi la autentificare</a></p><?php endif ?></article>
