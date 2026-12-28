<?php /* fereastra de previzualizare; elementele cu data-view de pe pagină sunt fișierele ei */ ?>
<dialog class="viewer" id="viewer" aria-labelledby="viewer-t">
<header class="viewer-bar">
  <div class="viewer-nav"><button type="button" class="btn icon-only" data-v="prev" aria-label="Fișierul anterior (←)" title="Anterior (←)"><?= icon('prev') ?></button><span class="viewer-count" data-v-count></span><button type="button" class="btn icon-only" data-v="next" aria-label="Fișierul următor (→)" title="Următor (→)"><?= icon('next') ?></button></div>
  <h2 id="viewer-t" data-v-title></h2>
  <div class="viewer-tools">
    <label class="viewer-find" data-v-findbox hidden><?= icon('search') ?><input type="search" data-v-find placeholder="Caută în conținut" aria-label="Caută în conținut"><small data-v-hits aria-live="polite"></small></label>
    <span class="viewer-zoom" data-v-imgtools hidden><button type="button" class="btn icon-only" data-v="zout" aria-label="Micșorează (−)" title="Micșorează (−)"><?= icon('zout') ?></button><button type="button" class="btn viewer-pct" data-v="fit" title="Potrivește în fereastră (0)" data-v-pct>100%</button><button type="button" class="btn icon-only" data-v="zin" aria-label="Mărește (+)" title="Mărește (+)"><?= icon('zin') ?></button><button type="button" class="btn icon-only" data-v="rot" aria-label="Rotește (R)" title="Rotește (R)"><?= icon('rot') ?></button></span>
    <button type="button" class="btn" data-v="text" aria-pressed="false" title="Textul extras din fișier, inclusiv prin OCR (T)" hidden><?= icon('text') ?><span>Text</span></button>
    <a class="btn icon-only" data-v-ext target="_blank" rel="noopener" aria-label="Deschide într-o filă nouă" title="Filă nouă"><?= icon('ext') ?></a>
    <a class="btn icon-only" data-v-dl aria-label="Descarcă" title="Descarcă"><?= icon('down') ?></a>
    <button type="button" class="btn icon-only" data-v="close" aria-label="Închide (Esc)" title="Închide (Esc)"><?= icon('x') ?></button>
  </div>
</header>
<div class="viewer-body" data-v-body></div>
</dialog>
