<?php
declare(strict_types=1);

/* ---------- Corespondenți ---------- */
function like(string $s): string { return '%' . addcslashes($s, '%_\\') . '%'; }
/** Textul de căutare al documentelor și contractelor păstrează CUI-ul de la salvare: cel nou se adaugă, ca să le găsească și căutarea după el. */
function corr_tax_searchable(int $corrId, string $tax): void
{
    if (($t = fold($tax)) === '') return;
    foreach (['documents', 'contracts'] as $table) Db::q("UPDATE $table SET search_text=CONCAT(search_text, ?) WHERE correspondent_id=? AND search_text NOT LIKE ?", ["$t ", $corrId, "% $t %"]);
}

function page_corr_api(): void
{
    if (!Auth::can('doc.create_in') && !Auth::can('doc.create_out') && !Auth::can('doc.create_int') && !Auth::can('doc.edit') && !Auth::can('contract.manage') && !Auth::can('nomen.manage')) throw new HttpError('Interzis', 403);
    $q = mb_substr(in('q'), 0, 100);
    header('Content-Type: application/json; charset=utf-8');
    $rows = mb_strlen($q) < 2 ? [] : Db::all('SELECT id, name, tax_id FROM correspondents WHERE active=1 AND (name LIKE ? OR tax_id LIKE ?) ORDER BY name LIKE ? DESC, name LIMIT 10', [like($q), like($q), addcslashes($q, '%_\\') . '%']);
    foreach ($rows as &$r) $r['tax_id'] = Gdpr::maskId($r['tax_id']);
    echo json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
}
function page_corr_list(): void
{
    $q = mb_substr(in('q'), 0, 100); $page = max(1, in_id('p') ?? 1); $per = 50;
    $total = (int) Db::val('SELECT COUNT(*) FROM correspondents WHERE name LIKE ? OR tax_id LIKE ?', [like($q), like($q)]);
    $pages = max(1, (int) ceil($total / $per)); $page = min($page, $pages);
    $rows = Db::all('SELECT c.*, (SELECT COUNT(*) FROM documents d WHERE d.correspondent_id=c.id) docs FROM correspondents c WHERE name LIKE ? OR tax_id LIKE ? ORDER BY active DESC, name LIMIT ' . $per . ' OFFSET ' . ($page - 1) * $per, [like($q), like($q)]);
    render('corr_list', compact('rows', 'q', 'page', 'pages', 'total') + ['title' => 'Corespondenți']);
}
function page_corr_form(string $id): void
{
    $c = $id === 'nou' ? ['id' => null, 'name' => '', 'tax_id' => '', 'kind' => 'companie', 'address' => '', 'email' => '', 'phone' => '', 'notes' => '', 'active' => 1] : (Db::one('SELECT * FROM correspondents WHERE id=?', [(int) $id]) ?? throw new HttpError('Corespondentul nu există.', 404));
    render('corr_form', ['title' => $c['id'] ? $c['name'] : 'Corespondent nou', 'c' => $c]);
}
function page_corr_save(string $id): void
{
    $row = ['name' => in_text('name', 190, 'Denumire', true), 'tax_id' => in_text('tax_id', 20, 'CUI'), 'kind' => in_enum('kind', CORR_KINDS, 'companie'), 'address' => in_text('address', 255, 'Adresă'),
        'email' => in_text('email', 190, 'E-mail'), 'phone' => in_text('phone', 40, 'Telefon'), 'notes' => in_text('notes', 500, 'Observații'), 'active' => in('active') === '1' ? 1 : 0];
    if ($row['email'] !== '' && !filter_var($row['email'], FILTER_VALIDATE_EMAIL)) throw new UserError('Adresa de e-mail nu este validă.');
    $row['tax_id'] = preg_replace('/\s+/', '', $row['tax_id']);
    if ($row['kind'] === 'persoana' && preg_match('/^\d{13}$/', $row['tax_id']) && !Gdpr::isCnp($row['tax_id'])) throw new UserError('CNP-ul nu este valid: verifică cifrele.');
    if ($id !== 'nou' && Db::val('SELECT anonymized_at FROM correspondents WHERE id=?', [(int) $id])) throw new UserError('Corespondentul este anonimizat și nu mai poate fi modificat.');
    if ($id === 'nou') $id = (string) Db::insert('correspondents', $row); else { Db::update('correspondents', $row, 'id=?', [(int) $id]); corr_tax_searchable((int) $id, $row['tax_id']); }
    Audit::log('corespondent.salvat', 'correspondent', (int) $id, ['denumire' => $row['name']]);
    flash('Corespondentul a fost salvat.');
    redirect('/corespondenti');
}
function page_corr_merge(string $id): void
{
    $into = in_id('into') ?? throw new UserError('Alege corespondentul păstrat.');
    if ($into === (int) $id) throw new UserError('Alege alt corespondent.');
    $a = Db::one('SELECT * FROM correspondents WHERE id=?', [(int) $id]); $b = Db::one('SELECT * FROM correspondents WHERE id=?', [$into]);
    if (!$a || !$b) throw new HttpError('Corespondentul nu există.', 404);
    Db::tx(function () use ($a, $b) {
        // numele scris în registru la momentul înregistrării nu se schimbă
        $n = Db::q('UPDATE documents SET correspondent_id=? WHERE correspondent_id=?', [$b['id'], $a['id']])->rowCount();
        $nc = Db::q('UPDATE contracts SET correspondent_id=? WHERE correspondent_id=?', [$b['id'], $a['id']])->rowCount();
        Db::q('DELETE FROM correspondents WHERE id=?', [$a['id']]);
        corr_tax_searchable((int) $b['id'], (string) $b['tax_id']);
        Audit::log('corespondent.unit', 'correspondent', (int) $b['id'], ['din' => $a['name'], 'in' => $b['name'], 'documente' => $n] + ($nc ? ['contracte' => $nc] : []));
    });
    flash("„{$a['name']}” a fost unit cu „{$b['name']}”.");
    redirect('/corespondenti');
}

/* ---------- Utilizatori și roluri ---------- */
function role_perms(int $id): array { return Db::col('SELECT permission FROM role_permissions WHERE role_id=?', [$id]); }
/** Nimeni nu poate acorda sau administra drepturi pe care nu le are el însuși. */
function guard_role(int $roleId): void
{
    if (array_diff(role_perms($roleId), Auth::user()['perms'])) throw new UserError('Rolul include drepturi pe care tu nu le ai, deci nu îl poți acorda sau modifica.');
}
function guard_last_admin(): void
{
    $n = Db::val("SELECT COUNT(DISTINCT u.id) FROM users u JOIN role_permissions a ON a.role_id=u.role_id AND a.permission='user.manage' JOIN role_permissions b ON b.role_id=u.role_id AND b.permission='settings.manage' WHERE u.active=1");
    if (!$n) throw new UserError('Trebuie să rămână cel puțin un administrator activ.');
}
function page_users_list(): void
{
    render('users_list', ['title' => 'Utilizatori', 'rows' => Db::all('SELECT u.*, r.name role_name, d.name dep_name FROM users u JOIN roles r ON r.id=u.role_id LEFT JOIN departments d ON d.id=u.department_id ORDER BY u.active DESC, u.full_name')]);
}
function page_user_form(string $id): void
{
    $u = $id === 'nou' ? ['id' => null, 'username' => '', 'full_name' => '', 'email' => '', 'role_id' => '', 'department_id' => '', 'active' => 1, 'totp_secret' => null, 'last_login_at' => null, 'anonymized_at' => null] : (Db::one('SELECT * FROM users WHERE id=?', [(int) $id]) ?? throw new HttpError('Utilizatorul nu există.', 404));
    $shown = $_SESSION['show_password'] ?? null; unset($_SESSION['show_password']);
    render('user_form', ['title' => $u['id'] ? $u['full_name'] : 'Utilizator nou', 'u' => $u, 'password' => $shown,
        'roles' => Db::pairs('SELECT id, name FROM roles ORDER BY id'), 'deps' => Db::pairs('SELECT id, name FROM departments WHERE active=1 ORDER BY name'),
        'registers' => Db::all('SELECT r.id, r.name, EXISTS(SELECT 1 FROM register_access a WHERE a.register_id=r.id AND a.user_id=?) has FROM registers r WHERE restricted=1 ORDER BY name', [$u['id'] ?? 0])]);
}
function page_user_save(string $id): void
{
    $new = $id === 'nou';
    $old = $new ? null : (Db::one('SELECT * FROM users WHERE id=?', [(int) $id]) ?? throw new HttpError('Utilizatorul nu există.', 404));
    if ($old && $old['anonymized_at']) throw new UserError('Contul este anonimizat și nu mai poate fi modificat.');
    $row = ['full_name' => in_text('full_name', 120, 'Nume complet', true), 'email' => in_text('email', 190, 'E-mail'), 'role_id' => in_id('role_id') ?? throw new UserError('Alege un rol.'), 'department_id' => in_id('department_id'), 'active' => in('active') === '1' ? 1 : 0];
    if ($row['email'] !== '' && !filter_var($row['email'], FILTER_VALIDATE_EMAIL)) throw new UserError('Adresa de e-mail nu este validă.');
    if (!Db::val('SELECT 1 FROM roles WHERE id=?', [$row['role_id']])) throw new UserError('Rolul nu există.');
    if ($old) guard_role((int) $old['role_id']);
    guard_role($row['role_id']);
    $regs = in_ids('registers');
    $id = Db::tx(function () use ($new, $old, $row, $regs) {
        if ($new) {
            if (Ldap::mode() === 'domeniu') throw new UserError('Autentificarea se face doar prin domeniu: conturile se creează automat la prima autentificare, după grupurile din Active Directory.');
            $row['username'] = mb_strtolower(in_text('username', 60, 'Utilizator', true));
            if (!preg_match('/^[a-z0-9][a-z0-9._-]{2,59}$/', $row['username'])) throw new UserError('Numele de utilizator: cel puțin 3 caractere: litere fără diacritice, cifre, punct, cratimă sau liniuță jos.');
            if (Db::val('SELECT 1 FROM users WHERE username=?', [$row['username']])) throw new UserError('Numele de utilizator există deja.');
            $pw = Auth::randomPassword();
            $id = Db::insert('users', $row + ['password_hash' => Auth::hash($pw), 'must_change_password' => 1, 'created_at' => now()]);
            $_SESSION['show_password'] = $pw;
        } else {
            $id = (int) $old['id'];
            Db::update('users', $row, 'id=?', [$id]);
            guard_last_admin();
            if ((int) $old['role_id'] !== $row['role_id'] || ($old['active'] && !$row['active'])) Auth::bumpSession($id);
        }
        if (Auth::can('settings.manage')) {
            Db::q('DELETE FROM register_access WHERE user_id=?', [$id]);
            foreach ($regs as $r) if (Db::val('SELECT 1 FROM registers WHERE id=?', [$r])) Db::insert('register_access', ['register_id' => $r, 'user_id' => $id]);
        }
        Audit::log($new ? 'utilizator.creat' : 'utilizator.modificat', 'user', $id, ['nume' => $row['full_name'], 'rol' => Db::val('SELECT name FROM roles WHERE id=?', [$row['role_id']]), 'activ' => $row['active']] + (Auth::can('settings.manage') ? ['registre' => $regs] : []));
        return $id;
    });
    flash($new ? 'Contul a fost creat.' : 'Utilizatorul a fost salvat.');
    redirect($new ? "/admin/utilizatori/$id" : '/admin/utilizatori');
}
function page_user_reset(string $id): void
{
    $u = Db::one('SELECT * FROM users WHERE id=?', [(int) $id]) ?? throw new HttpError('Utilizatorul nu există.', 404);
    guard_role((int) $u['role_id']);
    if ((int) $id === Auth::id()) throw new UserError('Pentru contul tău folosește pagina de profil.');
    if ($u['anonymized_at']) throw new UserError('Contul este anonimizat.');
    if (in('what') === '2fa') {
        Db::update('users', ['totp_secret' => null, 'totp_last_step' => 0], 'id=?', [$id]);
        Audit::log('2fa.resetat', 'user', (int) $id, ['utilizator' => $u['username']]);
        flash('Autentificarea în doi pași a fost resetată.');
    } else {
        if (Ldap::isDomainUser($u)) throw new UserError('Contul este de domeniu: parola se resetează în Active Directory.');
        $pw = Auth::randomPassword();
        Db::update('users', ['password_hash' => Auth::hash($pw), 'must_change_password' => 1], 'id=?', [$id]);
        Db::q('DELETE FROM login_attempts WHERE username=?', [$u['username']]);
        $_SESSION['show_password'] = $pw;
        Audit::log('parola.resetata', 'user', (int) $id, ['utilizator' => $u['username']]);
        flash('Parola a fost resetată.');
    }
    Auth::bumpSession((int) $id);
    redirect("/admin/utilizatori/$id");
}
function page_roles_list(): void
{
    $rows = Db::all('SELECT r.*, (SELECT COUNT(*) FROM users u WHERE u.role_id=r.id AND u.active=1) users FROM roles r ORDER BY id');
    $perms = [];
    foreach (Db::all('SELECT * FROM role_permissions') as $p) $perms[$p['role_id']][$p['permission']] = true;
    render('roles_list', ['title' => 'Roluri și drepturi', 'rows' => $rows, 'perms' => $perms]);
}
function page_role_form(string $id): void
{
    $r = $id === 'nou' ? ['id' => null, 'name' => '', 'description' => ''] : (Db::one('SELECT * FROM roles WHERE id=?', [(int) $id]) ?? throw new HttpError('Rolul nu există.', 404));
    render('role_form', ['title' => $r['id'] ? $r['name'] : 'Rol nou', 'r' => $r, 'has' => $r['id'] ? role_perms((int) $r['id']) : []]);
}
function page_role_save(string $id): void
{
    $new = $id === 'nou';
    if (!$new && !Db::val('SELECT 1 FROM roles WHERE id=?', [(int) $id])) throw new HttpError('Rolul nu există.', 404);
    if (!$new) guard_role((int) $id);
    if (!$new && in('do') === 'delete') {
        if (Db::val('SELECT 1 FROM users WHERE role_id=? LIMIT 1', [(int) $id])) throw new UserError('Rolul este folosit de utilizatori și nu poate fi șters.');
        $n = Db::val('SELECT name FROM roles WHERE id=?', [(int) $id]);
        Db::q('DELETE FROM roles WHERE id=?', [(int) $id]);
        Audit::log('rol.sters', 'role', (int) $id, ['rol' => $n]);
        flash('Rolul a fost șters.'); redirect('/admin/roluri');
    }
    $row = ['name' => in_text('name', 80, 'Denumire', true), 'description' => in_text('description', 255, 'Descriere')];
    $all = array_merge(...array_map('array_keys', array_values(PERMISSIONS)));
    $want = array_values(array_intersect($all, array_filter((array) ($_POST['perms'] ?? []), 'is_string')));
    if (array_diff($want, Auth::user()['perms'])) throw new UserError('Nu poți acorda drepturi pe care nu le ai.');
    if (Db::val('SELECT 1 FROM roles WHERE name=? AND id<>?', [$row['name'], $new ? 0 : (int) $id])) throw new UserError('Există deja un rol cu acest nume.');
    Db::tx(function () use ($new, $id, $row, $want) {
        $old = $new ? [] : role_perms((int) $id);
        if ($new) $id = Db::insert('roles', $row); else Db::update('roles', $row, 'id=?', [(int) $id]);
        Db::q('DELETE FROM role_permissions WHERE role_id=?', [(int) $id]);
        foreach ($want as $p) Db::insert('role_permissions', ['role_id' => (int) $id, 'permission' => $p]);
        guard_last_admin();
        Audit::log('rol.salvat', 'role', (int) $id, ['rol' => $row['name'], 'adaugate' => array_values(array_diff($want, $old)), 'retrase' => array_values(array_diff($old, $want))]);
    });
    flash('Rolul a fost salvat. Drepturile se aplică imediat.');
    redirect('/admin/roluri');
}
function page_deps_page(): void { render('deps', ['title' => 'Departamente', 'rows' => Db::all('SELECT d.*, (SELECT COUNT(*) FROM users u WHERE u.department_id=d.id AND u.active=1) users FROM departments d ORDER BY active DESC, name')]); }
function page_dep_save(): void
{
    $id = in_id('id');
    $row = ['name' => in_text('name', 120, 'Denumire', true), 'code' => in_text('code', 20, 'Cod'), 'active' => !$id || in('active') === '1' ? 1 : 0];
    if (Db::val('SELECT 1 FROM departments WHERE name=? AND id<>?', [$row['name'], $id ?? 0])) throw new UserError('Departamentul există deja.');
    if ($id) Db::update('departments', $row, 'id=?', [$id]); else $id = Db::insert('departments', $row);
    Audit::log('departament.salvat', 'department', $id, $row);
    flash('Departamentul a fost salvat.');
    redirect('/admin/departamente');
}

/* ---------- Registre, tipuri, setări ---------- */
function page_regs_page(): void
{
    render('regs', ['title' => 'Registre', 'rows' => Db::all('SELECT * FROM registers ORDER BY active DESC, id'),
        'years' => Db::all('SELECT y.*, u.full_name closer FROM register_years y LEFT JOIN users u ON u.id=y.closed_by ORDER BY year DESC')]);
}
function page_reg_form(string $id): void
{
    $r = $id === 'nou' ? ['id' => null, 'name' => '', 'prefix' => '', 'allow_in' => 1, 'allow_out' => 1, 'allow_int' => 1, 'restricted' => 0, 'active' => 1] : (Db::one('SELECT * FROM registers WHERE id=?', [(int) $id]) ?? throw new HttpError('Registrul nu există.', 404));
    render('reg_form', ['title' => $r['id'] ? $r['name'] : 'Registru nou', 'r' => $r,
        'users' => Db::all('SELECT u.id, u.full_name, EXISTS(SELECT 1 FROM register_access a WHERE a.user_id=u.id AND a.register_id=?) has FROM users u WHERE active=1 ORDER BY full_name', [$r['id'] ?? 0]),
        'year' => $r['id'] ? Db::one('SELECT * FROM register_years WHERE register_id=? AND year=?', [$r['id'], (int) date('Y')]) : null]);
}
function page_reg_save(string $id): void
{
    $flag = fn(string $k) => in($k) === '1' ? 1 : 0;
    $row = ['name' => in_text('name', 120, 'Denumire', true), 'prefix' => in_text('prefix', 12, 'Prefix'), 'allow_in' => $flag('allow_in'), 'allow_out' => $flag('allow_out'), 'allow_int' => $flag('allow_int'), 'restricted' => $flag('restricted'), 'active' => $flag('active')];
    if ($row['prefix'] !== '' && !preg_match('/^[\p{L}\p{N}]+$/u', $row['prefix'])) throw new UserError('Prefixul poate conține doar litere și cifre.');
    if (!$row['allow_in'] && !$row['allow_out'] && !$row['allow_int']) throw new UserError('Alege cel puțin un tip de înregistrare.');
    $new = $id === 'nou'; $rid = $new ? 0 : (int) $id;
    if (Db::val('SELECT 1 FROM registers WHERE name=? AND id<>?', [$row['name'], $rid])) throw new UserError('Există deja un registru cu acest nume.');
    if (Db::val('SELECT 1 FROM registers WHERE prefix=? AND id<>?', [$row['prefix'], $rid])) throw new UserError($row['prefix'] === '' ? 'Există deja un registru fără prefix. Alege un prefix, ca numerele să nu se confunde.' : 'Prefixul este folosit de alt registru.');
    Db::tx(function () use ($new, $rid, $row) {
        if ($new) $rid = Db::insert('registers', $row); else Db::update('registers', $row, 'id=?', [$rid]);
        Db::q('DELETE FROM register_access WHERE register_id=?', [$rid]);
        $users = in_ids('users');
        foreach ($users as $u) if (Db::val('SELECT 1 FROM users WHERE id=?', [$u])) Db::insert('register_access', ['register_id' => $rid, 'user_id' => $u]);
        Audit::log('registru.salvat', 'register', $rid, $row + ['utilizatori' => $users]);
    });
    flash('Registrul a fost salvat.');
    redirect('/admin/registre');
}
function page_reg_year(string $id): void
{
    $rid = (int) $id; $year = in_id('year') ?? 0; $do = in('do');
    if (!Db::val('SELECT 1 FROM registers WHERE id=?', [$rid]) || $year < 2000 || $year > (int) date('Y')) throw new UserError('An sau registru invalid.');
    Db::tx(function () use ($rid, $year, $do) {
        Db::q('INSERT IGNORE INTO register_years (register_id, year) VALUES (?,?)', [$rid, $year]);
        $y = Db::one('SELECT * FROM register_years WHERE register_id=? AND year=? FOR UPDATE', [$rid, $year]);
        if ($do === 'close' && !$y['closed_at']) {
            Db::q('UPDATE register_years SET closed_at=?, closed_by=? WHERE register_id=? AND year=?', [now(), Auth::id(), $rid, $year]);
            Audit::log('registru.inchis', 'register', $rid, ['an' => $year, 'ultimul numar' => (int) $y['last_number']]);
            flash("Registrul pentru anul $year a fost închis la numărul {$y['last_number']}.");
        } elseif ($do === 'open' && $y['closed_at']) {
            Db::q('UPDATE register_years SET closed_at=NULL, closed_by=NULL WHERE register_id=? AND year=?', [$rid, $year]);
            Audit::log('registru.redeschis', 'register', $rid, ['an' => $year]);
            flash("Registrul pentru anul $year a fost redeschis.");
        } elseif ($do === 'next') {
            $n = in_id('next') ?? throw new UserError('Introdu următorul număr.');
            if ($y['closed_at']) throw new UserError('Registrul este închis.');
            if ($n <= (int) $y['last_number']) throw new UserError('Următorul număr trebuie să fie mai mare decât ' . $y['last_number'] . '.');
            Db::q('UPDATE register_years SET last_number=? WHERE register_id=? AND year=?', [$n - 1, $rid, $year]);
            Audit::log('registru.numar_setat', 'register', $rid, ['an' => $year, 'de la' => (int) $y['last_number'] + 1, 'la' => $n]);
            flash("Următoarea înregistrare va primi numărul $n.");
        }
    });
    redirect('/admin/registre');
}
function page_types_page(): void { render('types', ['title' => 'Tipuri de documente', 'rows' => Db::all('SELECT t.*, (SELECT COUNT(*) FROM documents d WHERE d.doc_type_id=t.id) docs FROM doc_types t ORDER BY active DESC, name')]); }
function page_type_save(): void
{
    $id = in_id('id');
    $row = ['name' => in_text('name', 120, 'Denumire', true), 'due_days' => in_id('due_days'), 'retention_years' => in_id('retention_years'), 'active' => !$id || in('active') === '1' ? 1 : 0];
    if ($row['due_days'] > 3650 || $row['retention_years'] > 200) throw new UserError('Valoarea termenului este prea mare.');
    if (Db::val('SELECT 1 FROM doc_types WHERE name=? AND id<>?', [$row['name'], $id ?? 0])) throw new UserError('Tipul există deja.');
    if ($id) Db::update('doc_types', $row, 'id=?', [$id]); else $id = Db::insert('doc_types', $row);
    Audit::log('tip.salvat', 'doc_type', $id, $row);
    flash('Tipul de document a fost salvat. Termenele se aplică înregistrărilor noi.');
    redirect('/admin/tipuri');
}
function page_logo(): void { Files::sendLogo(setting('logo')); }
function page_favicon(): void { Files::sendIcon(setting('logo'), 'favicon'); }
function page_apple_icon(): void { Files::sendIcon(setting('logo'), 'apple'); }
function page_settings_page(): void { $test = $_SESSION['ldap_test'] ?? null; unset($_SESSION['ldap_test']); render('settings', ['ldap_test' => $test, 'roles' => Db::pairs('SELECT id, name FROM roles ORDER BY id'), 'deps' => Db::pairs('SELECT id, name FROM departments WHERE active=1 ORDER BY name'), 'title' => 'Setări', 'pending' => (int) Db::val("SELECT COUNT(*) FROM attachments WHERE index_status='pending' AND deleted_at IS NULL"), 'errors' => (int) Db::val("SELECT COUNT(*) FROM attachments WHERE index_status='error' AND deleted_at IS NULL"), 'heartbeat' => setting('worker_last_run')]); }
function page_settings_save(): void
{
    $new = ['company_name' => in_text('company_name', 150, 'Denumirea companiei', true), 'company_details' => in_text('company_details', 300, 'Date de identificare'), 'require_2fa' => in('require_2fa') === '1' ? '1' : '0', 'geta_mode' => in('geta_mode') === '1' ? '1' : '0',
        'log_all_views' => in('log_all_views') === '1' ? '1' : '0', 'due_warning_days' => (string) min(60, in_id('due_warning_days') ?? 0), 'session_minutes' => (string) min(720, max(5, in_id('session_minutes') ?? 60)), 'remember_days' => (string) min(Auth::REMEMBER_MAX_DAYS, in_id('remember_days') ?? 0), 'contract_alert_days' => (string) min(365, max(1, in_id('contract_alert_days') ?? 30)),
        'audit_ip_months' => (string) min(120, max(1, in_id('audit_ip_months') ?? 12)), 'notif_keep_months' => (string) min(60, max(1, in_id('notif_keep_months') ?? 6)),
        'contract_retention_years' => (string) min(100, max(1, in_id('contract_retention_years') ?? 10)), 'privacy_text' => trim(str_replace("\r\n", "\n", in_text('privacy_text', 20000, 'Informarea privind datele personale')))];
    // modelul nemodificat nu se publică
    if ($new['privacy_text'] === trim(privacy_template())) $new['privacy_text'] = '';
    // logo-ul se validează primul: un fișier respins nu lasă setările salvate pe jumătate
    $logo = Files::uploaded('logo');
    if (count($logo) > 1) throw new UserError('Încarcă un singur fișier pentru logo.');
    if ($logo) $new['logo'] = Files::saveLogo($logo[0]);
    elseif (in('logo_delete') === '1' && setting('logo') !== '') { Files::deleteLogo(); $new['logo'] = ''; }
    $diff = [];
    foreach ($new as $k => $v) if (setting($k) !== $v) { $diff[$k] = [setting($k), $v]; Db::q('INSERT INTO settings (name,value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [$k, $v]); }
    if ($diff) Audit::log('setari.modificate', '', null, $diff);
    flash('Setările au fost salvate.');
    redirect('/admin/setari');
}

/* ---------- Autentificare prin domeniu (Active Directory) ---------- */
function page_ldap_save(): void
{
    $hosts = trim(preg_replace('/[\s,;]+/', ' ', in_text('ldap_host', 300, 'Domain controller')));
    foreach ($hosts === '' ? [] : explode(' ', $hosts) as $h) if (!preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/i', $h)) throw new UserError("Domain controller invalid: $h. Scrie numele complet, de exemplu dc1.firma.local.");
    $domain = mb_strtolower(in_text('ldap_domain', 120, 'Domeniu'));
    if ($domain !== '' && !preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $domain)) throw new UserError('Domeniul trebuie scris complet, de exemplu firma.local.');
    $base = in_text('ldap_base_dn', 300, 'Baza de căutare');
    if ($base !== '' && !preg_match('/^(\s*[a-z]+=[^,]+,?)+$/i', $base)) throw new UserError('Baza de căutare nu are forma OU=...,DC=...,DC=...');
    $ca = trim(str_replace("\r", '', is_string($_POST['ldap_ca'] ?? null) ? $_POST['ldap_ca'] : ''));
    if ($ca !== '' && (strlen($ca) > 20000 || !str_contains($ca, '-----BEGIN CERTIFICATE-----') || !@openssl_x509_read($ca))) throw new UserError('Certificatul CA nu este valid: lipește conținutul fișierului .pem (Base-64), inclusiv liniile BEGIN/END.');
    $map = [];
    $g = (array) ($_POST['map_group'] ?? []); $r = (array) ($_POST['map_role'] ?? []); $dp = (array) ($_POST['map_dep'] ?? []);
    foreach ($g as $i => $name) {
        $name = trim(is_string($name) ? $name : '');
        if ($name === '') continue;
        $role = (int) ($r[$i] ?? 0); $dep = (int) ($dp[$i] ?? 0);
        if (!Db::val('SELECT 1 FROM roles WHERE id=?', [$role])) throw new UserError("Alege rolul pentru grupul „{$name}”.");
        $map[] = ['group' => mb_substr($name, 0, 300), 'role_id' => $role, 'department_id' => $dep && Db::val('SELECT 1 FROM departments WHERE id=?', [$dep]) ? $dep : null];
    }
    $mode = in('auth_mode');
    if (!isset(Ldap::MODES[$mode])) $mode = 'local';
    if ($mode !== 'local' && !function_exists('ldap_connect')) throw new UserError('Extensia PHP ldap nu este instalată pe server (pachetul php-ldap).');
    if ($mode !== 'local' && ($hosts === '' || $domain === '')) throw new UserError('Completează domain controller-ul și domeniul înainte de a activa autentificarea prin domeniu.');
    if ($mode !== 'local' && !$map) throw new UserError('Adaugă cel puțin un grup AD cu rolul lui: fără grupuri nimeni din domeniu nu poate intra.');
    // fără blocare: „doar domeniu” se activează dintr-un cont de domeniu care administrează setările
    if ($mode === 'domeniu' && setting('auth_mode') !== 'domeniu' && !Ldap::isDomainUser(Auth::user()))
        throw new UserError('Pentru „Doar conturi de domeniu”, activează întâi „Conturi locale și de domeniu”, autentifică-te cu contul tău de Windows (dintr-un grup cu rol de administrator) și abia apoi schimbă modul.');
    $new = ['auth_mode' => $mode, 'ldap_host' => $hosts, 'ldap_domain' => $domain, 'ldap_base_dn' => $base, 'ldap_security' => in('ldap_security') === 'starttls' ? 'starttls' : 'ldaps', 'ldap_ca' => $ca, 'ldap_map' => json_encode($map, JSON_UNESCAPED_UNICODE)];
    $diff = [];
    foreach ($new as $k => $v) if (setting($k) !== $v) { $diff[$k] = $k === 'ldap_ca' ? ['…', $v === '' ? '' : 'certificat nou'] : [setting($k), $v]; Db::q('INSERT INTO settings (name,value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [$k, $v]); }
    if ($diff) Audit::log('setari.modificate', '', null, $diff);
    flash('Setările de autentificare au fost salvate.' . ($mode === 'domeniu' ? ' Conturile locale nu mai pot intra.' : ''));
    redirect('/admin/setari#domeniu');
}
function page_ldap_test(): void
{
    $user = in_text('test_user', 120, 'Utilizator', true);
    $p = is_string($_POST['test_password'] ?? null) ? $_POST['test_password'] : '';
    if (!Ldap::configured()) throw new UserError('Completează și salvează întâi domain controller-ul și domeniul.');
    try {
        $info = Ldap::authenticate($user, $p);
        $rule = $info ? Ldap::match($info['groups']) : null;
        $res = $info ? ['ok' => true, 'name' => $info['name'], 'username' => $info['username'], 'email' => $info['email'], 'groups' => array_values(array_filter($info['groups'], fn($x) => !str_contains($x, '='))),
            'role' => $rule ? (string) Db::val('SELECT name FROM roles WHERE id=?', [$rule['role_id']]) : null]
            : ['ok' => false, 'error' => 'Conectarea la domain controller a reușit, dar utilizatorul sau parola sunt greșite (ori contul este blocat sau dezactivat în AD).'];
    } catch (RuntimeException $e) { $res = ['ok' => false, 'error' => $e->getMessage()]; }
    Audit::log('domeniu.test', '', null, ['utilizator' => Ldap::normalize($user), 'rezultat' => $res['ok'] ? 'reușit' : 'eșuat']);
    $_SESSION['ldap_test'] = $res;
    redirect('/admin/setari#domeniu');
}

/* ---------- Audit ---------- */
function page_audit_page(): void
{
    $w = '1=1'; $a = [];
    if (in('q') !== '') { $w .= ' AND (l.username LIKE ? OR l.action LIKE ? OR l.details LIKE ? OR l.ip LIKE ?)'; array_push($a, ...array_fill(0, 4, like(mb_substr(in('q'), 0, 100)))); }
    if ($v = in_date('from')) { $w .= ' AND l.at>=?'; $a[] = $v; }
    if ($v = in_date('to')) { $w .= ' AND l.at<?'; $a[] = date('Y-m-d', strtotime("$v +1 day")); }
    $per = 60; $total = (int) Db::val("SELECT COUNT(*) FROM audit_log l WHERE $w", $a);
    $pages = max(1, (int) ceil($total / $per)); $page = min(max(1, in_id('p') ?? 1), $pages);
    render('audit', ['title' => 'Jurnal de audit', 'rows' => Db::all("SELECT l.*, IF(l.entity='document', (SELECT CONCAT(d.number,'/',d.year) FROM documents d WHERE d.id=l.entity_id), NULL) doc FROM audit_log l WHERE $w ORDER BY l.id DESC LIMIT $per OFFSET " . ($page - 1) * $per, $a), 'page' => $page, 'pages' => $pages, 'total' => $total]);
}
function page_audit_verify(): void { $r = Audit::verify(); flash($r['message'], $r['ok'] ? 'ok' : 'err'); redirect('/admin/audit'); }
