<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header('Cache-Control: private, no-store');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; frame-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
if (str_starts_with((string) cfg('base_url'), 'https://')) header('Strict-Transport-Security: max-age=31536000');

/** [metodă, rută, funcție, drept necesar]; drept: null = orice utilizator autentificat, '' = public */
$routes = [
    ['GET', '/logo', 'logo', ''], ['GET', '/favicon', 'favicon', ''], ['GET', '/apple-touch-icon', 'apple_icon', ''],
    ['GET', '/confidentialitate', 'privacy', ''],
    ['GET', '/ajutor', 'help', null],
    ['GET', '/login', 'login_form', ''], ['POST', '/login', 'login_post', ''],
    ['GET', '/login/cod', 'login2fa_form', ''], ['POST', '/login/cod', 'login2fa_post', ''],
    ['POST', '/logout', 'logout_post', null],
    ['GET', '/profil', 'profile_page', null], ['POST', '/profil/parola', 'profile_password', null],
    ['POST', '/profil/2fa', 'profile_2fa', null], ['POST', '/profil/preferinte', 'profile_prefs', null], ['POST', '/profil/sesiuni', 'profile_sessions', null],
    ['GET', '/', 'dashboard', null],
    ['GET', '/documente', 'doc_list', null], ['GET', '/documente/export', 'doc_export', 'report.export'],
    ['GET', '/documente/nou', 'doc_new', null], ['POST', '/documente/nou', 'doc_create', null],
    ['GET', '/documente/(\d+)', 'doc_view', null],
    ['GET', '/documente/(\d+)/modifica', 'doc_edit', null], ['POST', '/documente/(\d+)/modifica', 'doc_update', null],
    ['GET', '/documente/(\d+)/eticheta', 'doc_label', null],
    ['POST', '/documente/(\d+)/repartizare', 'doc_assign', null], ['POST', '/documente/(\d+)/stare', 'doc_status', null],
    ['POST', '/documente/(\d+)/comentariu', 'doc_comment', null], ['POST', '/documente/(\d+)/fisiere', 'doc_attach', null],
    ['POST', '/documente/(\d+)/legatura', 'doc_link', null], ['POST', '/documente/(\d+)/legatura/sterge', 'doc_unlink', null],
    ['POST', '/documente/(\d+)/cititor/sterge', 'doc_unview', null], ['POST', '/documente/(\d+)/eliminare', 'doc_purge', 'doc.purge'],
    ['GET', '/fisiere/(\d+)', 'file_get', null], ['GET', '/fisiere/(\d+)/previzualizare', 'file_preview', null], ['POST', '/fisiere/(\d+)/sterge', 'file_delete', null], ['POST', '/fisiere/(\d+)/elimina', 'file_erase', 'gdpr.manage'],
    ['POST', '/cautari', 'search_save', null], ['POST', '/cautari/(\d+)/sterge', 'search_delete', null],
    ['GET', '/contracte', 'contract_list', null], ['GET', '/contracte/export', 'contract_export', null],
    ['GET', '/contracte/nou', 'contract_new', null], ['POST', '/contracte/nou', 'contract_create', null],
    ['GET', '/contracte/campuri', 'contract_fields', 'settings.manage'], ['POST', '/contracte/campuri', 'contract_field_save', 'settings.manage'],
    ['GET', '/contracte/(\d+)', 'contract_view', null],
    ['GET', '/contracte/(\d+)/modifica', 'contract_edit', null], ['POST', '/contracte/(\d+)/modifica', 'contract_update', null],
    ['POST', '/contracte/(\d+)/stare', 'contract_status', null], ['POST', '/contracte/(\d+)/eliminare', 'contract_purge', 'doc.purge'], ['POST', '/contracte/(\d+)/fisiere', 'contract_attach', null],
    ['POST', '/contracte/(\d+)/document', 'contract_link', null], ['POST', '/contracte/(\d+)/document/sterge', 'contract_unlink', null],
    ['GET', '/contracte/fisiere/(\d+)', 'contract_file_get', null], ['GET', '/contracte/fisiere/(\d+)/previzualizare', 'contract_file_preview', null], ['POST', '/contracte/fisiere/(\d+)/sterge', 'contract_file_delete', null], ['POST', '/contracte/fisiere/(\d+)/elimina', 'contract_file_erase', 'gdpr.manage'],
    ['GET', '/notificari', 'notif_page', null], ['GET', '/notificari/(\d+)', 'notif_open', null], ['POST', '/notificari/citite', 'notif_read', null],
    ['GET', '/api/corespondenti', 'corr_api', null],
    ['GET', '/corespondenti', 'corr_list', 'nomen.manage'], ['GET', '/corespondenti/(\d+|nou)', 'corr_form', 'nomen.manage'],
    ['POST', '/corespondenti/(\d+|nou)', 'corr_save', 'nomen.manage'], ['POST', '/corespondenti/(\d+)/uneste', 'corr_merge', 'nomen.manage'], ['POST', '/corespondenti/(\d+)/anonimizeaza', 'corr_anonymize', 'gdpr.manage'],
    ['GET', '/rapoarte', 'report_page', 'report.view'], ['GET', '/rapoarte/registru', 'report_register', 'report.view'], ['GET', '/rapoarte/pastrare', 'report_retention', 'report.view'], ['GET', '/rapoarte/persoana', 'report_person', 'gdpr.manage'],
    ['GET', '/admin/utilizatori', 'users_list', 'user.manage'], ['GET', '/admin/utilizatori/(\d+|nou)', 'user_form', 'user.manage'], ['POST', '/admin/utilizatori/(\d+|nou)', 'user_save', 'user.manage'],
    ['POST', '/admin/utilizatori/(\d+)/resetare', 'user_reset', 'user.manage'], ['POST', '/admin/utilizatori/(\d+)/anonimizeaza', 'user_anonymize', 'user.manage'],
    ['GET', '/admin/roluri', 'roles_list', 'user.manage'], ['GET', '/admin/roluri/(\d+|nou)', 'role_form', 'user.manage'], ['POST', '/admin/roluri/(\d+|nou)', 'role_save', 'user.manage'],
    ['GET', '/admin/departamente', 'deps_page', 'user.manage'], ['POST', '/admin/departamente', 'dep_save', 'user.manage'],
    ['GET', '/admin/registre', 'regs_page', 'settings.manage'], ['GET', '/admin/registre/(\d+|nou)', 'reg_form', 'settings.manage'], ['POST', '/admin/registre/(\d+|nou)', 'reg_save', 'settings.manage'],
    ['POST', '/admin/registre/(\d+)/an', 'reg_year', 'settings.manage'],
    ['GET', '/admin/tipuri', 'types_page', 'settings.manage'], ['POST', '/admin/tipuri', 'type_save', 'settings.manage'],
    ['GET', '/admin/setari', 'settings_page', 'settings.manage'], ['POST', '/admin/setari', 'settings_save', 'settings.manage'], ['POST', '/admin/setari/domeniu', 'ldap_save', 'settings.manage'], ['POST', '/admin/setari/domeniu/test', 'ldap_test', 'settings.manage'],
    ['GET', '/admin/audit', 'audit_page', 'audit.view'], ['POST', '/admin/audit/verificare', 'audit_verify', 'audit.view'],
];

$fail = function (int $code, string $msg): void {
    http_response_code($code);
    while (ob_get_level()) ob_end_clean();
    if (Auth::user()) render('error', ['title' => 'Eroare', 'message' => $msg, 'code' => $code]);
    else render('error', ['title' => 'Eroare', 'message' => $msg, 'code' => $code], 'layout_guest');
};

try {
    Auth::startSession();
    foreach (['auth', 'documents', 'contracts', 'admin', 'reports', 'gdpr', 'help'] as $p) require __DIR__ . "/../src/pages/$p.php";
    $path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
    if (base_path() !== '' && str_starts_with($path, base_path())) $path = substr($path, strlen(base_path()));
    $path = $path === '/' || $path === '' ? '/' : rtrim($path, '/');
    $method = $_SERVER['REQUEST_METHOD'] === 'HEAD' ? 'GET' : $_SERVER['REQUEST_METHOD'];

    $known = false;
    foreach ($routes as [$m, $re, $fn, $perm]) {
        if (!preg_match("#^$re$#D", $path, $args)) continue;
        $known = true;
        if ($m !== $method) continue;
        if ($perm !== '') {
            $u = Auth::user();
            if (!$u) {
                if ($method === 'GET') $_SESSION['back'] = $_SERVER['REQUEST_URI'];
                redirect('/login');
            }
            $setup = str_starts_with($path, '/profil') || $path === '/logout';
            if ($u['must_change_password'] && !$setup) { flash('Setează o parolă nouă înainte de a continua.', 'warn'); redirect('/profil'); }
            if (setting('require_2fa') === '1' && !$u['totp_secret'] && !$setup) { flash('Activează autentificarea în doi pași înainte de a continua.', 'warn'); redirect('/profil'); }
            if ($perm !== null) Auth::need($perm);
        }
        if ($method === 'POST') {
            if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) throw new HttpError('Fișierele trimise depășesc limita serverului (' . cfg('max_upload_mb') . ' MB pe fișier).', 413);
            if (!hash_equals(csrf(), in('_csrf'))) throw new HttpError('Formularul a expirat. Întoarce-te, reîncarcă pagina și încearcă din nou.', 419);
        }
        array_shift($args);
        try {
            ("page_$fn")(...$args);
        } catch (UserError $e) {
            // POST-urile care nu își reafișează singure formularul revin la pagina de origine cu mesaj
            if ($method !== 'POST') { $fail(400, $e->getMessage()); exit; }
            flash($e->getMessage(), 'err');
            $ref = parse_url($_SERVER['HTTP_REFERER'] ?? '');
            $self = ($ref['host'] ?? '') . (isset($ref['port']) ? ':' . $ref['port'] : '') === ($_SERVER['HTTP_HOST'] ?? '');
            header('Location: ' . ($self && !empty($ref['path']) ? '/' . ltrim($ref['path'], '/') . (isset($ref['query']) ? '?' . $ref['query'] : '') : url('/')), true, 303);
        }
        exit;
    }
    throw $known ? new HttpError('Metodă nepermisă.', 405) : new HttpError('Pagina nu există.', 404);
} catch (HttpError $e) {
    $fail($e->getCode(), $e->getMessage());
} catch (Throwable $e) {
    $ref = bin2hex(random_bytes(4));
    error_log("[$ref] " . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() . "\n" . $e->getTraceAsString());
    try { $fail(500, "A apărut o eroare internă. Comunică administratorului codul $ref."); } catch (Throwable) { http_response_code(500); echo 'Serviciu indisponibil momentan. Cod: ' . $ref; }
}
