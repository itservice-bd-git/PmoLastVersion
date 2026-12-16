<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Something worked out per project (Planning's entry, a production curve, ...) kept until that project changes: a change
 * to one project rebuilds that one, not the hundred around it (2026-12: whole-page caches were thrown away by every tick
 * anywhere, and building the page again took 1-4 s on the shared host).
 *
 * A copy is used only while
 *  - its project's fingerprint is what it was (prints(): counts / latest updated_at / id sums of every table a project's
 *    data lives in - one query for all projects),
 *  - the board-wide one too, when the copy reads shared data (departments, users, settings, ...: globalPrint()),
 *  - it is younger than AGE - the safety net for a change neither can see,
 *  - and the project's latest change is older than the second the copy was built (updated_at has whole seconds: a second
 *    edit within that second would leave the fingerprint as it was).
 *
 * One cache entry per name and project, holding the last few variants (another day, another range): overwritten in place,
 * so the number of entries stays bounded.
 */
class ProjectCopies
{
    /** Seconds a copy may be used at most, whatever the fingerprints say. */
    public const AGE = 300;

    /** variants kept per entry */
    private const VARIANTS = 3;

    /** the fingerprints read once inside together() */
    private static ?array $memo = null;

    private static int $depth = 0;

    /**
     * Several remember() calls of one piece of work read the fingerprints once (they are read fresh again afterwards).
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public static function together(callable $work): mixed
    {
        self::$depth++;
        try {
            return $work();
        } finally {
            if (--self::$depth === 0) {
                self::$memo = null;
            }
        }
    }

    /** Each project's rows: [table + joins to reach the project, the project id column, what to add up, has updated_at]. Soft-deleted rows count too. */
    private const PROJECT_TABLES = [
        ['projects p', 'p.id', 'p.id'],
        ['cabinets c', 'c.project_id', 'c.id'],
        ['cabinet_tasks t JOIN cabinets c ON c.id = t.cabinet_id', 'c.project_id', 't.id'],
        ['cabinet_subtasks s JOIN cabinet_tasks t ON t.id = s.cabinet_task_id JOIN cabinets c ON c.id = t.cabinet_id', 'c.project_id', 's.id'],
        ['cabinet_checklists k JOIN cabinet_subtasks s ON s.id = k.cabinet_subtask_id JOIN cabinet_tasks t ON t.id = s.cabinet_task_id JOIN cabinets c ON c.id = t.cabinet_id', 'c.project_id', 'k.id'],
        ['cabinet_checklist_status x JOIN cabinet_checklists k ON k.id = x.cabinet_checklist_id JOIN cabinet_subtasks s ON s.id = k.cabinet_subtask_id JOIN cabinet_tasks t ON t.id = s.cabinet_task_id JOIN cabinets c ON c.id = t.cabinet_id', 'c.project_id', 'x.id'],
        ['cabinet_subtask_pairs x JOIN cabinet_subtasks s ON s.id = x.cabinet_subtask_id JOIN cabinet_tasks t ON t.id = s.cabinet_task_id JOIN cabinets c ON c.id = t.cabinet_id', 'c.project_id', 'x.id'],
        ['activity_logs a', 'a.project_id', 'a.id'],
        ['comment_attachments x JOIN activity_logs a ON a.id = x.activity_log_id', 'a.project_id', 'x.id'],
        ['project_field_values x', 'x.project_id', 'x.id'],
        ['project_department_statuses x', 'x.project_id', 'x.id'],
        ['project_fats x', 'x.project_id', 'x.id'],
        ['fat_cabinet x JOIN project_fats f ON f.id = x.project_fat_id', 'f.project_id', 'x.id'],
        ['project_date_changes x', 'x.project_id', 'x.id'],
        ['project_deliveries x', 'x.project_id', 'x.id'],
        ['project_delivery_vehicles x JOIN project_deliveries d ON d.id = x.project_delivery_id', 'd.project_id', 'x.id'],
        ['delivery_cabinet x JOIN project_deliveries d ON d.id = x.project_delivery_id', 'd.project_id', 'x.id'],
        ['project_followers x', 'x.project_id', 'x.id'],
        // pivots without id / timestamps: a swap (detach one, attach another) still changes the sum
        ['project_user x', 'x.project_id', 'x.user_id', false],
        ['board_label_project x', 'x.project_id', 'x.board_label_id', false],
    ];

    /** Read by many projects' copies but belonging to none: any change here renews every copy that reads them. */
    private const GLOBAL_TABLES = [
        'departments', 'department_fields', 'department_field_options', 'department_links', 'department_user', 'board_labels',
        'board_statuses', 'boards', 'checklist_statuses', 'checklist_status_department', 'vehicles', 'users', 'job_types', 'teams',
        'cabinet_subtask_templates', 'cabinet_subtask_template_pairs', 'date_limit_rules', 'status_rules',
    ];

    /**
     * @template T
     *
     * @param  string  $name  what it is and whose (one entry per name and project)
     * @param  list<int>  $ids  the projects wanted
     * @param  string  $variant  what else the copy depends on (the day, a range ...): kept side by side, the last few
     * @param  callable(list<int>): array<int, T>  $build  the missing projects' copies, by project id (one left out: none)
     * @param  bool  $shared  whether the copies read the board-wide data (departments, users, settings ...)
     * @return array<int, T> by project id, in the order of $ids (the ones $build left out are left out)
     */
    public function remember(string $name, array $ids, string $variant, callable $build, bool $shared = true): array
    {
        if ($ids === []) {
            return [];
        }
        $prints = $this->prints();
        $global = $shared ? $this->globalPrint() : '';
        $key = fn (int $id) => 'pc:'.$name.':'.$id;
        $kept = Cache::many(array_map($key, $ids));
        $now = now()->getTimestamp();

        $out = $missing = [];
        foreach ($ids as $id) {
            $entry = $kept[$key($id)] ?? null;
            [$print, $latest] = [($prints[$id][0] ?? '').'|'.$global, $prints[$id][1] ?? ''];
            $copy = is_array($entry) && $entry['print'] === $print ? ($entry['v'][$variant] ?? null) : null;
            if ($copy !== null && $copy['time'] > $now - self::AGE && $latest < $copy['at']) {
                $out[$id] = $copy['value'];
            } else {
                $missing[$id] = $print;
            }
        }
        if ($missing) {
            [$at, $time] = [now()->format('Y-m-d H:i:s'), $now];   // taken before building: a change made meanwhile is not older than it
            $built = $build(array_keys($missing));
            $put = [];
            foreach ($missing as $id => $print) {
                if (! array_key_exists($id, $built)) {
                    continue;
                }
                $out[$id] = $built[$id];
                $entry = $kept[$key($id)] ?? null;
                $variants = is_array($entry) && $entry['print'] === $print ? $entry['v'] : [];
                unset($variants[$variant]);
                $variants[$variant] = ['at' => $at, 'time' => $time, 'value' => $built[$id]];
                $put[$key($id)] = ['print' => $print, 'v' => array_slice($variants, -self::VARIANTS, null, true)];
            }
            if ($put) {
                CacheWrite::many($put, now()->addDay());   // in batches MySQL takes; a failed write only loses the shortcut
            }
        }

        return array_replace(array_intersect_key(array_flip($ids), $out), $out);
    }

    /** @return array<int, array{0: string, 1: string}> project id => [fingerprint of everything its data is read from, its latest updated_at] (one query) */
    public function prints(): array
    {
        if (self::$depth > 0 && isset(self::$memo['prints'])) {
            return self::$memo['prints'];
        }
        $sql = collect(self::PROJECT_TABLES)->map(fn ($t, $i) => "SELECT {$t[1]} AS p, {$i} AS k, COUNT(*) AS n, "
            .(($t[3] ?? true) ? 'MAX('.explode(' ', $t[0])[1].'.updated_at)' : 'NULL')." AS u, SUM({$t[2]}) AS s FROM {$t[0]} GROUP BY {$t[1]}")
            ->implode(' UNION ALL ');
        $rows = $latest = [];
        foreach (DB::select($sql) as $r) {
            $rows[(int) $r->p][(int) $r->k] = $r->n.'/'.$r->u.'/'.$r->s;
            $latest[(int) $r->p] = max($latest[(int) $r->p] ?? '', (string) $r->u);
        }
        $prints = [];
        foreach ($rows as $id => $parts) {
            ksort($parts);
            $prints[$id] = [md5(json_encode($parts)), substr($latest[$id], 0, 19)];
        }
        if (self::$depth > 0) {
            self::$memo['prints'] = $prints;
        }

        return $prints;
    }

    public function globalPrint(): string
    {
        if (self::$depth > 0 && isset(self::$memo['global'])) {
            return self::$memo['global'];
        }
        $sql = collect(self::GLOBAL_TABLES)->map(fn ($t) => "SELECT COUNT(*) AS n, MAX(updated_at) AS u, SUM(id) AS s FROM {$t}")
            ->push('SELECT COUNT(*) AS n, MAX(updated_at) AS u, NULL AS s FROM app_settings')
            ->implode(' UNION ALL ');

        $print = md5(json_encode(DB::select($sql)));
        if (self::$depth > 0) {
            self::$memo['global'] = $print;
        }

        return $print;
    }
}
