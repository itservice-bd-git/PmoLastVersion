<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Thai day and month names and the short date every page writes ("16 ธ.ค.", "พ. 16 ธ.ค."): one list for the whole app,
 * so a page cannot spell them its own way. The JS side has the same lists in resources/js/thai-date.js.
 */
final class ThaiDate
{
    /** Monday first, as dayOfWeekIso - 1 */
    public const DAYS = ['จ.', 'อ.', 'พ.', 'พฤ.', 'ศ.', 'ส.', 'อา.'];

    public const DAYS_LONG = ['จันทร์', 'อังคาร', 'พุธ', 'พฤหัสบดี', 'ศุกร์', 'เสาร์', 'อาทิตย์'];

    public const MONTHS = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];

    public const MONTHS_LONG = ['มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];

    /** "พ." */
    public static function day(CarbonInterface $d): string
    {
        return self::DAYS[$d->dayOfWeekIso - 1];
    }

    /** "พุธ" */
    public static function dayLong(CarbonInterface $d): string
    {
        return self::DAYS_LONG[$d->dayOfWeekIso - 1];
    }

    /** "ธ.ค." */
    public static function month(CarbonInterface $d): string
    {
        return self::MONTHS[$d->month - 1];
    }

    /** "ธันวาคม" */
    public static function monthLong(CarbonInterface $d): string
    {
        return self::MONTHS_LONG[$d->month - 1];
    }

    /** the Buddhist year: 2569 */
    public static function year(CarbonInterface $d): int
    {
        return $d->year + 543;
    }

    /** "16 ธ.ค." */
    public static function dayMonth(CarbonInterface $d): string
    {
        return $d->day.' '.self::month($d);
    }
}
