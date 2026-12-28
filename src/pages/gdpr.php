<?php
declare(strict_types=1);

/* ---------- Date personale (GDPR) ---------- */

function gdpr_reason(): string
{
    if (in('confirm') !== '1') throw new UserError('Bifează confirmarea: operația nu poate fi anulată.');
    return in_text('reason', 200, 'Motiv', true);
}

/** Ștergere definitivă a unui fișier, scos sau nu din document: pentru fișiere urcate din greșeală sau cereri de ștergere. */
function page_file_erase(string $id): void
{
    $f = Db::one('SELECT * FROM attachments WHERE id=? AND purged_at IS NULL', [(int) $id]) ?? throw new HttpError('Fișierul nu există.', 404);
    Docs::get((int) $f['document_id']);
    Gdpr::eraseFile('attachments', $f, gdpr_reason());
    flash('Fișierul a fost șters definitiv.');
    redirect("/documente/{$f['document_id']}");
}
function page_contract_file_erase(string $id): void
{
    $f = Db::one('SELECT * FROM contract_files WHERE id=? AND purged_at IS NULL', [(int) $id]) ?? throw new HttpError('Fișierul nu există.', 404);
    Contracts::get((int) $f['contract_id']);
    Gdpr::eraseFile('contract_files', $f, gdpr_reason());
    flash('Fișierul a fost șters definitiv.');
    redirect("/contracte/{$f['contract_id']}");
}

function page_user_anonymize(string $id): void
{
    if (!Gdpr::can()) throw new HttpError('Interzis', 403);
    $u = Db::one('SELECT * FROM users WHERE id=?', [(int) $id]) ?? throw new HttpError('Utilizatorul nu există.', 404);
    if ((int) $id === Auth::id()) throw new UserError('Nu îți poți anonimiza propriul cont.');
    if ($u['active']) throw new UserError('Dezactivează întâi contul.');
    if ($u['anonymized_at']) throw new UserError('Contul este deja anonimizat.');
    guard_role((int) $u['role_id']);
    if (in('confirm') !== '1') throw new UserError('Bifează confirmarea: operația nu poate fi anulată.');
    Gdpr::anonymizeUser($u);
    flash('Contul a fost anonimizat.');
    redirect('/admin/utilizatori');
}

function page_corr_anonymize(string $id): void
{
    $c = Db::one('SELECT * FROM correspondents WHERE id=?', [(int) $id]) ?? throw new HttpError('Corespondentul nu există.', 404);
    if ($c['anonymized_at']) throw new UserError('Corespondentul este deja anonimizat.');
    if (in('confirm') !== '1') throw new UserError('Bifează confirmarea: operația nu poate fi anulată.');
    Gdpr::anonymizeCorrespondent($c);
    flash('Datele de contact au fost șterse, iar corespondentul a fost anonimizat.');
    redirect('/corespondenti');
}

/** Răspuns la cererea de acces (art. 15): tot ce conține aplicația despre o persoană. */
function page_report_person(): void
{
    $q = trim(mb_substr(in('q'), 0, 100));
    $res = mb_strlen($q) >= 3 ? Gdpr::find($q) : null;
    if ($res !== null) Audit::log('date_personale.cautate', '', null, ['cautare' => $q, 'rezultate' => array_sum(array_map('count', $res))] + (in('export') === '1' ? ['export' => 1] : []));
    if ($res !== null && in('export') === '1') {
        $rows = [];
        foreach ($res['corr'] as $c) $rows[] = ['Corespondent', $c['name'], implode(', ', array_filter([$c['tax_id'], $c['address'], $c['email'], $c['phone']])), CORR_KINDS[$c['kind']], $c['notes']];
        foreach ($res['docs'] as $d) $rows[] = ['Document nr. ' . doc_no($d) . ' din ' . d($d['reg_date']), $d['correspondent_name'], $d['subject'], STATUSES[$d['status']], ($d['retention_until'] ? 'păstrare până la ' . d($d['retention_until']) : '')];
        foreach ($res['contracts'] as $c) $rows[] = ['Contract' . ($c['number'] !== '' ? " nr. {$c['number']}" : ''), $c['partner_name'], $c['subject'], Contracts::STATUSES[$c['status']], ($u = Gdpr::contractUntil($c)) ? 'păstrare până la ' . d($u) : ''];
        foreach ($res['users'] as $u) $rows[] = ['Utilizator', $u['full_name'], implode(', ', array_filter([$u['username'], $u['email']])), $u['role_name'], 'creat la ' . dt($u['created_at'])];
        Xlsx::send('date-personale.xlsx', 'Date personale', [['Ce este', 30], ['Nume', 32], ['Detalii', 60], ['Situație', 16], ['Observații', 30]], $rows);
    }
    render('report_person', ['title' => 'Date despre o persoană', 'q' => $q, 'res' => $res]);
}

function page_contract_purge(string $id): void
{
    $c = Contracts::get((int) $id);
    $until = Gdpr::contractUntil($c);
    if (!$until || $until >= date('Y-m-d')) throw new UserError('Termenul de păstrare al contractului nu a expirat.');
    $pv = in_text('pv', 120, 'Proces-verbal de selecționare', true);
    $files = Db::all('SELECT * FROM contract_files WHERE contract_id=? AND purged_at IS NULL', [$id]);
    $paths = Db::tx(function () use ($id, $pv, $files) {
        $paths = array_map(fn($f) => Gdpr::eraseFile('contract_files', $f, "conform $pv", false), $files);
        Db::update('contracts', ['purged_at' => now()], 'id=?', [$id]);
        Audit::log('contract.fisiere_eliminate', 'contract', (int) $id, ['pv' => $pv, 'fisiere' => count($files)]);
        return $paths;
    });
    foreach ($paths as $p) @unlink($p);
    flash('Fișierele contractului au fost eliminate definitiv. Contractul rămâne în evidență.');
    redirect('/rapoarte/pastrare');
}

/** Informarea privind prelucrarea datelor (art. 13), vizibilă și fără autentificare. */
function page_privacy(): void
{
    $text = setting('privacy_text');
    if ($text === '') throw new HttpError('Pagina nu a fost completată încă.', 404);
    render('privacy', ['title' => 'Confidențialitate', 'text' => $text], Auth::user() ? 'layout' : 'layout_guest');
}

function privacy_template(): string
{
    $c = setting('company_name') ?: '[denumirea companiei]';
    return <<<TXT
# Cine prelucrează datele
$c, în calitate de operator, prin aplicația de registratură internă.

# Ce date prelucrăm și de ce
Pentru evidența documentelor primite, emise și interne și a contractelor: numele, adresa și datele de contact ale expeditorilor, destinatarilor și partenerilor, precum și datele cuprinse în documentele înregistrate. Temeiul este obligația legală de a ține evidența documentelor (art. 6 alin. (1) lit. c) GDPR) și, pentru contracte, executarea contractului (art. 6 alin. (1) lit. b)).

Pentru utilizatorii aplicației: numele, adresa de e-mail, rolul, departamentul, momentele autentificării, adresa IP și acțiunile efectuate. Temeiul este interesul legitim de a asigura securitatea și trasabilitatea documentelor (art. 6 alin. (1) lit. f)).

# Cât timp păstrăm datele
Documentele se păstrează conform nomenclatorului arhivistic al companiei; la expirarea termenului, fișierele se elimină pe bază de proces-verbal de selecționare. Contractele se păstrează [N] ani de la încetare. Adresele IP din jurnalul de audit se șterg după [N] luni. Copiile de siguranță se păstrează [N] zile.

# Cine are acces
Doar angajații care au nevoie, conform drepturilor stabilite în aplicație. Datele nu sunt transmise în afara companiei și nu sunt transferate în afara Spațiului Economic European.

# Drepturile dumneavoastră
Aveți dreptul de acces, de rectificare, de ștergere (în limitele obligației legale de arhivare), de restricționare și de opoziție, precum și dreptul de a depune plângere la Autoritatea Națională de Supraveghere a Prelucrării Datelor cu Caracter Personal (www.dataprotection.ro).

# Contact
Pentru orice cerere privind datele personale: [adresa de e-mail sau responsabilul cu protecția datelor].
TXT;
}
