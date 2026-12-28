<?php
declare(strict_types=1);

function contract_need_access(): void { if (!Contracts::anyAccess()) throw new HttpError('Nu ai acces la evidența contractelor.', 403); }
function contract_need_manage(): void { if (!Contracts::canManage()) throw new HttpError('Nu ai dreptul să adaugi sau să modifici contracte.', 403); }
function contract_form_data(): array
{
    return ['fields' => Contracts::fields(), 'deps' => Db::pairs('SELECT id, name FROM departments WHERE active=1 ORDER BY name'),
        'users' => Db::pairs('SELECT id, full_name FROM users WHERE active=1 ORDER BY full_name')];
}

function page_contract_list(): void
{
    contract_need_access();
    [$w, $a] = Contracts::query();
    $per = 50; $total = (int) Db::val("SELECT COUNT(*) FROM contracts c WHERE $w", $a);
    $pages = max(1, (int) ceil($total / $per)); $page = min(max(1, in_id('p') ?? 1), $pages);
    $sort = ['expira' => 'c.end_date IS NULL, c.end_date, c.id', 'partener' => 'c.partner_name, c.id', 'recent' => 'c.id DESC'][in('sort')] ?? 'c.end_date IS NULL, c.end_date, c.id';
    $rows = Db::all(Contracts::SELECT . " WHERE $w ORDER BY $sort LIMIT $per OFFSET " . ($page - 1) * $per, $a);
    render('contracts_list', ['title' => 'Contracte', 'rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages,
        'deps' => Db::pairs('SELECT id, name FROM departments WHERE active=1 ORDER BY name'),
        'users' => Db::pairs('SELECT DISTINCT u.id, u.full_name FROM users u JOIN contracts c ON c.responsible_id=u.id ORDER BY u.full_name')]);
}

function page_contract_export(): void
{
    contract_need_access();
    if (!Auth::can('report.export') && !Contracts::canManage()) throw new HttpError('Nu ai dreptul să exporți.', 403);
    [$w, $a] = Contracts::query();
    $fields = Contracts::fields();
    $rows = Db::all(Contracts::SELECT . " WHERE $w ORDER BY c.end_date IS NULL, c.end_date, c.id LIMIT 20000", $a);
    Audit::log('contracte.exportate', '', null, ['randuri' => count($rows)]);
    $cols = [['Nr. intern', 14], ['Nr. la partener', 16], ['Partener', 32], ['Tip partener', 12], ['Obiect', 48], ['Data semnării', 13], ['În vigoare de la', 14], ['Expiră la', 12],
        ['Prelungire automată', 12], ['Termen denunțare', 14], ['Valoare', 14], ['Moneda', 8], ['Facturare', 14], ['Garanții', 30], ['Departament', 20], ['Responsabil', 22], ['Situație', 22]];
    foreach ($fields as $f) $cols[] = [$f['label'], 18];
    Xlsx::send('contracte_' . date('Ymd_His') . '.xlsx', 'Contracte', $cols, (function () use ($rows, $fields) {
        foreach ($rows as $c) {
            $custom = json_decode($c['custom'] ?: '[]', true) ?: [];
            yield [$c['number'], $c['partner_number'], $c['partner_name'], Contracts::SIDES[$c['side']], $c['subject'], d($c['sign_date']), d($c['start_date']), d($c['end_date']) ?: 'nedeterminat',
                $c['auto_renew'] ? "da, {$c['renew_months']} luni" : 'nu', d(Contracts::noticeDate($c)), $c['value'] === null ? '' : (float) $c['value'], $c['currency'], Contracts::BILLING[$c['billing']] ?? '',
                $c['guarantees'], (string) $c['department_name'], (string) $c['responsible_name'], Contracts::state($c)[1],
                ...array_map(fn($f) => Contracts::show($f, $custom[$f['id']] ?? ''), $fields)];
        }
    })());
}

function page_contract_new(): void
{
    contract_need_manage();
    render('contract_form', ['title' => 'Contract nou', 'c' => null] + contract_form_data());
}
function page_contract_create(): void
{
    contract_need_manage();
    try {
        $id = Contracts::create(Contracts::fromInput(), Files::uploaded('files'));
    } catch (UserError $e) {
        render('contract_form', ['title' => 'Contract nou', 'c' => null, 'error' => $e->getMessage(), 'old' => $_POST] + contract_form_data());
        return;
    }
    flash('Contractul a fost adăugat.');
    redirect("/contracte/$id");
}
function page_contract_edit(string $id): void
{
    contract_need_manage();
    $c = Contracts::get((int) $id);
    render('contract_form', ['title' => 'Modifică contractul', 'c' => $c] + contract_form_data());
}
function page_contract_update(string $id): void
{
    contract_need_manage();
    $c = Contracts::get((int) $id);
    try { Contracts::edit($c, Contracts::fromInput(), in_id('version') ?? 0); }
    catch (UserError $e) {
        render('contract_form', ['title' => 'Modifică contractul', 'c' => $c, 'error' => $e->getMessage(), 'old' => $_POST] + contract_form_data());
        return;
    }
    flash('Modificările au fost salvate.');
    redirect("/contracte/$id");
}

function page_contract_view(string $id): void
{
    $c = Contracts::get((int) $id);
    Db::q('UPDATE notifications SET read_at=? WHERE user_id=? AND contract_id=? AND read_at IS NULL', [now(), Auth::id(), $id]);
    [$docs, $hidden] = Contracts::documents((int) $id);
    render('contract_view', ['title' => 'Contract ' . ($c['number'] !== '' ? $c['number'] . ' · ' : '') . $c['partner_name'], 'c' => $c, 'docs' => $docs, 'hidden' => $hidden,
        'fields' => Contracts::fields(true),
        'files' => Db::all('SELECT f.*, u.full_name uploader FROM contract_files f JOIN users u ON u.id=f.uploaded_by WHERE f.contract_id=? ORDER BY f.deleted_at IS NOT NULL, f.id', [$id]),
        'events' => Db::all("SELECT l.at, l.action, l.details, COALESCE(u.full_name, l.username) who FROM audit_log l LEFT JOIN users u ON u.id=l.user_id WHERE l.entity='contract' AND l.entity_id=? ORDER BY l.id DESC LIMIT 100", [$id])]);
}

function page_contract_status(string $id): void
{
    contract_need_manage();
    $c = Contracts::get((int) $id);
    $to = in('to');
    Contracts::setStatus($c, $to, in_date('date', 'Data'), $to === 'activ' ? '' : in_text('reason', 500, 'Motiv', $to === 'reziliat'));
    flash(['activ' => 'Contractul a fost reactivat.', 'incetat' => 'Contractul a fost marcat ca încetat.', 'reziliat' => 'Contractul a fost marcat ca reziliat.'][$to]);
    redirect("/contracte/$id");
}

function page_contract_attach(string $id): void
{
    contract_need_manage();
    $c = Contracts::get((int) $id);
    $files = Files::uploaded('files');
    if (!$files) throw new UserError('Alege cel puțin un fișier.');
    $kind = isset(Contracts::KINDS[in('kind')]) ? in('kind') : 'altul';
    $stored = Files::store($files);
    try {
        Db::tx(function () use ($c, $stored, $kind) {
            Contracts::attach((int) $c['id'], $stored, $kind);
            Audit::log('contract.fisiere_adaugate', 'contract', (int) $c['id'], ['tip' => Contracts::KINDS[$kind], 'fisiere' => array_map(fn($s) => ['nume' => $s['original_name']], $stored)]);
        });
    } catch (Throwable $e) { Files::discard($stored); throw $e; }
    flash(count($stored) === 1 ? 'Fișierul a fost adăugat.' : 'Fișierele au fost adăugate.');
    redirect("/contracte/$id");
}

function page_contract_link(string $id): void
{
    contract_need_manage();
    $d = Contracts::linkDocument(Contracts::get((int) $id), in('ref'), in('kind'));
    flash('Documentul ' . doc_no($d) . ' a fost adăugat în dosarul contractului.');
    redirect("/contracte/$id");
}
function page_contract_unlink(string $id): void
{
    contract_need_manage();
    $c = Contracts::get((int) $id);
    $docId = in_id('document_id') ?? 0;
    $no = Db::val("SELECT CONCAT(IF(r.prefix<>'', CONCAT(r.prefix,'-'), ''), d.number, '/', d.year) FROM documents d JOIN registers r ON r.id=d.register_id WHERE d.id=?", [$docId]);
    if (Db::q('DELETE FROM contract_documents WHERE contract_id=? AND document_id=?', [$c['id'], $docId])->rowCount()) Audit::log('contract.document_scos', 'contract', (int) $c['id'], ['document' => (string) $no]);
    redirect("/contracte/$id");
}

/** Fișierele contractului: acces prin contract. */
function contract_file(string $id): array
{
    $f = Db::one('SELECT * FROM contract_files WHERE id=? AND deleted_at IS NULL', [(int) $id]) ?? throw new HttpError('Fișierul nu există.', 404);
    Contracts::get((int) $f['contract_id']);
    return $f;
}
function page_contract_file_get(string $id): void
{
    $f = contract_file($id);
    $inline = in('vezi') === '1';
    if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') Audit::log($inline ? 'fisier.deschis' : 'fisier.descarcat', 'contract', (int) $f['contract_id'], ['fisier' => $f['original_name']]);
    Files::send($f, $inline);
}
function page_contract_file_preview(string $id): void
{
    $f = contract_file($id);
    $text = in('text') === '1';
    Audit::log('fisier.deschis', 'contract', (int) $f['contract_id'], ['fisier' => $f['original_name']] + ($text ? ['mod' => 'text'] : []));
    session_write_close();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($text ? Preview::extracted($f) : Preview::build($f), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
}
function page_contract_file_delete(string $id): void
{
    contract_need_manage();
    $f = contract_file($id);
    $why = in_text('reason', 255, 'Motiv', true);
    // rămâne pe disc și în istoric; dispare doar din dosar și din căutare
    Db::tx(function () use ($f, $why) {
        Db::update('contract_files', ['deleted_at' => now(), 'deleted_reason' => $why], 'id=?', [$f['id']]);
        Audit::log('fisier.sters', 'contract', (int) $f['contract_id'], ['fisier' => $f['original_name'], 'sha256' => $f['sha256'], 'motiv' => $why]);
    });
    flash('Fișierul a fost scos din dosar.');
    redirect("/contracte/{$f['contract_id']}");
}

/* ---------- Câmpurile personalizate ---------- */
function page_contract_fields(): void
{
    render('contract_fields', ['title' => 'Câmpuri pentru contracte', 'fields' => Contracts::fields(true)]);
}
function page_contract_field_save(): void
{
    $id = in_id('id');
    $old = $id ? (Db::one('SELECT * FROM contract_fields WHERE id=?', [$id]) ?? throw new HttpError('Câmpul nu există.', 404)) : null;
    $row = ['label' => in_text('label', 80, 'Denumire', true), 'kind' => in_enum('kind', Contracts::FIELD_KINDS, 'text'),
        'options' => implode("\n", array_slice(array_values(array_unique(array_filter(array_map(fn($o) => mb_substr(trim($o), 0, 100), explode("\n", in('options'))), fn($o) => $o !== ''))), 0, 100)),
        'required' => in('required') === '1' ? 1 : 0, 'sort' => max(-999, min(999, (int) in('sort'))), 'active' => !$old || in('active') === '1' ? 1 : 0];
    if ($row['kind'] === 'select' && $row['options'] === '') throw new UserError('Scrie variantele listei, câte una pe rând.');
    if ($row['kind'] !== 'select') $row['options'] = '';
    // tipul nu se schimbă după ce câmpul are valori: datele vechi ar deveni greșite
    if ($old && $old['kind'] !== $row['kind'] && Db::val('SELECT 1 FROM contracts WHERE JSON_VALUE(custom, ?) IS NOT NULL LIMIT 1', ['$."' . $old['id'] . '"'])) throw new UserError('Tipul câmpului nu se mai poate schimba: există contracte cu valori completate. Creează un câmp nou.');
    if ($old) Db::update('contract_fields', $row, 'id=?', [$id]); else $id = Db::insert('contract_fields', $row);
    Audit::log($old ? 'contract_camp.modificat' : 'contract_camp.adaugat', '', null, ['camp' => $row['label'], 'tip' => Contracts::FIELD_KINDS[$row['kind']], 'activ' => $row['active']]);
    flash('Câmpul a fost salvat.');
    redirect('/contracte/campuri');
}
