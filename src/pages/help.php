<?php
declare(strict_types=1);

// Ajutor: manualul complet (docs/MANUAL.md) și, pe fiecare pagină, secțiunea care o privește

function page_help(): void
{
    $md = help_md();
    if ($md === '') throw new HttpError('Manualul nu este disponibil.', 404);
    $toc = array_filter(help_sections(), fn($s) => $s['level'] <= 3);
    render('help', ['title' => 'Ajutor', 'html' => md_html($md, true), 'toc' => $toc]);
}

function help_md(): string
{
    static $md = null;
    return $md ??= (string) @file_get_contents(__DIR__ . '/../../docs/MANUAL.md');
}

function help_slug(string $t): string
{
    $t = mb_strtolower(strtr($t, ['ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ț' => 't', 'ţ' => 't', 'Ă' => 'a', 'Â' => 'a', 'Î' => 'i', 'Ș' => 's', 'Ț' => 't']));
    return trim(preg_replace('/[^a-z0-9]+/', '-', $t), '-');
}

// [slug => [title, level, md]]; o secțiune ține până la următorul titlu de același nivel sau mai mare
function help_sections(): array
{
    static $out = null;
    if ($out !== null) return $out;
    $out = []; $open = [];
    foreach (explode("\n", str_replace("\r", '', help_md())) as $line) {
        if (preg_match('/^(#{2,3}) (.+)$/u', $line, $m)) {
            $lvl = strlen($m[1]);
            foreach ($open as $k => $l) if ($l >= $lvl) unset($open[$k]);
            $slug = help_slug($m[2]); $out[$slug] = ['title' => $m[2], 'level' => $lvl, 'md' => ''];
            foreach ($open as $k => $_) $out[$k]['md'] .= $line . "\n";
            $open[$slug] = $lvl; continue;
        }
        foreach ($open as $k => $_) $out[$k]['md'] .= $line . "\n";
    }
    return $out;
}

// Secțiunea din manual pentru pagina curentă
function help_for(string $path): ?array
{
    $map = [
        '#^/$#' => 'ecranul-astazi', '#^/documente/(nou|\d+/modifica)#' => 'inregistrarea-unui-document', '#^/documente/\d+#' => 'lucrul-cu-un-document',
        '#^/documente#' => 'cautarea', '#^/contracte#' => 'contracte', '#^/notificari#' => 'notificari', '#^/rapoarte#' => 'rapoarte', '#^/profil#' => 'autentificarea',
        '#^/corespondenti#' => 'corespondenti', '#^/admin/utilizatori#' => 'utilizatori', '#^/admin/roluri#' => 'roluri-si-drepturi', '#^/admin/departamente#' => 'departamente',
        '#^/admin/registre#' => 'registre', '#^/admin/tipuri#' => 'tipuri-de-documente', '#^/admin/setari#' => 'setari', '#^/admin/audit#' => 'jurnal-de-audit',
    ];
    foreach ($map as $re => $slug) if (preg_match($re, $path)) { $s = help_sections()[$slug] ?? null; return $s ? $s + ['slug' => $slug] : null; }
    return null;
}

// Markdown simplu: titluri, paragrafe, liste (cu un nivel de sub-listă), **îngroșat**, `cod`
function md_html(string $md, bool $ids = false, int $shift = 0): string
{
    $inline = fn(string $t) => preg_replace(['/\*\*(.+?)\*\*/u', '/`([^`]+)`/u'], ['<b>$1</b>', '<code>$1</code>'], e($t));
    $out = ''; $para = []; $list = null; $sub = false;
    $flushP = function () use (&$para, &$out, $inline) { if ($para) { $out .= '<p>' . $inline(implode(' ', $para)) . '</p>'; $para = []; } };
    $closeSub = function () use (&$sub, &$out) { if ($sub) { $out .= '</ul>'; $sub = false; } };
    $closeList = function () use (&$list, &$out, $closeSub) { $closeSub(); if ($list) { $out .= "</li></$list>"; $list = null; } };
    foreach (explode("\n", str_replace("\r", '', $md)) as $line) {
        if (trim($line) === '') { $flushP(); continue; }
        if (preg_match('/^(#{1,3}) (.+)$/u', $line, $m)) {
            $flushP(); $closeList(); $n = min(4, strlen($m[1]) + $shift);
            $out .= "<h$n" . ($ids && $n > 1 ? ' id="' . help_slug($m[2]) . '"' : '') . '>' . $inline($m[2]) . "</h$n>"; continue;
        }
        if (preg_match('/^\s{2,}- (.+)$/u', $line, $m) && $list) { $flushP(); if (!$sub) { $out .= '<ul>'; $sub = true; } $out .= '<li>' . $inline($m[1]) . '</li>'; continue; }
        if (preg_match('/^(-|\d+\.) (.+)$/u', $line, $m)) {
            $flushP(); $closeSub(); $t = $m[1] === '-' ? 'ul' : 'ol';
            if ($list !== $t) { $closeList(); $out .= "<$t>"; $list = $t; } else { $out .= '</li>'; }
            $out .= '<li>' . $inline($m[2]); continue;
        }
        if ($list && !$para) $closeList();
        $para[] = trim($line);
    }
    $flushP(); $closeList();
    return $out;
}
