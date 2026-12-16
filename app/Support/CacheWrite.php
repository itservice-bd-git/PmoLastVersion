<?php

namespace App\Support;

use DateInterval;
use DateTimeInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Writing a kept copy (a page's numbers, Planning's projects) to the cache - which lives in the database table `cache` - in
 * statements MySQL takes, and never at the page's expense:
 *  - many entries go in batches of about BATCH_BYTES, not one statement: one upsert of every Planning project was 2.2 MB
 *    after a project got 80 cabinets, past MySQL's max_allowed_packet (1 MB by default), and the page failed (2026-12-15);
 *  - a write that fails anyway (one entry bigger than the limit, the table locked, ...) is logged and skipped: the copy is
 *    only a shortcut, the page has the value already and the next request builds it again.
 */
final class CacheWrite
{
    /** bytes of serialized values per statement at most (an entry bigger than this goes alone) */
    public const BATCH_BYTES = 262144;

    public static function one(string $key, mixed $value, DateTimeInterface|DateInterval|int $ttl): void
    {
        self::write([$key => $value], $ttl);
    }

    /**
     * @param  array<string, mixed>  $values  key => value
     */
    public static function many(array $values, DateTimeInterface|DateInterval|int $ttl): void
    {
        $batch = [];
        $bytes = 0;
        foreach ($values as $key => $value) {
            $size = strlen(serialize($value));
            if ($batch && $bytes + $size > self::BATCH_BYTES) {
                self::write($batch, $ttl);
                [$batch, $bytes] = [[], 0];
            }
            $batch[$key] = $value;
            $bytes += $size;
        }
        if ($batch) {
            self::write($batch, $ttl);
        }
    }

    /** @param  array<string, mixed>  $batch */
    private static function write(array $batch, DateTimeInterface|DateInterval|int $ttl): void
    {
        try {
            count($batch) === 1 ? Cache::put((string) array_key_first($batch), reset($batch), $ttl) : Cache::putMany($batch, $ttl);
        } catch (Throwable $e) {
            Log::warning('Cache not kept ('.implode(', ', array_keys($batch)).'): '.$e->getMessage());
        }
    }
}
