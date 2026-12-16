<?php

namespace App\Services\Concerns;

use App\Models\User;
use App\Support\CacheWrite;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** PlanningBoard: the stamp Planning polls with (ETag), and touch() to move it when something changes. */
trait BoardStamp
{
    /**
     * A cheap fingerprint of everything the board is built from - ONE query of counts / latest updated_at / sums, plus the
     * "board version" that every model save bumps (see touch()). The 15-second poll compares it with the page's copy and
     * answers 304 without building anything when nothing changed; building is ~30 queries and most of the CPU, which a
     * shared host (CloudLinux limits) feels when several tabs poll. Also changes with the day (late work) and every
     * $maxAge seconds (STAMP_MAX_AGE for the poll); null leaves the clock out, for a caller whose kept copy runs out by
     * itself (StampedCache: its TTL is the safety net, counted from when the copy was made). No user: one stamp for a copy
     * kept for everyone who sees the same (StampedCache's $forEveryone).
     */
    public function stamp(?User $user, int|string|null $board, ?Carbon $today = null, ?int $maxAge = self::STAMP_MAX_AGE): string
    {
        $parts = collect(self::STAMP_TABLES)->map(fn (string $sum, string $table) => str_contains($sum, '*')   // the pivots have no timestamps
            ? "SELECT COUNT(*) AS n, NULL AS u, SUM({$sum}) AS s FROM {$table}"
            : "SELECT COUNT(*) AS n, MAX(updated_at) AS u, SUM({$sum}) AS s FROM {$table}");
        $rows = DB::select($parts->implode(' UNION ALL '));

        return md5(json_encode([
            $rows, Cache::get('planning:version', 0),
            $user?->id, $board, ($today ?? today())->toDateString(), $maxAge ? intdiv(now()->getTimestamp(), $maxAge) : null,
        ]));
    }

    /**
     * The 15-second poll's answer as only what changed: each project of the board this user was last sent (by its ETag) has a
     * short hash; a project whose hash is the same is left out, one no longer there is listed in 'removed'. Without a copy for
     * that ETag (expired, another tab moved on, a first load) the whole board goes. The last few copies per user and board
     * are kept in one cache entry - a bounded number of rows, whatever the number of changes.
     *
     * @param  array  $root  build()'s answer, changed in place
     */
    public function sendOnlyChanges(array &$root, User $user, int|string|null $board, string $etag, ?string $had): void
    {
        $b = &$root['boards'][self::BOARD_ID];
        $vers = [];
        foreach ($b['tasks'] as $t) {
            $vers[$t['id']] = substr(md5(json_encode($t, JSON_UNESCAPED_UNICODE)), 0, 12);
        }
        $key = 'planning:sent:'.$user->id.':'.($board ?? 'main');
        $copies = Cache::get($key, []);
        $before = $had !== null ? ($copies[$had] ?? null) : null;
        unset($copies[$etag]);
        $copies[$etag] = $vers;
        CacheWrite::one($key, array_slice($copies, -4, null, true), now()->addHour());

        if (! is_array($before)) {
            return;
        }
        $b['tasks'] = array_values(array_filter($b['tasks'], fn ($t) => ($before[$t['id']] ?? null) !== $vers[$t['id']]));
        $b['removed'] = array_values(array_diff(array_keys($before), array_keys($vers)));
        $b['delta'] = true;
    }

    /** Something was saved / deleted: bump the board version once, when the request ends (cheap; a request saves many models). */
    public static function touch(): void
    {
        $app = app();
        if ($app->bound('planning.touched')) {
            return;
        }
        $app->instance('planning.touched', true);
        $app->terminating(function () use ($app) {
            // terminating callbacks stay registered (they run again on a later terminate() in tests / long-running workers)
            if (! $app->bound('planning.touched')) {
                return;
            }
            $app->forgetInstance('planning.touched');
            Cache::forever('planning:version', Str::random(12));
        });
    }

    /**
     * A date column as 'Y-m-d' straight from the row - the board reads thousands of these, and every read of a cast date
     * makes a new Carbon (most of the build time). Same value as ->format('Y-m-d'): Laravel does not shift dates on read.
     */
    private static function ymd(Model $m, string $key): ?string
    {
        $v = $m->getAttributes()[$key] ?? null;

        return $v === null || $v === '' ? null : substr((string) $v, 0, 10);
    }

    /** Whether a 'Y-m-d' due date is before $today - exactly as Carbon's lt() (a due date is that day at 00:00). */
    private static function before(string $due, Carbon $today): bool
    {
        return $due.' 00:00:00.000000' < $today->format('Y-m-d H:i:s.u');
    }
}
