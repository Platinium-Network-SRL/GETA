<?php
declare(strict_types=1);

function page_login_form(): void { if (Auth::user()) redirect('/'); render('login', ['title' => 'Autentificare'], 'layout_guest'); }
function page_profile_sessions(): void
{
    Auth::bumpSession(Auth::id());
    Audit::log('sesiuni.inchise', 'user', Auth::id());
    flash('Celelalte dispozitive au fost deconectate. Pe acesta rămâi autentificat.');
    redirect('/profil');
}

function after_login(?string $back): never
{
    $ok = is_string($back) && preg_match('~^/(?![/\\\\])~', $back) && !str_contains($back, '/login');
    header('Location: ' . ($ok ? $back : url('/')), true, 303);
    exit;
}
function page_login_post(): void
{
    $back = $_SESSION['back'] ?? null;
    try {
        $p = $_POST['password'] ?? '';
        if (!Auth::login(in('username'), is_string($p) ? $p : '', in('remember') === '1')) { $_SESSION['back'] = $back; redirect('/login/cod'); }
    } catch (UserError $e) {
        render('login', ['title' => 'Autentificare', 'error' => $e->getMessage(), 'username' => in('username'), 'remember' => in('remember') === '1'], 'layout_guest');
        return;
    }
    after_login($back);
}
function page_login2fa_form(): void { if (empty($_SESSION['pending2fa'])) redirect('/login'); render('login2fa', ['title' => 'Cod de verificare'], 'layout_guest'); }
function page_login2fa_post(): void
{
    $back = $_SESSION['back'] ?? null;
    try { Auth::login2fa(in('code')); }
    catch (UserError $e) { render('login2fa', ['title' => 'Cod de verificare', 'error' => $e->getMessage()], 'layout_guest'); return; }
    after_login($back);
}
function page_logout_post(): void { Auth::logout(); redirect('/login'); }

function page_profile_page(): void
{
    $u = Auth::user(); $setup = null;
    if (!$u['totp_secret']) {
        $secret = $_SESSION['totp_setup'] ??= Totp::secret();
        $setup = ['secret' => trim(chunk_split($secret, 4, ' ')), 'uri' => Totp::uri($secret, $u['username'])];
    }
    render('profile', ['title' => 'Profilul meu', 'u' => $u, 'setup' => $setup]);
}
function reauth(string $field = 'current'): void
{
    $p = $_POST[$field] ?? '';
    if (!is_string($p) || $p === '' || !Auth::checkPassword(Auth::user(), $p)) {
        Audit::log('parola.confirmare_esuata', 'user', Auth::id());
        $_SESSION['reauth_fails'] = ($_SESSION['reauth_fails'] ?? 0) + 1;
        if ($_SESSION['reauth_fails'] >= 5) { Auth::logout(); redirect('/login'); }
        throw new UserError('Parola actuală nu este corectă.');
    }
    unset($_SESSION['reauth_fails']);
}
function page_profile_password(): void
{
    if (Ldap::isDomainUser(Auth::user())) throw new UserError('Contul tău este de domeniu: parola se schimbă în Windows (Ctrl+Alt+Del › Schimbă parola).');
    reauth();
    $new = is_string($_POST['new'] ?? null) ? $_POST['new'] : '';
    if ($new !== ($_POST['new2'] ?? '')) throw new UserError('Cele două parole noi nu coincid.');
    if ($new === $_POST['current']) throw new UserError('Parola nouă trebuie să fie diferită de cea actuală.');
    Auth::checkPolicy($new, Auth::user()['username']);
    Db::update('users', ['password_hash' => Auth::hash($new), 'must_change_password' => 0], 'id=?', [Auth::id()]);
    Auth::bumpSession(Auth::id());
    Audit::log('parola.schimbata', 'user', Auth::id());
    flash('Parola a fost schimbată. Celelalte sesiuni au fost închise.');
    redirect('/');
}
function page_profile_2fa(): void
{
    reauth();
    if (in('do') === 'off') {
        if (setting('require_2fa') === '1') throw new UserError('Autentificarea în doi pași este obligatorie în această companie.');
        Db::update('users', ['totp_secret' => null], 'id=?', [Auth::id()]);
        Audit::log('2fa.dezactivat', 'user', Auth::id());
        flash('Autentificarea în doi pași a fost dezactivată.');
    } else {
        $secret = $_SESSION['totp_setup'] ?? throw new UserError('Reîncarcă pagina și încearcă din nou.');
        $step = Totp::verify($secret, in('code')) ?? throw new UserError('Codul nu este valid. Verifică ora telefonului.');
        Db::update('users', ['totp_secret' => encrypt_secret($secret), 'totp_last_step' => $step], 'id=?', [Auth::id()]);
        unset($_SESSION['totp_setup']);
        Auth::bumpSession(Auth::id());
        Audit::log('2fa.activat', 'user', Auth::id());
        flash('Autentificarea în doi pași este activă.');
    }
    redirect('/profil');
}
function page_profile_prefs(): void
{
    Db::update('users', ['email_notify' => in('email_notify') === '1' ? 1 : 0], 'id=?', [Auth::id()]);
    flash('Preferințele au fost salvate.');
    redirect('/profil');
}

function page_dashboard(): void
{
    $id = Auth::id(); $today = date('Y-m-d');
    [$w, $a] = Docs::visible();
    $open = "d.status IN ('inregistrat','repartizat','in_lucru')";
    $counts = Db::one("SELECT SUM(d.direction='IN') ins, SUM(d.direction='OUT') outs, SUM(d.direction='INT') ints FROM documents d WHERE d.reg_date>=? AND d.status<>'anulat' AND $w", [$today, ...$a]);
    $mine = Db::all(Docs::SELECT . " WHERE d.assigned_user_id=? AND $open ORDER BY d.due_date IS NULL, d.due_date, d.id LIMIT 12", [$id]);
    $myTotal = (int) Db::val("SELECT COUNT(*) FROM documents d WHERE d.assigned_user_id=? AND $open", [$id]);
    $unassigned = Auth::can('doc.assign') ? (int) Db::val("SELECT COUNT(*) FROM documents d WHERE d.status='inregistrat' AND d.direction='IN' AND $w", $a) : null;
    $late = (int) Db::val("SELECT COUNT(*) FROM documents d WHERE d.due_date<? AND $open AND $w", [$today, ...$a]);
    $recent = Db::all(Docs::SELECT . " WHERE $w ORDER BY d.reg_date DESC, d.id DESC LIMIT 8", $a);
    [$cw, $ca] = Contracts::visible();
    // ale mele, ca responsabil, sau toate, pentru cine le administrează
    $mineC = Contracts::canManage() ? '' : ' AND (c.responsible_id=? OR (c.responsible_id IS NULL AND c.created_by=?))';
    $soonContracts = Db::all(Contracts::SELECT . " WHERE $cw$mineC AND c.status='activ' AND c.end_date IS NOT NULL AND c.end_date>=DATE_SUB(?, INTERVAL 30 DAY)
        AND COALESCE(IF(c.auto_renew=1 AND c.notice_days IS NOT NULL, DATE_SUB(c.end_date, INTERVAL c.notice_days DAY), NULL), c.end_date)<=DATE_ADD(?, INTERVAL c.alert_days DAY)
        AND NOT (c.auto_renew=1 AND c.end_date<?) ORDER BY c.end_date LIMIT 8", [...$ca, ...($mineC ? [$id, $id] : []), $today, $today, $today]);
    render('dashboard', compact('counts', 'mine', 'myTotal', 'unassigned', 'late', 'recent', 'soonContracts') + ['title' => 'Astăzi']);
}

function page_notif_page(): void
{
    render('notifications', ['title' => 'Notificări', 'rows' => Db::all('SELECT * FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 100', [Auth::id()])]);
}
function page_notif_open(string $id): void
{
    $n = Db::one('SELECT * FROM notifications WHERE id=? AND user_id=?', [(int) $id, Auth::id()]) ?? throw new HttpError('Notificarea nu există.', 404);
    Db::q('UPDATE notifications SET read_at=COALESCE(read_at,?) WHERE id=?', [now(), $n['id']]);
    redirect($n['contract_id'] ? "/contracte/{$n['contract_id']}" : "/documente/{$n['document_id']}");
}
function page_notif_read(): void { Db::q('UPDATE notifications SET read_at=? WHERE user_id=? AND read_at IS NULL', [now(), Auth::id()]); redirect('/notificari'); }
