<?php
declare(strict_types=1);

final class Docs
{
    public const SELECT = "SELECT d.*, r.name register_name, r.prefix, r.restricted, t.name type_name, dep.name department_name,
        au.full_name assigned_name, cu.full_name creator_name,
        (SELECT COUNT(*) FROM attachments a WHERE a.document_id=d.id AND a.deleted_at IS NULL) files
        FROM documents d JOIN registers r ON r.id=d.register_id
        LEFT JOIN doc_types t ON t.id=d.doc_type_id LEFT JOIN departments dep ON dep.id=d.department_id
        LEFT JOIN users au ON au.id=d.assigned_user_id JOIN users cu ON cu.id=d.created_by";

    private const LABELS = ['handled_date' => 'data primirii/expedierii', 'doc_type_id' => 'tip', 'correspondent_name' => 'corespondent', 'ext_number' => 'nr. extern',
        'ext_date' => 'data externă', 'subject' => 'obiect', 'description' => 'descriere', 'keywords' => 'cuvinte cheie', 'channel' => 'canal', 'tracking_no' => 'AWB',
        'pages' => 'pagini', 'annexes' => 'anexe', 'confidentiality' => 'confidențialitate', 'due_date' => 'termen', 'dossier' => 'dosar', 'location' => 'locul originalului', 'retention_until' => 'păstrare până la'];

    /**
     * Regula unică de vizibilitate, folosită de TOATE interogările pe documente.
     * Acces direct: creator, responsabil, „pentru informare”. Altfel: rolul + confidențialitatea + registrul restricționat.
     * @return array{0:string,1:array}
     */
    public static function visible(?array $u = null, string $d = 'd'): array
    {
        $u ??= Auth::user();
        $id = (int) $u['id'];
        $direct = "$d.created_by=? OR $d.assigned_user_id=? OR EXISTS(SELECT 1 FROM document_viewers v WHERE v.document_id=$d.id AND v.user_id=?)";
        $args = [$id, $id, $id];
        $p = $u['perms'];
        if (in_array('doc.view_all', $p, true)) $scope = '1=1';
        elseif (in_array('doc.view_dept', $p, true) && $u['department_id']) { $scope = "$d.department_id=?"; $args[] = (int) $u['department_id']; }
        else return ["($direct)", $args];
        $conf = in_array('doc.confidential', $p, true) ? '' : " AND $d.confidentiality='normal'";
        $args[] = $id;
        return ["($direct OR ($scope$conf AND NOT EXISTS(SELECT 1 FROM registers rr WHERE rr.id=$d.register_id AND rr.restricted=1
            AND NOT EXISTS(SELECT 1 FROM register_access ra WHERE ra.register_id=rr.id AND ra.user_id=?))))", $args];
    }

    public static function find(int $id, ?array $user = null): ?array
    {
        [$w, $a] = self::visible($user);
        return Db::one(self::SELECT . " WHERE d.id=? AND $w", [$id, ...$a]);
    }

    /** 404 și pentru documentele fără drept de acces: existența lor nu este dezvăluită. */
    public static function get(int $id): array
    {
        return self::find($id) ?? throw new HttpError('Documentul nu există sau nu ai acces la el.', 404);
    }

    public static function yearClosed(array $d): bool
    {
        return (bool) Db::val('SELECT closed_at IS NOT NULL FROM register_years WHERE register_id=? AND year=?', [$d['register_id'], $d['year']]);
    }

    public static function canEdit(array $d): bool
    {
        if (in_array($d['status'], ['clasat', 'anulat'], true) || self::yearClosed($d)) return false;
        return Auth::can('doc.edit') || (int) $d['created_by'] === Auth::id();
    }
    /** Responsabilul își lucrează documentul chiar dacă anul registrului s-a închis. */
    public static function canWork(array $d): bool
    {
        return !in_array($d['status'], ['clasat', 'anulat'], true)
            && ((int) $d['assigned_user_id'] === Auth::id() || (int) $d['created_by'] === Auth::id() || Auth::can('doc.edit') || Auth::can('doc.assign'));
    }
    public static function canComment(array $d): bool
    {
        return self::canWork($d) || (!in_array($d['status'], ['clasat', 'anulat'], true) && Db::val('SELECT 1 FROM document_viewers WHERE document_id=? AND user_id=?', [$d['id'], Auth::id()]));
    }
    public static function canAssign(array $d): bool { return Auth::can('doc.assign') && !in_array($d['status'], ['clasat', 'anulat'], true); }

    /** Registrele în care utilizatorul poate înregistra direcția dată. */
    public static function registersFor(string $dir): array
    {
        $col = ['IN' => 'allow_in', 'OUT' => 'allow_out', 'INT' => 'allow_int'][$dir];
        return Db::pairs("SELECT id, name FROM registers r WHERE active=1 AND $col=1 AND (restricted=0 OR EXISTS(SELECT 1 FROM register_access a WHERE a.register_id=r.id AND a.user_id=?)) ORDER BY id", [Auth::id()]);
    }

    /** Registrele pe care utilizatorul le poate consulta. */
    public static function registersVisible(): array
    {
        return Db::pairs('SELECT id, name FROM registers r WHERE restricted=0 OR EXISTS(SELECT 1 FROM register_access a WHERE a.register_id=r.id AND a.user_id=?) ORDER BY id', [Auth::id()]);
    }

    /** Citește și validează câmpurile editabile din formular. */
    public static function fromInput(string $dir): array
    {
        $int = $dir === 'INT';
        $num = function (string $k, string $label): ?int {
            $v = in($k);
            if ($v === '') return null;
            if (!ctype_digit($v) || strlen($v) > 5 || (int) $v > 60000) throw new UserError("$label: introdu un număr întreg.");
            return (int) $v;
        };
        $row = [
            'handled_date' => in_date('handled_date', 'Data primirii / expedierii'),
            'doc_type_id' => in_id('doc_type_id'),
            'correspondent_id' => in_id('correspondent_id'),
            'correspondent_name' => in_text('correspondent_name', 190, $dir === 'IN' ? 'Expeditor' : ($int ? 'Emitent / destinatar intern' : 'Destinatar'), !$int),
            'ext_number' => in_text('ext_number', 60, 'Număr document'),
            'ext_date' => in_date('ext_date', 'Data documentului'),
            'subject' => in_text('subject', 500, 'Obiect', true),
            'description' => in_text('description', 10000, 'Descriere'),
            'keywords' => trim(preg_replace('/\s*[,;]\s*/u', ', ', in_text('keywords', 500, 'Cuvinte cheie')), ', '),
            'channel' => in_enum('channel', CHANNELS, ''),
            'tracking_no' => in_text('tracking_no', 80, 'AWB / nr. recomandată'),
            'pages' => $num('pages', 'Pagini'), 'annexes' => $num('annexes', 'Anexe'),
            'confidentiality' => in_enum('confidentiality', CONFIDENTIALITY, 'normal'),
            'due_date' => in_date('due_date', 'Termen'),
            'dossier' => in_text('dossier', 120, 'Dosar'),
            'location' => in_text('location', 120, 'Locul originalului'),
        ];
        if ($row['doc_type_id'] && !Db::val('SELECT 1 FROM doc_types WHERE id=?', [$row['doc_type_id']])) throw new UserError('Tipul de document nu există.');
        return $row;
    }

    /** Leagă numele de nomenclator; corespondenții noi se adaugă automat. */
    private static function resolveCorrespondent(array &$row): void
    {
        $name = $row['correspondent_name'];
        if ($name === '') { $row['correspondent_id'] = null; return; }
        $c = $row['correspondent_id'] ? Db::one('SELECT id, name FROM correspondents WHERE id=?', [$row['correspondent_id']]) : null;
        if (!$c || $c['name'] !== $name) $c = Db::one('SELECT id, name FROM correspondents WHERE name=? ORDER BY active DESC, id LIMIT 1', [$name]);
        $row['correspondent_id'] = $c ? (int) $c['id'] : Db::insert('correspondents', ['name' => $name]);
    }

    private static function searchText(array $d): string
    {
        $tax = $d['correspondent_id'] ? (string) Db::val('SELECT tax_id FROM correspondents WHERE id=?', [$d['correspondent_id']]) : '';
        return ' ' . fold(implode(' | ', [$d['number'] . '/' . $d['year'], $d['ext_number'], $d['subject'], $d['keywords'], $d['correspondent_name'], $tax,
            $d['description'], $d['tracking_no'], $d['dossier'], $d['location']])) . ' ';
    }

    private static function retention(?int $typeId, string $regDate): ?string
    {
        $y = $typeId ? Db::val('SELECT retention_years FROM doc_types WHERE id=?', [$typeId]) : null;
        // termenul curge de la 1 ianuarie al anului următor creării
        return $y ? ((int) substr($regDate, 0, 4) + (int) $y) . '-12-31' : null;
    }

    public static function create(string $dir, int $registerId, array $row, array $files = [], ?int $relatedId = null): int
    {
        Auth::need(['IN' => 'doc.create_in', 'OUT' => 'doc.create_out', 'INT' => 'doc.create_int'][$dir]);
        if (!isset(self::registersFor($dir)[$registerId])) throw new UserError('Alege un registru în care ai drept de înregistrare.');
        $related = $relatedId ? self::get($relatedId) : null;
        $stored = Files::store($files); // verificarea și scanarea fișierelor se fac înainte de blocarea numărului
        try {
            return Db::tx(function () use ($dir, $registerId, $row, $stored, $related) {
                $now = now(); $year = (int) substr($now, 0, 4);
                // Blocarea rândului serializează alocarea: fără dubluri și, la eroare, fără goluri
                Db::q('INSERT IGNORE INTO register_years (register_id, year) VALUES (?,?)', [$registerId, $year]);
                $ry = Db::one('SELECT last_number, closed_at FROM register_years WHERE register_id=? AND year=? FOR UPDATE', [$registerId, $year]);
                if ($ry['closed_at']) throw new UserError("Registrul pentru anul $year este închis.");
                self::resolveCorrespondent($row); // după blocare, ca înregistrările simultane să nu dubleze un corespondent nou
                $num = (int) $ry['last_number'] + 1;
                Db::q('UPDATE register_years SET last_number=? WHERE register_id=? AND year=?', [$num, $registerId, $year]);
                if (!$row['due_date'] && $dir === 'IN' && $row['doc_type_id'] && ($days = Db::val('SELECT due_days FROM doc_types WHERE id=?', [$row['doc_type_id']]))) {
                    $row['due_date'] = date('Y-m-d', strtotime("+$days days"));
                }
                $full = $row + ['register_id' => $registerId, 'year' => $year, 'number' => $num, 'direction' => $dir, 'reg_date' => $now,
                    'resolution' => '', 'retention_until' => self::retention($row['doc_type_id'], $now),
                    'created_by' => Auth::id(), 'created_at' => $now, 'updated_at' => $now];
                $full['search_text'] = self::searchText($full);
                $id = Db::insert('documents', $full);
                Files::attach($id, $stored);
                if ($related) {
                    $kind = $dir === 'OUT' && $related['direction'] === 'IN' ? 'raspuns' : 'conex';
                    Db::insert('document_links', ['document_id' => $id, 'related_id' => $related['id'], 'kind' => $kind]);
                    Audit::log('document.legat', 'document', (int) $related['id'], ['cu' => "$num/$year"]);
                }
                Audit::log('document.inregistrat', 'document', $id, ['numar' => "$num/$year", 'directie' => DIRECTIONS[$dir]] + ($stored ? ['fisiere' => count($stored)] : []));
                return $id;
            });
        } catch (Throwable $e) {
            Files::discard($stored);
            throw $e;
        }
    }

    public static function edit(array $d, array $row, int $version): void
    {
        if (!self::canEdit($d)) throw new HttpError('Documentul nu mai poate fi modificat.', 403);
        Db::tx(function () use ($d, $row, $version) {
            $cur = Db::one('SELECT * FROM documents WHERE id=? FOR UPDATE', [$d['id']]);
            if ((int) $cur['version'] !== $version) throw new UserError('Documentul a fost modificat între timp de altcineva. Reîncarcă pagina și reia modificarea.');
            if (in_array($cur['status'], ['clasat', 'anulat'], true)) throw new UserError('Documentul nu mai poate fi modificat.');
            self::resolveCorrespondent($row);
            if ((int) $cur['doc_type_id'] !== (int) $row['doc_type_id']) $row['retention_until'] = self::retention($row['doc_type_id'], $cur['reg_date']);
            $secret = $cur['confidentiality'] === 'confidential' || $row['confidentiality'] === 'confidential';
            $diff = [];
            foreach ($row as $k => $v) {
                if (!isset(self::LABELS[$k]) || (string) $cur[$k] === (string) $v) continue;
                $txt = fn($x) => $k === 'doc_type_id' ? (string) ($x ? Db::val('SELECT name FROM doc_types WHERE id=?', [$x]) : '') : mb_strimwidth((string) $x, 0, 200, '…');
                // valorile documentelor confidențiale nu ajung în jurnal
                $diff[self::LABELS[$k]] = $secret ? 'modificat' : [$txt($cur[$k]), $txt($v)];
            }
            if (!$diff) return;
            $row['search_text'] = self::searchText($row + $cur);
            Db::update('documents', $row + ['version' => $version + 1, 'updated_at' => now()], 'id=?', [$d['id']]);
            Audit::log('document.modificat', 'document', (int) $d['id'], $diff);
        });
    }

    public static function assign(array $d, ?int $dep, ?int $user, string $note, ?string $due, array $viewers): void
    {
        if (!self::canAssign($d)) throw new HttpError('Nu poți repartiza acest document.', 403);
        if (!$dep && !$user) throw new UserError('Alege un departament sau o persoană.');
        $target = $user ? Db::one('SELECT id, full_name, department_id FROM users WHERE id=? AND active=1', [$user]) : null;
        if ($user && !$target) throw new UserError('Persoana aleasă nu are cont activ.');
        $dep ??= $target['department_id'] ? (int) $target['department_id'] : null;
        if ($dep && !Db::val('SELECT 1 FROM departments WHERE id=? AND active=1', [$dep])) throw new UserError('Departamentul nu există.');
        Db::tx(function () use ($d, $dep, $user, $target, $note, $due, $viewers) {
            Db::q('SELECT id FROM documents WHERE id=? FOR UPDATE', [$d['id']]);
            Db::insert('assignments', ['document_id' => $d['id'], 'from_user_id' => Auth::id(), 'department_id' => $dep, 'user_id' => $user, 'note' => $note, 'due_date' => $due, 'created_at' => now()]);
            Db::q("UPDATE documents SET department_id=?, assigned_user_id=?, due_date=COALESCE(?, due_date), status='repartizat', completed_at=NULL, version=version+1, updated_at=? WHERE id=?",
                [$dep, $user, $due, now(), $d['id']]);
            $names = [];
            foreach ($viewers as $v) {
                $n = $v === $user ? null : Db::val('SELECT full_name FROM users WHERE id=? AND active=1', [$v]);
                if (!$n) continue;
                if (Db::q('INSERT IGNORE INTO document_viewers (document_id, user_id) VALUES (?,?)', [$d['id'], $v])->rowCount()) Notify::user($v, $d, 'Ai primit pentru informare');
                $names[] = $n;
            }
            $depName = $dep ? (string) Db::val('SELECT name FROM departments WHERE id=?', [$dep]) : '';
            Audit::log('document.repartizat', 'document', (int) $d['id'], array_filter(['către' => $target['full_name'] ?? null, 'departament' => $depName, 'termen' => d($due), 'pentru informare' => implode(', ', $names)]));
            if ($user) Notify::user($user, $d, 'Ți-a fost repartizat');
            else foreach (Db::all("SELECT DISTINCT u.id FROM users u JOIN role_permissions p ON p.role_id=u.role_id AND p.permission='doc.assign' JOIN role_permissions p2 ON p2.role_id=u.role_id AND p2.permission='doc.view_dept' WHERE u.active=1 AND u.department_id=?", [$dep]) as $h) {
                if (self::findFor((int) $d['id'], (int) $h['id'])) Notify::user((int) $h['id'], $d, 'A fost repartizat departamentului tău');
            }
        });
    }

    private static function findFor(int $docId, int $userId): bool
    {
        $u = Db::one('SELECT id, department_id, role_id FROM users WHERE id=?', [$userId]);
        $u['perms'] = Db::col('SELECT permission FROM role_permissions WHERE role_id=?', [$u['role_id']]);
        return self::find($docId, $u) !== null;
    }

    public static function removeViewer(array $d, int $userId): void
    {
        if (!self::canAssign($d)) throw new HttpError('Nu poți modifica lista persoanelor informate.', 403);
        if (Db::q('DELETE FROM document_viewers WHERE document_id=? AND user_id=?', [$d['id'], $userId])->rowCount()) {
            Audit::log('document.acces_retras', 'document', (int) $d['id'], ['utilizator' => Db::val('SELECT full_name FROM users WHERE id=?', [$userId])]);
        }
    }

    /** Tranzițiile de stare permise. */
    public static function transition(array $d, string $to, string $text = '', string $dossier = ''): void
    {
        $id = (int) $d['id'];
        Db::tx(function () use ($d, $to, $text, $dossier, $id) {
            $cur = Db::one('SELECT status, version FROM documents WHERE id=? FOR UPDATE', [$id]);
            $from = $cur['status'];
            $set = ['status' => $to];
            $log = [];
            switch ($to) {
                case 'in_lucru':
                    if ($from === 'finalizat' || $from === 'clasat') {
                        $ok = $from === 'clasat' ? Auth::can('doc.archive') : (self::canWork($d) || Auth::can('doc.archive'));
                        $set['completed_at'] = null; $action = 'document.redeschis';
                    } else { $ok = in_array($from, ['inregistrat', 'repartizat'], true) && self::canWork($d); $action = 'document.in_lucru'; }
                    break;
                case 'finalizat':
                    $ok = in_array($from, OPEN_STATUSES, true) && self::canWork($d);
                    $set += ['completed_at' => now(), 'resolution' => $text]; $action = 'document.finalizat';
                    break;
                case 'clasat':
                    $ok = $from !== 'clasat' && $from !== 'anulat' && Auth::can('doc.archive');
                    if ($dossier !== '') { $set['dossier'] = $dossier; $set['search_text'] = self::searchText(['dossier' => $dossier] + Db::one('SELECT * FROM documents WHERE id=?', [$id])); }
                    if (!$d['completed_at']) $set['completed_at'] = now();
                    $log = array_filter(['dosar' => $dossier]); $action = 'document.clasat';
                    break;
                case 'anulat':
                    $ok = !in_array($from, ['anulat', 'clasat'], true) && Auth::can('doc.cancel') && !self::yearClosed($d);
                    if ($ok && mb_strlen($text) < 5) throw new UserError('Motivul anulării este obligatoriu.');
                    $set += ['cancel_reason' => $text]; $log = $d['confidentiality'] === 'normal' ? ['motiv' => $text] : []; $action = 'document.anulat';
                    break;
                default: $ok = false; $action = '';
            }
            if (!$ok) throw new UserError('Operațiunea nu este permisă în starea actuală a documentului.');
            Db::update('documents', $set + ['version' => $cur['version'] + 1, 'updated_at' => now()], 'id=?', [$id]);
            Audit::log($action, 'document', $id, $log);
            if ($to === 'finalizat' && (int) $d['created_by'] !== Auth::id()) Notify::user((int) $d['created_by'], $d, 'A fost finalizat');
        });
    }

    public static function link(array $d, string $ref, string $kind): void
    {
        if (!self::canWork($d)) throw new HttpError('Nu poți lega acest document.', 403);
        if (!preg_match('~^(?:(.{1,12})-)?(\d{1,9})/(\d{4})$~u', trim($ref), $m)) throw new UserError('Scrie numărul în forma 125/2026.');
        [$w, $a] = self::visible();
        $args = [(int) $m[2], (int) $m[3], ...$a];
        $pref = $m[1] !== '' ? ' AND r.prefix=?' : '';
        if ($pref) $args[] = $m[1];
        $hits = Db::all(self::SELECT . " WHERE d.number=? AND d.year=? AND $w$pref LIMIT 2", $args);
        if (!$hits) throw new UserError("Nu am găsit documentul $ref.");
        if (count($hits) > 1) throw new UserError('Numărul există în mai multe registre. Adaugă prefixul registrului.');
        $r = $hits[0];
        if ((int) $r['id'] === (int) $d['id']) throw new UserError('Documentul nu poate fi legat de el însuși.');
        if (Db::val('SELECT 1 FROM document_links WHERE (document_id=? AND related_id=?) OR (document_id=? AND related_id=?)', [$d['id'], $r['id'], $r['id'], $d['id']])) throw new UserError('Documentele sunt deja legate.');
        Db::tx(function () use ($d, $r, $kind) {
            Db::insert('document_links', ['document_id' => $d['id'], 'related_id' => $r['id'], 'kind' => $kind === 'raspuns' ? 'raspuns' : 'conex']);
            Audit::log('document.legat', 'document', (int) $d['id'], ['cu' => doc_no($r)]);
        });
    }

    public static function unlink(array $d, int $other): void
    {
        if (!self::canWork($d)) throw new HttpError('Nu poți modifica legăturile.', 403);
        $n = Db::q('DELETE FROM document_links WHERE (document_id=? AND related_id=?) OR (document_id=? AND related_id=?)', [$d['id'], $other, $other, $d['id']])->rowCount();
        if ($n) Audit::log('document.legatura_stearsa', 'document', (int) $d['id'], ['cu' => Db::val("SELECT CONCAT(number,'/',year) FROM documents WHERE id=?", [$other])]);
    }

    /** Documente legate vizibile + câte există, dar sunt ascunse utilizatorului. */
    public static function related(int $id): array
    {
        [$w, $a] = self::visible();
        $rows = Db::all(str_replace('SELECT d.*', "SELECT l.kind, l.document_id link_from, d.*", self::SELECT)
            . " JOIN document_links l ON (l.document_id=? AND l.related_id=d.id) OR (l.related_id=? AND l.document_id=d.id) WHERE $w ORDER BY d.reg_date", [$id, $id, ...$a]);
        return [$rows, (int) Db::val('SELECT COUNT(*) FROM document_links WHERE document_id=? OR related_id=?', [$id, $id]) - count($rows)];
    }

    /** Posibilă dublură: aceeași adresă externă de la același expeditor. */
    public static function duplicate(array $row): ?array
    {
        if ($row['ext_number'] === '' || $row['correspondent_name'] === '') return null;
        $dup = Db::one("SELECT d.id, d.number, d.year, r.prefix FROM documents d JOIN registers r ON r.id=d.register_id WHERE d.direction='IN' AND d.ext_number=? AND d.correspondent_name=? AND (d.ext_date<=>?) AND d.status<>'anulat' ORDER BY d.id DESC LIMIT 1",
            [$row['ext_number'], $row['correspondent_name'], $row['ext_date']]);
        return $dup ? $dup + ['visible' => self::find((int) $dup['id']) !== null] : null;
    }

    public const FILTERS = ['q', 'dir', 'register', 'year', 'type', 'status', 'dep', 'user', 'corr', 'from', 'to', 'channel', 'conf', 'files', 'due', 'sort'];

    /** @return array{0:string,1:array,2:array,3:string} [FROM+WHERE, argumente, termeni, ORDER BY] */
    public static function query(): array
    {
        [$w, $wa] = self::visible();
        $terms = Search::parse(mb_substr(in('q'), 0, 300));
        [$join, $sw, $ja] = Search::sql($terms);
        $args = [];
        $add = function (string $sql, mixed ...$a) use (&$w, &$args) { $w .= " AND $sql"; array_push($args, ...$a); };
        if (isset(DIRECTIONS[in('dir')])) $add('d.direction=?', in('dir'));
        foreach (['register' => 'register_id', 'year' => 'year', 'type' => 'doc_type_id', 'dep' => 'department_id', 'user' => 'assigned_user_id', 'corr' => 'correspondent_id'] as $k => $c) if ($v = in_id($k)) $add("d.$c=?", $v);
        if (in('status') === 'deschise') $add("d.status IN ('inregistrat','repartizat','in_lucru')");
        elseif (isset(STATUSES[in('status')])) $add('d.status=?', in('status'));
        if ($v = in_date('from', 'Data de început')) $add('d.reg_date>=?', $v);
        if ($v = in_date('to', 'Data de sfârșit')) $add('d.reg_date<?', date('Y-m-d', strtotime("$v +1 day")));
        if (in('channel') !== '' && isset(CHANNELS[in('channel')])) $add('d.channel=?', in('channel'));
        if (isset(CONFIDENTIALITY[in('conf')])) $add('d.confidentiality=?', in('conf'));
        if (in('files') === '1') $add('EXISTS(SELECT 1 FROM attachments a WHERE a.document_id=d.id AND a.deleted_at IS NULL)');
        if (in('files') === '0') $add('NOT EXISTS(SELECT 1 FROM attachments a WHERE a.document_id=d.id AND a.deleted_at IS NULL)');
        if (in('due') === 'depasit') $add("d.due_date<? AND d.status IN ('inregistrat','repartizat','in_lucru')", date('Y-m-d'));
        if (in('due') === '7zile') $add("d.due_date BETWEEN ? AND ? AND d.status IN ('inregistrat','repartizat','in_lucru')", date('Y-m-d'), date('Y-m-d', strtotime('+7 days')));
        $order = ['nou' => 'd.reg_date DESC, d.id DESC', 'vechi' => 'd.reg_date, d.id', 'termen' => 'd.due_date IS NULL, d.due_date, d.id', 'corespondent' => 'd.correspondent_name, d.id DESC'][in('sort')] ?? 'd.reg_date DESC, d.id DESC';
        return ["$join WHERE $w$sw", [...$ja, ...$wa, ...$args], $terms, $order];
    }
}
