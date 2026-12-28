<?php
declare(strict_types=1);

function list_lookups(): array
{
    return [
        'registers' => Docs::registersVisible(),
        'types' => Db::pairs('SELECT id, name FROM doc_types ORDER BY name'),
        'deps' => Db::pairs('SELECT id, name FROM departments ORDER BY name'),
        'users' => Db::pairs('SELECT id, full_name FROM users ORDER BY active DESC, full_name'),
        'years' => Db::pairs('SELECT DISTINCT year, year y FROM register_years ORDER BY year DESC'),
    ];
}
function active_filters(): array { $f = []; foreach (Docs::FILTERS as $k) if (in($k) !== '') $f[$k] = in($k); return $f; }

function page_doc_list(): void
{
    $error = null; $rows = []; $total = 0; $terms = []; $pages = 1; $page = max(1, in_id('p') ?? 1); $per = 25;
    try {
        [$sql, $args, $terms, $order] = Docs::query();
        $total = (int) Db::val("SELECT COUNT(*) FROM documents d $sql", $args);
        $pages = max(1, (int) ceil($total / $per)); $page = min($page, $pages);
        // întâi ID-urile paginii, apoi detaliile: rapid și la sute de mii de documente
        $ids = Db::col("SELECT d.id FROM documents d $sql ORDER BY $order LIMIT $per OFFSET " . ($page - 1) * $per, $args);
        if ($ids) $rows = Db::all(Docs::SELECT . ' WHERE d.id IN (' . implode(',', $ids) . ') ORDER BY FIELD(d.id,' . implode(',', $ids) . ')');
        foreach ($rows as &$r) {
            $r['snippet'] = '';
            $pos = array_filter($terms, fn($t) => !$t['neg']);
            $missing = array_filter($pos, fn($t) => !str_contains($r['search_text'], $t['needle']));
            // doar fișierele care conțin cuvântul lipsă (în text, nu doar în nume), primul care dă un fragment
            foreach ($missing ? Db::all("SELECT original_name, content_raw FROM attachments WHERE document_id=? AND deleted_at IS NULL AND content_raw<>'' AND content_text LIKE ? ORDER BY id", [$r['id'], '%' . reset($missing)['needle'] . '%']) : [] as $a)
                if ($s = Search::snippet((string) $a['content_raw'], $missing)) { $r['snippet'] = $s; $r['snippet_file'] = $a['original_name']; break; }
        }
        unset($r);
    } catch (UserError $e) { $error = $e->getMessage(); }
    $filters = active_filters();
    render('doc_list', compact('rows', 'total', 'terms', 'pages', 'page', 'filters', 'error') + list_lookups() + [
        'title' => 'Documente', 'saved' => Db::all('SELECT * FROM saved_searches WHERE user_id=? ORDER BY name', [Auth::id()]),
        'corrName' => in_id('corr') ? Db::val('SELECT name FROM correspondents WHERE id=?', [in_id('corr')]) : null,
    ]);
}

function page_doc_export(): void
{
    [$sql, $args, , $order] = Docs::query();
    $n = (int) Db::val("SELECT COUNT(*) FROM documents d $sql", $args);
    if ($n > 50000) throw new UserError('Exportul este limitat la 50.000 de documente. Restrânge perioada.');
    Audit::log('export.excel', '', null, ['documente' => $n, 'filtre' => active_filters()]);
    session_write_close();
    $ids = Db::col("SELECT d.id FROM documents d $sql ORDER BY $order", $args);
    $gen = (function () use ($ids) {
        foreach (array_chunk($ids, 500) as $c) foreach (Db::all(Docs::SELECT . ' WHERE d.id IN (' . implode(',', $c) . ') ORDER BY FIELD(d.id,' . implode(',', $c) . ')') as $d) {
            yield [doc_no($d), dt($d['reg_date']), DIRECTIONS[$d['direction']], $d['register_name'], $d['correspondent_name'], $d['ext_number'], d($d['ext_date']), $d['type_name'], $d['subject'], $d['keywords'],
                $d['channel'] === '' ? '' : CHANNELS[$d['channel']], $d['tracking_no'], $d['pages'] === null ? '' : (int) $d['pages'], $d['department_name'], $d['assigned_name'], d($d['due_date']), STATUSES[$d['status']], dt($d['completed_at']), $d['resolution'], $d['dossier'],
                CONFIDENTIALITY[$d['confidentiality']], (int) $d['files']];
        }
    })();
    Xlsx::send('geta_documente_' . date('Ymd_His') . '.xlsx', 'Documente', [['Nr. înregistrare', 16], ['Data înregistrării', 18], ['Direcție', 10], ['Registru', 24], ['Corespondent', 32], ['Nr. document', 16], ['Data documentului', 14], ['Tip', 18], ['Obiect', 50], ['Cuvinte cheie', 28],
        ['Canal', 14], ['AWB', 18], ['Pagini', 8], ['Departament', 20], ['Responsabil', 22], ['Termen', 12], ['Stare', 13], ['Finalizat la', 18], ['Mod de soluționare', 40], ['Dosar', 16], ['Confidențialitate', 16], ['Fișiere', 8]], $gen);
}

function doc_form_data(string $dir): array
{
    return ['types' => Db::all('SELECT id, name, due_days FROM doc_types WHERE active=1 ORDER BY name'), 'registers' => Docs::registersFor($dir)];
}

function page_doc_new(): void
{
    $dir = in_enum('dir', DIRECTIONS, 'IN');
    Auth::need(['IN' => 'doc.create_in', 'OUT' => 'doc.create_out', 'INT' => 'doc.create_int'][$dir]);
    $rel = in_id('raspuns') ? Docs::get(in_id('raspuns')) : null;
    $v = ['handled_date' => date('Y-m-d')];
    if ($rel) $v += ['correspondent_id' => $rel['correspondent_id'], 'correspondent_name' => $rel['correspondent_name'], 'subject' => mb_substr('Răspuns la: ' . $rel['subject'], 0, 500), 'keywords' => $rel['keywords'], 'confidentiality' => $rel['confidentiality'], 'dossier' => $rel['dossier'], 'register_id' => $rel['register_id']];
    render('doc_form', doc_form_data($dir) + ['title' => ['IN' => 'Înregistrează o intrare', 'OUT' => 'Înregistrează o ieșire', 'INT' => 'Înregistrează un document intern'][$dir], 'dir' => $dir, 'v' => $v, 'related' => $rel, 'doc' => null]);
}

function page_doc_create(): void
{
    $dir = in_enum('dir', DIRECTIONS, 'IN');
    if (!once_valid()) { flash('Formularul a fost deja trimis. Verifică lista înainte de a înregistra din nou.', 'warn'); redirect('/documente'); }
    $dup = null;
    try {
        $row = Docs::fromInput($dir);
        $files = Files::uploaded('files');
        if ($dir === 'IN' && in('confirm_dup') !== '1' && ($dup = Docs::duplicate($row))) throw new UserError('Acest document pare deja înregistrat.');
        $id = Docs::create($dir, in_id('register_id') ?? 0, $row, $files, in_id('related_id'));
        once_consume();
        $d = Docs::get($id);
        flash('Înregistrat cu numărul ' . doc_no($d) . '.');
        redirect(in('next') === 'nou' ? '/documente/nou' : "/documente/$id", in('next') === 'nou' ? ['dir' => $dir] : []);
    } catch (UserError $e) {
        $rel = in_id('related_id') ? Docs::find(in_id('related_id')) : null;
        http_response_code(422);
        render('doc_form', doc_form_data($dir) + ['title' => 'Verifică datele', 'dir' => $dir, 'v' => array_filter($_POST, 'is_string'), 'related' => $rel, 'doc' => null, 'error' => $e->getMessage(), 'dup' => $dup, 'hadFiles' => !empty($_FILES['files']['name'][0])]);
    }
}

function page_doc_view(string $id): void
{
    $d = Docs::get((int) $id);
    if ($d['confidentiality'] === 'confidential' || setting('log_all_views') === '1') Audit::log('document.vizualizat', 'document', (int) $id);
    Db::q('UPDATE notifications SET read_at=? WHERE user_id=? AND document_id=? AND read_at IS NULL', [now(), Auth::id(), $id]);
    [$related, $hidden] = Docs::related((int) $id);
    $events = Db::all("SELECT l.at, l.action, l.details, COALESCE(u.full_name, l.username) who FROM audit_log l LEFT JOIN users u ON u.id=l.user_id WHERE l.entity='document' AND l.entity_id=? AND l.action<>'document.vizualizat' ORDER BY l.id DESC LIMIT 100", [$id]);
    render('doc_view', [
        'title' => 'Nr. ' . doc_no($d), 'd' => $d, 'related' => $related, 'hidden' => $hidden, 'events' => $events,
        'files' => Db::all('SELECT a.*, u.full_name uploader FROM attachments a JOIN users u ON u.id=a.uploaded_by WHERE a.document_id=? ORDER BY a.deleted_at IS NOT NULL, a.id', [$id]),
        'comments' => Db::all('SELECT c.*, u.full_name FROM comments c JOIN users u ON u.id=c.user_id WHERE c.document_id=? ORDER BY c.id', [$id]),
        'assignments' => Db::all('SELECT a.*, f.full_name from_name, u.full_name to_name, dep.name dep_name FROM assignments a JOIN users f ON f.id=a.from_user_id LEFT JOIN users u ON u.id=a.user_id LEFT JOIN departments dep ON dep.id=a.department_id WHERE a.document_id=? ORDER BY a.id', [$id]),
        'viewers' => Db::all('SELECT u.id, u.full_name FROM document_viewers v JOIN users u ON u.id=v.user_id WHERE v.document_id=? ORDER BY u.full_name', [$id]),
        'users' => Docs::canAssign($d) ? Db::all('SELECT u.id, u.full_name, u.department_id, dep.name dep FROM users u LEFT JOIN departments dep ON dep.id=u.department_id WHERE u.active=1 ORDER BY u.full_name') : [],
        'deps' => Docs::canAssign($d) ? Db::pairs('SELECT id, name FROM departments WHERE active=1 ORDER BY name') : [],
        'closed' => Docs::yearClosed($d),
        'contracts' => (function () use ($id) { [$w, $a] = Contracts::visible(); return Db::all("SELECT c.id, c.number, c.partner_name, cd.kind FROM contract_documents cd JOIN contracts c ON c.id=cd.contract_id WHERE cd.document_id=? AND $w ORDER BY c.id", [$id, ...$a]); })(),
    ]);
}

function page_doc_edit(string $id): void
{
    $d = Docs::get((int) $id);
    if (!Docs::canEdit($d)) throw new HttpError('Documentul nu mai poate fi modificat.', 403);
    render('doc_form', ['title' => 'Modifică nr. ' . doc_no($d), 'dir' => $d['direction'], 'v' => $d, 'doc' => $d, 'related' => null] + doc_form_data($d['direction']));
}
function page_doc_update(string $id): void
{
    // salvare automată din formular: răspuns JSON, fără redirecționare; și refuzul (document clasat, acces pierdut) ajunge ca mesaj
    if (($_SERVER['HTTP_X_AUTOSAVE'] ?? '') === '1') {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $d = Docs::get((int) $id);
            Docs::edit($d, Docs::fromInput($d['direction']), in_id('version') ?? 0);
            echo json_encode(['ok' => true, 'version' => (int) Db::val('SELECT version FROM documents WHERE id=?', [$d['id']]), 'at' => date('H:i')]);
        } catch (UserError | HttpError $e) {
            http_response_code($e instanceof HttpError ? ($e->getCode() ?: 403) : 422);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        return;
    }
    $d = Docs::get((int) $id);
    try {
        Docs::edit($d, Docs::fromInput($d['direction']), in_id('version') ?? 0);
        flash('Modificările au fost salvate.');
        redirect("/documente/$id");
    } catch (UserError $e) {
        http_response_code(422);
        render('doc_form', ['title' => 'Verifică datele', 'dir' => $d['direction'], 'v' => array_filter($_POST, 'is_string'), 'doc' => $d, 'related' => null, 'error' => $e->getMessage()] + doc_form_data($d['direction']));
    }
}
function page_doc_label(string $id): void { $d = Docs::get((int) $id); render('doc_label', ['title' => 'Etichetă ' . doc_no($d), 'd' => $d], 'layout_print'); }

function page_doc_assign(string $id): void
{
    $d = Docs::get((int) $id);
    Docs::assign($d, in_id('department_id'), in_id('user_id'), in_text('note', 1000, 'Rezoluție'), in_date('due_date', 'Termen'), in_ids('viewers'));
    flash('Documentul a fost repartizat.');
    redirect(Docs::find((int) $id) ? "/documente/$id" : '/documente');
}
function page_doc_status(string $id): void
{
    $d = Docs::get((int) $id); $to = in('to');
    Docs::transition($d, $to, in_text('text', 500, $to === 'anulat' ? 'Motiv' : 'Mod de soluționare'), in_text('dossier', 120, 'Dosar'));
    flash(['in_lucru' => 'Documentul este în lucru.', 'finalizat' => 'Documentul a fost finalizat.', 'clasat' => 'Documentul a fost clasat.', 'anulat' => 'Înregistrarea a fost anulată. Numărul rămâne în registru.'][$to] ?? 'Salvat.');
    redirect("/documente/$id");
}
function page_doc_comment(string $id): void
{
    $d = Docs::get((int) $id);
    if (!Docs::canComment($d)) throw new HttpError('Ai doar drept de citire pe acest document.', 403);
    $body = in_text('body', 5000, 'Comentariu', true);
    Db::insert('comments', ['document_id' => $id, 'user_id' => Auth::id(), 'body' => $body, 'created_at' => now()]);
    foreach (array_unique(array_filter([(int) $d['assigned_user_id'], (int) $d['created_by']])) as $u) Notify::user($u, $d, Auth::user()['full_name'] . ' a comentat');
    redirect("/documente/$id#comentarii");
}
function page_doc_attach(string $id): void
{
    $d = Docs::get((int) $id);
    if (!Docs::canWork($d)) throw new HttpError('Nu poți adăuga fișiere la acest document.', 403);
    $files = Files::uploaded('files');
    if (!$files) throw new UserError('Alege cel puțin un fișier.');
    $stored = Files::store($files);
    try {
        Db::tx(function () use ($id, $stored) {
            Files::attach((int) $id, $stored);
            Audit::log('fisier.adaugat', 'document', (int) $id, ['fisiere' => array_map(fn($s) => ['nume' => $s['original_name'], 'sha256' => $s['sha256']], $stored)]);
        });
    } catch (Throwable $e) { Files::discard($stored); throw $e; }
    flash(count($stored) === 1 ? 'Fișierul a fost adăugat.' : 'Fișierele au fost adăugate.');
    redirect("/documente/$id");
}
function page_doc_link(string $id): void { Docs::link(Docs::get((int) $id), in('ref'), in('kind')); flash('Documentele au fost legate.'); redirect("/documente/$id"); }
function page_doc_unlink(string $id): void { Docs::unlink(Docs::get((int) $id), in_id('other') ?? 0); redirect("/documente/$id"); }
function page_doc_unview(string $id): void { Docs::removeViewer(Docs::get((int) $id), in_id('user_id') ?? 0); redirect(Docs::find((int) $id) ? "/documente/$id" : '/documente'); }

function page_file_get(string $id): void
{
    $a = Db::one('SELECT * FROM attachments WHERE id=? AND deleted_at IS NULL', [(int) $id]) ?? throw new HttpError('Fișierul nu există.', 404);
    Docs::get((int) $a['document_id']);
    $inline = in('vezi') === '1';
    if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') Audit::log($inline ? 'fisier.deschis' : 'fisier.descarcat', 'document', (int) $a['document_id'], ['fisier' => $a['original_name']]);
    Files::send($a, $inline);
}
/** Conținutul pentru fereastra de previzualizare (JSON); ?text=1 cere textul extras (OCR). */
function page_file_preview(string $id): void
{
    $a = Db::one('SELECT * FROM attachments WHERE id=? AND deleted_at IS NULL', [(int) $id]) ?? throw new HttpError('Fișierul nu există.', 404);
    Docs::get((int) $a['document_id']);
    $text = in('text') === '1';
    Audit::log('fisier.deschis', 'document', (int) $a['document_id'], ['fisier' => $a['original_name']] + ($text ? ['mod' => 'text'] : []));
    session_write_close();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($text ? Preview::extracted($a) : Preview::build($a), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
}
function page_file_delete(string $id): void
{
    $a = Db::one('SELECT * FROM attachments WHERE id=? AND deleted_at IS NULL', [(int) $id]) ?? throw new HttpError('Fișierul nu există.', 404);
    $d = Docs::get((int) $a['document_id']);
    if (!Docs::canEdit($d)) throw new HttpError('Fișierul nu poate fi șters.', 403);
    $why = in_text('reason', 255, 'Motiv', true);
    // rămâne pe disc și în istoric; dispare doar din document și din căutare
    Db::tx(function () use ($a, $d, $why) {
        Db::update('attachments', ['deleted_at' => now(), 'deleted_reason' => $why], 'id=?', [$a['id']]);
        Audit::log('fisier.sters', 'document', (int) $d['id'], ['fisier' => $a['original_name'], 'sha256' => $a['sha256'], 'motiv' => $why]);
    });
    flash('Fișierul a fost șters din document.');
    redirect("/documente/{$d['id']}");
}
function page_doc_purge(string $id): void
{
    $d = Docs::get((int) $id);
    if (!$d['retention_until'] || $d['retention_until'] >= date('Y-m-d')) throw new UserError('Termenul de păstrare nu a expirat.');
    if ($d['status'] !== 'clasat' && $d['status'] !== 'anulat') throw new UserError('Se pot elimina doar fișierele documentelor clasate sau anulate.');
    $pv = in_text('pv', 120, 'Proces-verbal de selecționare', true);
    $paths = Db::col('SELECT stored_path FROM attachments WHERE document_id=?', [$id]);
    Db::tx(function () use ($id, $pv, $paths) {
        Db::q("UPDATE attachments SET content_raw=NULL, content_text=NULL, deleted_at=COALESCE(deleted_at,?), deleted_reason=?, index_status='empty' WHERE document_id=?", [now(), "Eliminat conform $pv", $id]);
        Db::update('documents', ['purged_at' => now()], 'id=?', [$id]);
        Audit::log('document.fisiere_eliminate', 'document', (int) $id, ['pv' => $pv, 'fisiere' => count($paths)]);
    });
    foreach ($paths as $p) @unlink(cfg('storage') . "/files/$p");
    flash('Fișierele au fost eliminate definitiv. Poziția din registru rămâne.');
    redirect('/rapoarte/pastrare');
}

function page_search_save(): void
{
    $q = [];
    parse_str(in_text('query', 1500, 'Căutare'), $q);
    $q = array_filter(array_intersect_key($q, array_flip(Docs::FILTERS)), fn($v) => is_string($v) && $v !== '');
    if (!$q) throw new UserError('Aplică întâi un filtru.');
    if (Db::val('SELECT COUNT(*) FROM saved_searches WHERE user_id=?', [Auth::id()]) >= 30) throw new UserError('Poți păstra cel mult 30 de căutări.');
    Db::insert('saved_searches', ['user_id' => Auth::id(), 'name' => in_text('name', 80, 'Nume', true), 'query' => http_build_query($q)]);
    flash('Căutarea a fost salvată.');
    redirect('/documente', $q);
}
function page_search_delete(string $id): void { Db::q('DELETE FROM saved_searches WHERE id=? AND user_id=?', [(int) $id, Auth::id()]); redirect('/documente'); }
