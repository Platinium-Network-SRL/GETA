<?php
declare(strict_types=1);

/**
 * Evidența contractelor: fiecare contract este un dosar cu datele lui, câmpuri definite de administrator,
 * fișiere proprii și documente din registratură legate (acte adiționale, facturi, corespondență).
 */
final class Contracts
{
    public const SIDES = ['furnizor' => 'Furnizor', 'client' => 'Client', 'altul' => 'Alt tip de partener'];
    public const BILLING = ['' => '—', 'unica' => 'O singură dată', 'lunara' => 'Lunar', 'trimestriala' => 'Trimestrial', 'semestriala' => 'Semestrial', 'anuala' => 'Anual', 'livrare' => 'La livrare / prestare', 'alta' => 'Altă periodicitate'];
    public const KINDS = ['contract' => 'Contract', 'act_aditional' => 'Act adițional', 'anexa' => 'Anexă', 'garantie' => 'Garanție', 'factura' => 'Factură', 'proces_verbal' => 'Proces-verbal', 'corespondenta' => 'Corespondență', 'altul' => 'Altul'];
    public const STATUSES = ['activ' => 'Activ', 'incetat' => 'Încetat', 'reziliat' => 'Reziliat'];
    public const FIELD_KINDS = ['text' => 'Text scurt', 'textarea' => 'Text lung', 'number' => 'Număr', 'date' => 'Dată', 'select' => 'Listă de variante', 'checkbox' => 'Da / nu'];
    public const CURRENCIES = ['RON', 'EUR', 'USD', 'GBP', 'CHF'];

    public const SELECT = "SELECT c.*, dep.name department_name, ru.full_name responsible_name, cu.full_name creator_name
        FROM contracts c LEFT JOIN departments dep ON dep.id=c.department_id LEFT JOIN users ru ON ru.id=c.responsible_id JOIN users cu ON cu.id=c.created_by";

    public static function canManage(): bool { return Auth::can('contract.manage'); }
    public static function canSeeAll(): bool { return Auth::can('contract.view') || Auth::can('contract.manage'); }
    /** Cine vede contractele: dreptul de vizualizare sau responsabilul / cel care l-a adăugat. */
    public static function visible(string $c = 'c'): array
    {
        if (self::canSeeAll()) return ['1=1', []];
        return ["($c.responsible_id=? OR $c.created_by=?)", [Auth::id(), Auth::id()]];
    }
    public static function anyAccess(): bool
    {
        return self::canSeeAll() || (bool) Db::val('SELECT 1 FROM contracts WHERE responsible_id=? OR created_by=? LIMIT 1', [Auth::id(), Auth::id()]);
    }

    public static function get(int $id): array
    {
        [$w, $a] = self::visible();
        return Db::one(self::SELECT . " WHERE c.id=? AND $w", [$id, ...$a]) ?? throw new HttpError('Contractul nu există sau nu ai acces la el.', 404);
    }

    /** Adună luni fără să treacă în luna următoare (31.01 + 1 lună = 28.02); ultima zi a lunii rămâne ultima zi (28.02 + 1 lună = 31.03). */
    public static function addMonths(string $date, int $months): string
    {
        $d = new DateTimeImmutable($date);
        $m = $d->modify('first day of this month')->modify("+$months months");
        $day = $d->format('d') === $d->format('t') ? (int) $m->format('t') : min((int) $d->format('d'), (int) $m->format('t'));
        return $m->setDate((int) $m->format('Y'), (int) $m->format('m'), $day)->format('Y-m-d');
    }

    public static function defaultAlertDays(): int { return max(1, min(365, (int) setting('contract_alert_days', '30'))); }

    /** Termenul-limită de denunțare: până atunci se poate opri prelungirea automată. */
    public static function noticeDate(array $c): ?string
    {
        return $c['end_date'] && $c['auto_renew'] && $c['notice_days'] ? date('Y-m-d', strtotime($c['end_date'] . " -{$c['notice_days']} days")) : null;
    }

    /** Situația afișată: activ, expiră curând, expirat, încetat, reziliat. @return array{0:string,1:string} [cod, text] */
    public static function state(array $c): array
    {
        if ($c['status'] !== 'activ') return [$c['status'], self::STATUSES[$c['status']]];
        if (!$c['end_date']) return ['activ', 'Activ, durată nedeterminată'];
        $today = date('Y-m-d');
        if ($c['end_date'] < $today) return ['expirat', 'Expirat la ' . d($c['end_date'])];
        $days = (int) round((strtotime($c['end_date']) - strtotime($today)) / 86400);
        $soon = date('Y-m-d', strtotime("+{$c['alert_days']} days"));
        $notice = self::noticeDate($c);
        if ($notice && $notice >= $today && $notice <= $soon) return ['curand', 'Denunțare până la ' . d($notice)];
        if (($notice ?? $c['end_date']) <= $soon) return ['curand', $days === 0 ? 'Expiră azi' : 'Expiră în ' . nr($days, 'zi', 'zile')];
        return ['activ', 'Activ până la ' . d($c['end_date'])];
    }

    /** Câmpurile definite de administrator. */
    public static function fields(bool $all = false): array
    {
        return Db::all('SELECT * FROM contract_fields' . ($all ? '' : ' WHERE active=1') . ' ORDER BY sort, id');
    }
    public static function options(array $f): array { return array_values(array_filter(array_map('trim', explode("\n", $f['options'])), fn($o) => $o !== '')); }

    /** Valoarea unui câmp personalizat, pentru afișare. */
    public static function show(array $f, mixed $v): string
    {
        if ($v === null || $v === '') return '';
        return match ($f['kind']) { 'date' => d((string) $v), 'checkbox' => $v ? 'Da' : 'Nu', 'number' => str_replace('.', ',', (string) $v), default => (string) $v };
    }

    public static function money(?string $v, string $cur): string
    {
        return $v === null ? '' : number_format((float) $v, 2, ',', '.') . " $cur";
    }

    /** Suma scrisă românește (12.500,00) sau cu punct zecimal (1500.50, de pe tastaturile fără virgulă); null dacă e goală. */
    public static function parseValue(string $s): ?string
    {
        $v = str_replace(' ', '', $s);
        if ($v === '') return null;
        // fără virgulă, un punct urmat de 1–2 cifre la final e zecimal; altfel punctele separă miile
        $v = !str_contains($v, ',') && preg_match('/^-?\d+\.\d{1,2}$/', $v) ? $v : str_replace(['.', ','], ['', '.'], $v);
        if (!is_numeric($v) || abs((float) $v) >= 1e13) throw new UserError('Valoarea contractului nu este un număr valid (ex. 12.500,00).');
        return number_format((float) $v, 2, '.', '');
    }

    /** Datele din formular, validate. */
    public static function fromInput(): array
    {
        $end = in_date('end_date', 'Data expirării');
        $row = [
            'number' => in_text('number', 60, 'Număr intern'),
            'partner_number' => in_text('partner_number', 60, 'Număr la partener'),
            'correspondent_id' => in_id('correspondent_id'),
            'partner_name' => in_text('partner_name', 200, 'Partener', true),
            'side' => in_enum('side', self::SIDES, 'furnizor'),
            'subject' => in_text('subject', 500, 'Obiectul contractului', true),
            'sign_date' => in_date('sign_date', 'Data semnării'),
            'start_date' => in_date('start_date', 'Data intrării în vigoare'),
            'end_date' => $end,
            'auto_renew' => $end && in('auto_renew') === '1' ? 1 : 0,
            'renew_months' => null, 'notice_days' => null,
            'alert_days' => min(365, max(1, in_id('alert_days') ?? self::defaultAlertDays())),
            'value' => null,
            'currency' => in_array(in('currency'), self::CURRENCIES, true) ? in('currency') : 'RON',
            'billing' => in_enum('billing', self::BILLING, ''),
            'guarantees' => in_text('guarantees', 2000, 'Garanții'),
            'department_id' => in_id('department_id'),
            'responsible_id' => in_id('responsible_id'),
            'notes' => in_text('notes', 5000, 'Observații'),
        ];
        if ($row['start_date'] && $end && $end < $row['start_date']) throw new UserError('Data expirării este înainte de intrarea în vigoare.');
        if ($row['auto_renew']) {
            $row['renew_months'] = min(120, in_id('renew_months') ?? 12);
            $nd = in_id('notice_days');
            $row['notice_days'] = $nd ? min(730, $nd) : null;
        }
        $row['value'] = self::parseValue(in('value'));
        if ($row['department_id'] && !Db::val('SELECT 1 FROM departments WHERE id=?', [$row['department_id']])) throw new UserError('Departamentul nu există.');
        if ($row['responsible_id'] && !Db::val('SELECT 1 FROM users WHERE id=? AND active=1', [$row['responsible_id']])) throw new UserError('Responsabilul ales nu are cont activ.');
        $row['custom'] = json_encode(self::customInput(), JSON_UNESCAPED_UNICODE);
        return $row;
    }

    private static function customInput(): array
    {
        $out = [];
        $in = (array) ($_POST['f'] ?? []);
        foreach (self::fields() as $f) {
            $k = (string) $f['id'];
            $raw = is_string($in[$k] ?? null) ? trim(str_replace("\r", '', $in[$k])) : '';
            $label = $f['label'];
            $v = match ($f['kind']) {
                'checkbox' => $raw === '1',
                'number' => $raw === '' ? '' : (is_numeric($n = str_replace([' ', '.', ','], ['', '', '.'], $raw)) ? $n : throw new UserError("„{$label}” trebuie să fie un număr.")),
                'date' => $raw === '' ? '' : (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) && strtotime($raw) ? $raw : throw new UserError("„{$label}” nu este o dată validă.")),
                'select' => $raw === '' || in_array($raw, self::options($f), true) ? $raw : throw new UserError("Alege o variantă din listă pentru „{$label}”."),
                'textarea' => mb_substr($raw, 0, 5000),
                default => mb_substr($raw, 0, 500),
            };
            if ($f['required'] && ($v === '' || $v === false) && $f['kind'] !== 'checkbox') throw new UserError("Completează câmpul „{$label}”.");
            $out[$k] = $v;
        }
        return $out;
    }

    private static function resolvePartner(array &$row): void
    {
        $c = $row['correspondent_id'] ? Db::one('SELECT id, name FROM correspondents WHERE id=?', [$row['correspondent_id']]) : null;
        if (!$c || $c['name'] !== $row['partner_name']) $c = Db::one('SELECT id, name FROM correspondents WHERE name=? ORDER BY active DESC, id LIMIT 1', [$row['partner_name']]);
        $row['correspondent_id'] = $c ? (int) $c['id'] : Db::insert('correspondents', ['name' => $row['partner_name']]);
    }

    private static function searchText(array $c): string
    {
        $custom = array_filter(array_map(fn($v) => is_bool($v) ? '' : (string) $v, json_decode($c['custom'] ?: '[]', true) ?: []));
        $tax = $c['correspondent_id'] ? (string) Db::val('SELECT tax_id FROM correspondents WHERE id=?', [$c['correspondent_id']]) : '';
        return ' ' . fold(implode(' | ', [$c['number'], $c['partner_number'], $c['partner_name'], $tax, $c['subject'], $c['guarantees'], $c['notes'], ...$custom])) . ' ';
    }

    public static function create(array $row, array $files): int
    {
        self::resolvePartner($row);
        $stored = Files::store($files);
        try {
            return Db::tx(function () use ($row, $stored) {
                $row += ['end_date_initial' => $row['end_date'], 'status' => 'activ', 'created_by' => Auth::id(), 'created_at' => now(), 'updated_at' => now()];
                $row['search_text'] = self::searchText($row);
                $id = Db::insert('contracts', $row);
                self::attach($id, $stored, 'contract');
                Audit::log('contract.adaugat', 'contract', $id, ['partener' => $row['partner_name'], 'obiect' => $row['subject'], 'expira' => d($row['end_date']) ?: 'nedeterminat'] + ($stored ? ['fisiere' => array_map(fn($s) => ['nume' => $s['original_name']], $stored)] : []));
                return $id;
            });
        } catch (Throwable $e) { Files::discard($stored); throw $e; }
    }

    /** Etichetele câmpurilor, pentru istoric. */
    private const LABELS = ['number' => 'număr intern', 'partner_number' => 'număr la partener', 'partner_name' => 'partener', 'side' => 'tip partener', 'subject' => 'obiect',
        'sign_date' => 'data semnării', 'start_date' => 'în vigoare de la', 'end_date' => 'expiră la', 'auto_renew' => 'prelungire automată', 'renew_months' => 'prelungire (luni)',
        'notice_days' => 'denunțare (zile)', 'alert_days' => 'avertizare (zile)', 'value' => 'valoare', 'currency' => 'moneda', 'billing' => 'facturare', 'guarantees' => 'garanții',
        'department_id' => 'departament', 'responsible_id' => 'responsabil', 'notes' => 'observații'];

    public static function edit(array $c, array $row, int $version): void
    {
        self::resolvePartner($row);
        $diff = [];
        foreach (self::LABELS as $k => $label) {
            $old = (string) ($c[$k] ?? ''); $new = (string) ($row[$k] ?? '');
            if ($old === $new) continue;
            $fmt = fn(string $v) => match ($k) {
                'sign_date', 'start_date', 'end_date' => d($v), 'auto_renew' => $v === '1' ? 'da' : 'nu', 'side' => self::SIDES[$v] ?? $v, 'billing' => $v === '' ? '' : (self::BILLING[$v] ?? $v),
                'department_id' => $v === '' ? '' : (string) Db::val('SELECT name FROM departments WHERE id=?', [$v]), 'responsible_id' => $v === '' ? '' : (string) Db::val('SELECT full_name FROM users WHERE id=?', [$v]),
                'value' => $v === '' ? '' : number_format((float) $v, 2, ',', '.'), default => mb_strimwidth($v, 0, 300, '…') };
            $diff[$label] = [$fmt($old), $fmt($new)];
        }
        $oldC = json_decode($c['custom'] ?: '[]', true) ?: []; $newC = json_decode($row['custom'], true) ?: [];
        foreach (self::fields(true) as $f) {
            $o = self::show($f, $oldC[$f['id']] ?? ''); $n = self::show($f, $newC[$f['id']] ?? ($oldC[$f['id']] ?? ''));
            if (!$f['active']) { $newC[$f['id']] = $oldC[$f['id']] ?? null; continue; } // câmpurile dezactivate își păstrează valoarea
            if ($o !== $n) $diff[mb_strtolower($f['label'])] = [$o, $n];
        }
        $row['custom'] = json_encode(array_filter($newC, fn($v) => $v !== null), JSON_UNESCAPED_UNICODE);
        if (!$diff) return;
        // data nouă sau altă perioadă: prelungirile se calculează de acum de la data salvată
        if ((string) $c['end_date'] !== (string) $row['end_date'] || (string) $c['renew_months'] !== (string) $row['renew_months']) $row['end_date_initial'] = $row['end_date'];
        Db::tx(function () use ($c, $row, $version, $diff) {
            $row['search_text'] = self::searchText($row + $c);
            $row['updated_at'] = now();
            $n = Db::q('UPDATE contracts SET ' . implode(', ', array_map(fn($k) => "$k=?", array_keys($row))) . ', version=version+1 WHERE id=? AND version=?', [...array_values($row), $c['id'], $version])->rowCount();
            if (!$n) throw new UserError('Contractul a fost modificat între timp de altcineva. Reîncarcă pagina și reia modificarea.');
            Audit::log('contract.modificat', 'contract', (int) $c['id'], $diff);
        });
    }

    public static function setStatus(array $c, string $to, ?string $date, string $reason): void
    {
        if (!isset(self::STATUSES[$to]) || $to === $c['status']) throw new UserError('Operațiunea nu este permisă în starea actuală a contractului.');
        Db::tx(function () use ($c, $to, $date, $reason) {
            Db::q('UPDATE contracts SET status=?, closed_date=?, updated_at=?, version=version+1 WHERE id=?', [$to, $to === 'activ' ? null : ($date ?? date('Y-m-d')), now(), $c['id']]);
            Audit::log('contract.' . $to, 'contract', (int) $c['id'], array_filter(['data' => $to === 'activ' ? '' : d($date ?? date('Y-m-d')), 'motiv' => $reason]));
        });
    }

    public static function attach(int $id, array $stored, string $kind): void
    {
        foreach ($stored as $s) Db::insert('contract_files', $s + ['contract_id' => $id, 'kind' => $kind, 'uploaded_by' => Auth::id(), 'uploaded_at' => now()]);
    }

    /** Leagă un document din registratură, după numărul lui (ex. 125/2026 sau HR-15/2026). */
    public static function linkDocument(array $c, string $ref, string $kind): array
    {
        if (!preg_match('~^(?:(.{1,12})-)?(\d{1,9})/(\d{4})$~u', trim($ref), $m)) throw new UserError('Scrie numărul de înregistrare în forma 125/2026.');
        [$w, $a] = Docs::visible();
        $args = [(int) $m[2], (int) $m[3], ...$a];
        $pref = $m[1] !== '' ? ' AND r.prefix=?' : '';
        if ($pref) $args[] = $m[1];
        $hits = Db::all(Docs::SELECT . " WHERE d.number=? AND d.year=? AND $w$pref LIMIT 2", $args);
        if (!$hits) throw new UserError("Nu am găsit documentul $ref printre cele la care ai acces.");
        if (count($hits) > 1) throw new UserError('Numărul există în mai multe registre. Adaugă prefixul registrului.');
        $d = $hits[0];
        if (Db::val('SELECT 1 FROM contract_documents WHERE contract_id=? AND document_id=?', [$c['id'], $d['id']])) throw new UserError('Documentul este deja în dosarul contractului.');
        $kind = isset(self::KINDS[$kind]) ? $kind : 'altul';
        Db::tx(function () use ($c, $d, $kind) {
            Db::insert('contract_documents', ['contract_id' => $c['id'], 'document_id' => $d['id'], 'kind' => $kind, 'added_by' => Auth::id(), 'added_at' => now()]);
            Audit::log('contract.document_adaugat', 'contract', (int) $c['id'], ['document' => doc_no($d), 'tip' => self::KINDS[$kind]]);
        });
        return $d;
    }

    /** Documentele din registratură ale contractului: cele vizibile și câte sunt ascunse utilizatorului. */
    public static function documents(int $id): array
    {
        [$w, $a] = Docs::visible();
        $rows = Db::all(str_replace('SELECT d.*', 'SELECT cd.kind link_kind, cd.added_at, d.*', Docs::SELECT) . " JOIN contract_documents cd ON cd.document_id=d.id AND cd.contract_id=? WHERE $w ORDER BY d.reg_date", [$id, ...$a]);
        return [$rows, (int) Db::val('SELECT COUNT(*) FROM contract_documents WHERE contract_id=?', [$id]) - count($rows)];
    }

    /** Lista, cu filtre din adresă. @return array{0:string,1:array} [where, args] */
    public static function query(): array
    {
        [$w, $a] = self::visible();
        $add = function (string $sql, ...$args) use (&$w, &$a) { $w .= " AND $sql"; array_push($a, ...$args); };
        $today = date('Y-m-d');
        if (($q = trim(mb_substr(in('q'), 0, 200))) !== '') {
            $f = '%' . addcslashes(fold($q), '%_\\') . '%';
            $add("(c.search_text LIKE ? OR EXISTS(SELECT 1 FROM contract_files cf WHERE cf.contract_id=c.id AND cf.deleted_at IS NULL AND cf.content_text LIKE ?))", $f, $f);
        }
        match (in('stare')) {
            'active' => $add("c.status='activ' AND (c.end_date IS NULL OR c.end_date>=?)", $today),
            'curand' => $add("c.status='activ' AND c.end_date>=? AND COALESCE(IF(c.auto_renew=1 AND c.notice_days IS NOT NULL, DATE_SUB(c.end_date, INTERVAL c.notice_days DAY), NULL), c.end_date)<=DATE_ADD(?, INTERVAL c.alert_days DAY)", $today, $today),
            'expirate' => $add("c.status='activ' AND c.end_date<?", $today),
            'inchise' => $add("c.status<>'activ'"),
            'toate' => null,
            default => $add("c.status='activ'"),
        };
        if ($v = in_id('responsabil')) $add('c.responsible_id=?', $v);
        if ($v = in_id('departament')) $add('c.department_id=?', $v);
        if (isset(self::SIDES[in('tip')])) $add('c.side=?', in('tip'));
        return [$w, $a];
    }

    /** Avertizările zilnice (worker): termenul de denunțare, expirarea apropiată și expirarea; prelungirile automate. */
    public static function reminders(): void
    {
        $today = date('Y-m-d');
        foreach (Db::all(self::SELECT . " WHERE c.status='activ' AND c.end_date IS NOT NULL AND c.auto_renew=1 AND c.renew_months>0 AND c.end_date<?", [$today]) as $c) {
            // de la data de expirare inițială, cu un multiplu al perioadei: ziua nu alunecă de la o prelungire la alta
            $from = $c['end_date_initial'] ?? $c['end_date'];
            $k = 0; do $end = self::addMonths($from, ++$k * (int) $c['renew_months']); while ($end < $today);
            // modificat între timp de altcineva: nu se prelungește și nu se scrie nimic în jurnal
            if (!Db::q('UPDATE contracts SET end_date=?, updated_at=?, version=version+1 WHERE id=? AND end_date=?', [$end, now(), $c['id'], $c['end_date']])->rowCount()) continue;
            Audit::log('contract.prelungit', 'contract', (int) $c['id'], ['expira la' => [d($c['end_date']), d($end)], 'mod' => 'automat']);
            self::notify($c, 'Prelungit automat până la ' . d($end), "renew-{$c['id']}-$end");
        }
        foreach (Db::all(self::SELECT . " WHERE c.status='activ' AND c.end_date IS NOT NULL AND c.end_date>=DATE_SUB(?, INTERVAL 1 DAY)", [$today]) as $c) {
            $notice = self::noticeDate($c);
            $soon = date('Y-m-d', strtotime("+{$c['alert_days']} days"));
            if ($notice && $notice >= $today && $notice <= $soon) self::notify($c, 'Termenul de denunțare: ' . d($notice) . ' (altfel se prelungește automat)', "notice-{$c['id']}-$notice");
            elseif (!$c['auto_renew'] && $c['end_date'] >= $today && $c['end_date'] <= $soon) self::notify($c, 'Expiră la ' . d($c['end_date']), "expire-{$c['id']}-{$c['end_date']}");
            elseif (!$c['auto_renew'] && $c['end_date'] < $today) self::notify($c, 'A expirat la ' . d($c['end_date']), "expired-{$c['id']}-{$c['end_date']}");
        }
    }

    /** Notifică responsabilul (sau, fără responsabil, pe cel care a adăugat contractul). */
    private static function notify(array $c, string $what, string $dedupe): void
    {
        $uid = (int) ($c['responsible_id'] ?: $c['created_by']);
        if (!Db::val('SELECT 1 FROM users WHERE id=? AND active=1', [$uid])) return;
        $label = trim(($c['number'] !== '' ? "nr. {$c['number']}" : '') . ' ' . $c['partner_name']);
        Db::q('INSERT IGNORE INTO notifications (user_id, contract_id, message, dedupe, created_at) VALUES (?,?,?,?,?)',
            [$uid, $c['id'], mb_strimwidth("Contract $label – $what", 0, 500, '…'), $dedupe, now()]);
    }
}
