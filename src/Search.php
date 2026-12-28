<?php
declare(strict_types=1);

/**
 * Căutare: cuvintele se combină cu ȘI; se caută în câmpurile documentului și în textul atașamentelor.
 *   factura enel      ambele cuvinte, cu forme flexionate (factură, facturi, facturii)
 *   "act aditional"   exact expresia
 *   -storno           exclude
 *   12/2026           număr/an
 */
final class Search
{
    private const STOP = ['about', 'from', 'that', 'this', 'what', 'when', 'where', 'will', 'with'];

    /** @return list<array{neg:bool,like:?string,ft:?string,needle:string}> */
    public static function parse(string $q): array
    {
        preg_match_all('/(-?)(?:"([^"]+)"|„([^”"]+)[”"]|(\S+))/u', $q, $m, PREG_SET_ORDER);
        $terms = [];
        foreach (array_slice($m, 0, 12) as $t) {
            $quoted = ($t[2] ?? '') !== '' ? $t[2] : ($t[3] ?? '');
            $f = fold($quoted !== '' ? $quoted : ($t[4] ?? ''));
            if ($f === '') continue;
            $neg = $t[1] === '-';
            if ($quoted !== '') {
                $terms[] = ['neg' => $neg, 'like' => "% $f %", 'ft' => null, 'needle' => " $f "];
            } elseif (str_contains($f, ' ')) {
                $terms[] = ['neg' => $neg, 'like' => "% $f%", 'ft' => null, 'needle' => " $f"];
            } else {
                $stem = self::stem($f);
                $ft = strlen($stem) >= 4 && strlen($stem) <= 80 && !in_array($stem, self::STOP, true);
                $terms[] = ['neg' => $neg, 'like' => $ft ? null : "% $stem%", 'ft' => $ft ? "+$stem*" : null, 'needle' => " $stem"];
            }
        }
        return $terms;
    }

    /** Taie terminațiile românești uzuale, ca „factura” să găsească și „facturi”, „facturii”, „facturilor”. */
    private static function stem(string $w): string
    {
        if (preg_match('/\d/', $w) || strlen($w) < 5) return $w;
        $s = preg_replace('/(urilor|elor|ilor|ului|urile|uri|ele|ile|lor|ii|ul|ea|ei|[aeiu])$/', '', $w);
        return strlen($s) >= 4 ? $s : $w;
    }

    /** @return array{0:string,1:string,2:array,3:array} [joins, where, argumente join, argumente where] */
    public static function sql(array $terms): array
    {
        $join = ''; $where = ''; $ja = []; $wa = [];
        foreach ($terms as $i => $t) {
            // MATCH în ramuri separate ale unui UNION, ca fiecare să folosească indexul FULLTEXT propriu
            if ($t['ft'] !== null) {
                $sub = 'SELECT id FROM documents WHERE MATCH(search_text) AGAINST(? IN BOOLEAN MODE) UNION SELECT document_id FROM attachments WHERE deleted_at IS NULL AND MATCH(content_text) AGAINST(? IN BOOLEAN MODE)';
                $args = [$t['ft'], $t['ft']];
            } else {
                $sub = 'SELECT id FROM documents WHERE search_text LIKE ? UNION SELECT document_id FROM attachments WHERE deleted_at IS NULL AND content_text LIKE ?';
                $args = [$t['like'], $t['like']];
            }
            if ($t['neg']) {
                $join .= " LEFT JOIN ($sub) s$i ON s$i.id=d.id"; $where .= " AND s$i.id IS NULL";
            } else {
                $join .= " JOIN ($sub) s$i ON s$i.id=d.id";
            }
            array_push($ja, ...$args);
        }
        return [$join, $where, $ja, $wa];
    }

    /** Escapează textul și marchează cuvintele găsite, ignorând diacriticele. */
    public static function highlight(string $text, array $terms): string
    {
        $needles = self::words($terms);
        if (!$needles) return e($text);
        $out = '';
        foreach (preg_split('/([^\p{L}\p{N}\p{Mn}]+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text] as $part) {
            $f = fold($part); $hit = false;
            if ($f !== '') foreach ($needles as $n) if (str_starts_with($f, $n)) { $hit = true; break; }
            $out .= $hit ? '<mark>' . e($part) . '</mark>' : e($part);
        }
        return $out;
    }

    private static function words(array $terms): array
    {
        $w = [];
        foreach ($terms as $t) if (!$t['neg']) foreach (explode(' ', trim($t['needle'])) as $x) if ($x !== '') $w[] = $x;
        return array_unique($w);
    }

    /** Fragment din atașament în jurul primei potriviri. */
    public static function snippet(string $raw, array $terms): string
    {
        $needles = self::words($terms);
        $parts = preg_split('/\s+/u', $raw, 40000, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($parts as $i => $p) {
            foreach (explode(' ', fold($p)) as $w) foreach ($needles as $n) {
                if ($w !== '' && str_starts_with($w, $n)) {
                    $from = max(0, $i - 8);
                    return ($from ? '… ' : '') . self::highlight(mb_substr(implode(' ', array_slice($parts, $from, 24)), 0, 300), $terms) . ' …';
                }
            }
        }
        return '';
    }
}
