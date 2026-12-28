<?php
declare(strict_types=1);

function report_period(): array
{
    $from = in_date('from', 'Data de început') ?? date('Y-01-01'); $to = in_date('to', 'Data de sfârșit') ?? date('Y-m-d');
    if ($from > $to) throw new UserError('Data de început este după data de sfârșit.');
    return [$from, $to, date('Y-m-d', strtotime("$to +1 day"))];
}
function page_report_page(): void
{
    [$from, $to, $end] = report_period();
    [$w, $a] = Docs::visible();
    $base = "FROM documents d %s WHERE d.reg_date>=? AND d.reg_date<? AND d.status<>'anulat' AND $w"; $args = [$from, $end, ...$a];
    $dir = "SUM(d.direction='IN') ins, SUM(d.direction='OUT') outs, SUM(d.direction='INT') ints";
    $late = "SUM(d.due_date IS NOT NULL AND ((d.completed_at IS NULL AND d.due_date<CURDATE()) OR DATE(d.completed_at)>d.due_date))";
    $open = "SUM(d.status IN ('inregistrat','repartizat','in_lucru'))";
    render('report', ['title' => 'Rapoarte', 'from' => $from, 'to' => $to,
        'sum' => Db::one("SELECT COUNT(*) total, $dir, $open opened, $late late, AVG(IF(d.direction='IN' AND d.completed_at IS NOT NULL, TIMESTAMPDIFF(HOUR,d.reg_date,d.completed_at)/24, NULL)) avgdays " . sprintf($base, ''), $args),
        'cancelled' => (int) Db::val("SELECT COUNT(*) FROM documents d WHERE d.reg_date>=? AND d.reg_date<? AND d.status='anulat' AND $w", $args),
        'months' => Db::all("SELECT DATE_FORMAT(d.reg_date,'%Y-%m') m, COUNT(*) total, $dir " . sprintf($base, '') . ' GROUP BY m ORDER BY m', $args),
        'deps' => Db::all("SELECT COALESCE(x.name,'Nerepartizat') name, COUNT(*) total, $open opened, $late late " . sprintf($base, 'LEFT JOIN departments x ON x.id=d.department_id') . ' GROUP BY x.id, x.name ORDER BY total DESC', $args),
        'people' => Db::all("SELECT x.full_name name, COUNT(*) total, $open opened, $late late " . sprintf($base, 'JOIN users x ON x.id=d.assigned_user_id') . ' GROUP BY x.id, x.full_name ORDER BY opened DESC, total DESC LIMIT 20', $args),
        'types' => Db::all("SELECT COALESCE(x.name,'Fără tip') name, COUNT(*) total " . sprintf($base, 'LEFT JOIN doc_types x ON x.id=d.doc_type_id') . ' GROUP BY x.id, x.name ORDER BY total DESC LIMIT 15', $args),
        'corrs' => Db::all("SELECT x.id, x.name, COUNT(*) total " . sprintf($base, 'JOIN correspondents x ON x.id=d.correspondent_id') . ' GROUP BY x.id, x.name ORDER BY total DESC LIMIT 15', $args),
        'registers' => Docs::registersVisible()]);
}
function page_report_register(): void
{
    [$from, $to, $end] = report_period();
    $rid = in_id('register') ?? 0; $dir = in_enum('dir', DIRECTIONS, '');
    $name = Docs::registersVisible()[$rid] ?? throw new UserError('Alege un registru.');
    [$w, $a] = Docs::visible();
    $f = 'd.register_id=? AND d.reg_date>=? AND d.reg_date<?' . ($dir ? ' AND d.direction=?' : ''); $fa = [$rid, $from, $end, ...($dir ? [$dir] : [])];
    $total = (int) Db::val("SELECT COUNT(*) FROM documents d WHERE $f", $fa);
    if ($total > 5000) throw new UserError('Perioada conține peste 5.000 de poziții. Tipărește pe intervale mai scurte.');
    $rows = Db::all(Docs::SELECT . " WHERE $f AND $w ORDER BY d.year, d.number", [...$fa, ...$a]);
    Audit::log('registru.tiparit', 'register', $rid, ['de la' => $from, 'pana la' => $to, 'pozitii' => count($rows)]);
    render('report_register', ['title' => "$name", 'rows' => $rows, 'hidden' => $total - count($rows), 'from' => $from, 'to' => $to, 'dir' => $dir], 'layout_print');
}
function page_report_retention(): void
{
    [$w, $a] = Docs::visible();
    [$cw, $ca] = Contracts::visible();
    render('retention', ['title' => 'Termene de păstrare', 'rows' => Db::all(Docs::SELECT . " WHERE d.retention_until<? AND d.purged_at IS NULL AND $w ORDER BY d.retention_until, d.id LIMIT 200", [date('Y-m-d'), ...$a]),
        'contracts' => Db::all(Contracts::SELECT . ' WHERE ' . Gdpr::contractExpiredSql() . " AND $cw ORDER BY COALESCE(c.closed_date, c.end_date), c.id LIMIT 200", $ca)]);
}
