<?php

namespace App\Support;

use App\Models\User;
use App\Services\PlanningBoard;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * A heavy page's numbers kept while nothing they come from has changed (2026-12-02: the dashboard's สัปดาห์นี้ and
 * สรุปงานรายโครงการ took ~1 s each on the shared host, the latter asked again every 15 s). Whether anything changed is
 * Planning's stamp (PlanningBoard::stamp: one cheap query of counts / latest updated_at / sums of every table the work lives
 * in, the board version every save bumps, the day), so a page shows a tick the moment it is made - this never serves
 * numbers older than the data.
 *
 * The stamp leaves out the poll's 2-minute clock: with it every entry ran out on the even minute, so a page opened after
 * a short pause was built again (prod 2026-12-16: สรุปงานรายโครงการ 2.5 s, dashboard 1.4 s, 0.25 s when kept). What the
 * stamp cannot see (a Settings change in a table it does not count) shows within TTL, counted from when the entry was made.
 *
 * One cache entry per person and what they asked for, overwritten in place (not a new key per change: the database
 * cache keeps an expired row until it is read again). $forEveryone: one entry for everybody who asks the same - only
 * for a build that depends on nothing of the person but what $what holds (the departments seen, a permission's yes/no),
 * or that only people who see every project reach; then one of them waits for it and the others get it at once.
 */
class StampedCache
{
    /** How long an entry is kept at most (the stamp decides whether it is still right; this is the safety net) */
    public const TTL = 600;

    /**
     * The reports' $grace (สรุปงานรายโครงการ, งานวันนี้, the dashboard, the CEO report): a copy younger than this is shown
     * even when something changed since. Agreed 2026-12-16: on prod a busy hour had ~380 changes in 35 of its minutes and
     * every one rebuilt the page for the next person (1-2.5 s); with a minute, at most once a minute. The cabinet,
     * project and Planning pages and the bell do not use this - they show a tick at once.
     */
    public const REPORT_GRACE = 60;

    /**
     * @template T
     *
     * @param  array<mixed>  $what  everything the result depends on besides the person and the data (the range, a filter, a week)
     * @param  Closure(): T  $build
     * @param  int  $grace  seconds a copy is shown although the data changed (0 = never older than the data)
     * @return T
     */
    public static function remember(string $name, User $user, array $what, Closure $build, bool $forEveryone = false, int $grace = 0): mixed
    {
        $key = 'stamped:'.$name.':'.($forEveryone ? 'all' : $user->id).':'.md5(json_encode($what));
        $stamp = app(PlanningBoard::class)->stamp($forEveryone ? null : $user, 'stamped:'.$name, maxAge: null);

        $kept = Cache::get($key);
        if (is_array($kept) && (($kept['stamp'] ?? null) === $stamp
            || ($grace > 0 && isset($kept['at']) && now()->getTimestamp() - $kept['at'] < $grace))) {
            return $kept['value'];
        }

        $value = $build();
        CacheWrite::one($key, ['stamp' => $stamp, 'at' => now()->getTimestamp(), 'value' => $value], self::TTL);

        return $value;
    }
}
