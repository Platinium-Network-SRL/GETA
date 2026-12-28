<div class="help-wrap">
<nav class="card help-toc" aria-label="Cuprins"><h2>Cuprins</h2><ul><?php foreach ($toc as $slug => $s): ?><li class="l<?= $s['level'] ?>"><a href="#<?= $slug ?>"><?= e($s['title']) ?></a></li><?php endforeach ?></ul></nav>
<article class="card prose help"><?= $html ?></article>
</div>
