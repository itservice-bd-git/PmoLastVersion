<?php

namespace App\Support;

use App\Exceptions\PlanningRejected;
use ZipArchive;

/**
 * Reads Odoo's MO export (คำสั่งผลิต (mrp.production)): one row per component, the MO's reference and product on its first
 * row only - "การอ้างอิง | สินค้า | วัตถุดิบ/สินค้า | วัตถุดิบ/จำนวนที่ต้องการ" (or the English headers). Takes the .xlsx
 * itself (read with ZipArchive, the first sheet - no spreadsheet library) or the same rows pasted from Excel / Odoo (tabs).
 * Gives each MO with its product and its lines, in the file's order.
 */
final class MoFile
{
    /** @return list<array{mo: string, product: string, lines: list<array{code: string, name: string, qty: ?float, text: string}>}> */
    public static function fromXlsx(string $path): array
    {
        return self::group(self::sheetRows($path));
    }

    public static function fromText(string $text): array
    {
        $rows = collect(preg_split('/\r\n|\r|\n/', $text))->filter(fn ($l) => trim($l) !== '')
            ->map(fn ($l) => array_map('trim', explode("\t", $l)))->values()->all();

        return self::group($rows);
    }

    /** @param list<list<string>> $rows */
    private static function group(array $rows): array
    {
        [$ref, $product, $part, $qty] = [0, 1, 2, 3];
        foreach ($rows as $i => $row) {   // the header row, if any: its columns by name
            $names = array_map(fn ($v) => mb_strtolower(trim((string) $v)), $row);
            $find = fn (string $re) => collect($names)->search(fn ($n) => (bool) preg_match($re, $n));
            if (($r = $find('/^(การอ้างอิง|reference)$/u')) !== false) {
                $ref = $r;
                $part = $find('/\/(สินค้า|product)$/u') ?: $part;
                $qty = $find('/\/(จำนวน|quantity)/u') ?: $qty;
                $p = $find('/^(สินค้า|product)$/u');
                $product = $p === false ? $product : $p;
                $rows = array_slice($rows, $i + 1);
                break;
            }
            if ($i > 5) {
                break;
            }
        }

        $mos = [];
        $current = null;
        foreach ($rows as $row) {
            $mo = trim((string) ($row[$ref] ?? ''));
            if ($mo !== '') {
                $mos[$mo] ??= ['mo' => $mo, 'product' => self::productName((string) ($row[$product] ?? '')), 'lines' => []];
                $current = $mo;
            }
            $text = trim((string) ($row[$part] ?? ''));
            if ($current === null || $text === '') {
                continue;
            }
            $p = PartLine::parse($text);
            $q = str_replace(',', '', trim((string) ($row[$qty] ?? '')));
            // the quantity has its own column: the description stays whole ("… IP 54 FORM 1" - not "FORM", 1)
            $whole = $p && is_numeric($q) ? trim(preg_replace('/^\[[^\]]*\]\s*/u', '', $text)) : null;
            $mos[$current]['lines'][] = [
                'code' => $p['code'] ?? '',
                'name' => $whole ?? ($p ? trim($p['name']) : $text),
                'qty' => is_numeric($q) ? (float) $q : ($p['qty'] ?? null),
                'text' => $text,
            ];
        }
        $mos = array_filter($mos, fn ($m) => $m['lines'] !== []);
        if ($mos === []) {
            throw new PlanningRejected('ไม่พบรายการ MO ในไฟล์ — ต้องเป็นไฟล์ที่ส่งออกจากคำสั่งผลิตใน Odoo (การอ้างอิง / สินค้า / วัตถุดิบ / จำนวน)');
        }

        return array_values($mos);
    }

    /** "[New IMM … Box Metering] New IMM … Box Metering" → the name after the brackets. */
    private static function productName(string $text): string
    {
        $text = trim($text);

        return trim(preg_match('/^\[[^\]]*\]\s*(.+)$/su', $text, $m) ? $m[1] : $text);
    }

    /** The first sheet's rows, each a list of its cells' text by column (A = 0). */
    private static function sheetRows(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new PlanningRejected('เปิดไฟล์ไม่ได้ — ต้องเป็นไฟล์ .xlsx');
        }
        try {
            $strings = [];
            if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
                foreach (self::xml($xml)->si as $si) {
                    $strings[] = isset($si->t) ? (string) $si->t : collect($si->r)->map(fn ($r) => (string) $r->t)->implode('');
                }
            }
            $sheet = self::firstSheet($zip);
            $data = $zip->getFromName($sheet);
            if ($data === false) {
                throw new PlanningRejected('ไม่พบแผ่นงานในไฟล์');
            }
            $rows = [];
            foreach (self::xml($data)->sheetData->row as $row) {
                $cells = [];
                foreach ($row->c as $c) {
                    $col = self::column((string) $c['r']);
                    $type = (string) $c['t'];
                    $v = $type === 'inlineStr' ? (string) $c->is->t : (string) $c->v;
                    $cells[$col] = $type === 's' ? ($strings[(int) $v] ?? '') : $v;
                }
                if ($cells !== []) {
                    $max = max(array_keys($cells));
                    $rows[] = array_map(fn ($i) => $cells[$i] ?? '', range(0, $max));
                }
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    private static function firstSheet(ZipArchive $zip): string
    {
        $book = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($book !== false && $rels !== false) {
            $first = self::xml($book)->sheets->sheet[0] ?? null;
            $id = $first ? (string) $first->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] : '';
            foreach (self::xml($rels)->Relationship as $rel) {
                if ((string) $rel['Id'] === $id) {
                    $target = ltrim((string) $rel['Target'], '/');

                    return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private static function xml(string $text): \SimpleXMLElement
    {
        $xml = simplexml_load_string($text, \SimpleXMLElement::class, LIBXML_NONET);
        if ($xml === false) {
            throw new PlanningRejected('อ่านไฟล์ไม่ได้');
        }

        return $xml;
    }

    /** "C12" → 2 */
    private static function column(string $ref): int
    {
        $n = 0;
        foreach (str_split(preg_replace('/\d+/', '', $ref)) as $ch) {
            $n = $n * 26 + (ord(strtoupper($ch)) - 64);
        }

        return max(0, $n - 1);
    }
}
