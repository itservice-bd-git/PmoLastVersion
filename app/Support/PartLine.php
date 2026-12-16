<?php

namespace App\Support;

/**
 * One line of a cabinet's parts list as Odoo's MO lists it: "[CODE] description" with the quantity after it, either in a
 * column of its own (the MO export) or at the end of the checklist item's name ("[CODE] description 3.00", the way they have
 * been pasted into checklists). Also: which lines are the cabinet's own body (its box, base, gutter), by their W x H x D.
 */
final class PartLine
{
    /** "[CODE] description 3.00" → ['code', 'name', 'qty' (null when none is written)]; null for a line that is no part. */
    public static function parse(?string $line): ?array
    {
        $line = trim((string) $line);
        if (! preg_match('/^\[([^\]]+)\]\s*(.*)$/su', $line, $m)) {
            return null;
        }
        $code = trim($m[1]);
        $rest = trim($m[2]);
        $qty = null;
        // "… = 3 EA", "… 3.00", "… 1.00 BOX-3": the number at the end (a unit word may follow it)
        if (preg_match('/^(.*?)\s*=\s*(\d+(?:\.\d+)?)\s*[A-Za-z]*\s*$/su', $rest, $q)
            || preg_match('/^(.*\S)\s+(\d+(?:\.\d+)?)(?:\s+[A-Za-z][\w-]*)?\s*$/su', $rest, $q)) {
            $rest = trim($q[1]);
            $qty = (float) $q[2];
        }

        return $code === '' ? null : ['code' => $code, 'name' => $rest, 'qty' => $qty];
    }

    /**
     * A part written without its code, as older lists have the cabinet's box ("LOAD PANEL SIZE:500Wx1500Hx200D … 24.00"):
     * its name and the number at the end. Null for a "[CODE] …" line (parse() reads those) or an empty one.
     */
    public static function plain(?string $line): ?array
    {
        $line = trim((string) $line);
        if ($line === '' || self::parse($line)) {
            return null;
        }
        if (preg_match('/^(.*?)\s*=\s*(\d+(?:\.\d+)?)\s*[A-Za-z]*\s*$/su', $line, $q)
            || preg_match('/^(.*\S)\s+(\d+(?:\.\d+)?)(?:\s+[A-Za-z][\w-]*)?\s*$/su', $line, $q)) {
            return ['code' => '', 'name' => trim($q[1]), 'qty' => (float) $q[2]];
        }

        return ['code' => '', 'name' => $line, 'qty' => null];
    }

    /** A name to match by: case and spacing aside. */
    public static function key(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name)));
    }

    /** The checklist item's name for a part: "[CODE] description 3.00", as the lists already have them. */
    public static function format(string $code, string $name, ?float $qty): string
    {
        $text = '['.trim($code).'] '.trim(preg_replace('/\s+/u', ' ', $name));

        return mb_substr($qty === null ? $text : $text.' '.number_format($qty, 2, '.', ''), 0, 255);
    }

    /** A cabinet's box / base / gutter rather than a part in it: three sizes of 3-4 digits ("1185x450x375", "1400Wx2250Hx1000D"). */
    public static function looksLikeBody(string $code, string $name): bool
    {
        $n = '[WHD]?\s*\d{3,4}\s*[WHD]?';

        return (bool) preg_match('/'.$n.'\s*[xX×]\s*'.$n.'\s*[xX×]\s*'.$n.'/u', $code.' '.$name);
    }

    /** "3.00" → "3", "4.5" stays. */
    public static function qtyText(?float $qty): string
    {
        return $qty === null ? '' : rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.');
    }
}
