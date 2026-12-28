<?php $terms ??= []; $today = date('Y-m-d'); ?>
<div class="table-wrap"><table class="docs"><thead><tr><th>Număr</th><th>Document</th><th>Responsabil</th><th>Termen</th><th>Stare</th></tr></thead><tbody>
<?php foreach ($rows as $r): $late = $r['due_date'] && $r['due_date'] < $today && in_array($r['status'], OPEN_STATUSES, true); ?>
<tr class="<?= $r['status'] === 'anulat' ? 'void' : '' ?>">
  <td class="c-no"><span class="dir dir-<?= $r['direction'] ?>" title="<?= DIRECTIONS[$r['direction']] ?>"><?= icon(strtolower($r['direction'])) ?><span class="vh"><?= DIRECTIONS[$r['direction']] ?></span></span><div><a class="no" href="<?= url("/documente/{$r['id']}") ?>"><?= e(doc_no($r)) ?></a><small><?= dt($r['reg_date']) ?></small></div></td>
  <td class="c-doc"><a href="<?= url("/documente/{$r['id']}") ?>"><?= Search::highlight($r['subject'], $terms) ?></a>
    <small><?= Search::highlight($r['correspondent_name'] ?: 'Intern', $terms) ?><?= $r['type_name'] ? ' · ' . e($r['type_name']) : '' ?><?= $r['ext_number'] !== '' ? ' · nr. ' . Search::highlight($r['ext_number'], $terms) : '' ?>
    <?php if ($r['files']): ?><span class="ic" title="<?= nr((int) $r['files'], 'fișier', 'fișiere') ?>"><?= icon('clip') ?><?= $r['files'] ?></span><?php endif ?><?php if ($r['confidentiality'] === 'confidential'): ?><span class="ic conf"><?= icon('lock') ?>Confidențial</span><?php endif ?></small>
    <?php if (!empty($r['snippet'])): ?><p class="snip"><?= icon('file') ?><span><b><?= e($r['snippet_file']) ?>:</b> <?= $r['snippet'] ?></span></p><?php endif ?></td>
  <td class="c-who<?= $r['assigned_name'] || $r['department_name'] ? '' : ' none' ?>"><?= e($r['assigned_name'] ?? $r['department_name'] ?? '—') ?><?php if ($r['assigned_name'] && $r['department_name']): ?><small><?= e($r['department_name']) ?></small><?php endif ?></td>
  <td class="c-due<?= $r['due_date'] ? '' : ' none' ?>"><?php if ($r['due_date']): ?><span class="<?= $late ? 'late' : '' ?>"><?= d($r['due_date']) ?></span><?php if ($late): ?><small class="late">depășit</small><?php endif; else: ?>—<?php endif ?></td>
  <td class="c-st"><span class="st st-<?= $r['status'] ?>"><?= STATUSES[$r['status']] ?></span></td>
</tr><?php endforeach ?></tbody></table></div>
