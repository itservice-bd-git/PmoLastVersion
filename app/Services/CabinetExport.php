<?php

namespace App\Services;

use App\Models\Cabinet;
use App\Models\CabinetSubtask;
use App\Models\CabinetTask;
use App\Models\Project;
use App\Models\ProjectDelivery;
use App\Models\ProjectFat;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * "ดาวน์โหลดตู้ (CSV)" on the project list, as a tree: a โครงการ row, under it a ตู้ row per cabinet, under each a Task
 * row per Task and under each Task a Sub Task row per Sub Task - only the kinds of row ticked in the box's "แถวที่ต้องการ"
 * (rows[]: project / cabinet / task / subtask; none = โครงการ and ตู้), so ticking Sub Task alone gives just those rows.
 * Every row carries its parents' names (Project No., ชื่อโครงการ, ลูกค้า, ทีมขาย, MO No., ชื่อตู้, Task), so it still
 * says whose it is on its own or when sorted or filtered in Excel. The projects are the ones the list shows (ProjectList::query - the same search /
 * status / priority / team / due filters and visibility).
 *
 * Narrowed by the download box:
 * - Task and Sub Task: each by name(s) and status (ยังไม่เสร็จ / เลยกำหนด / a step). A cabinet stays when one of its Tasks
 *   matches - and, with a Sub Task condition too, holds a matching Sub Task (a Sub Task condition alone: any Task holding
 *   one); only the matching Tasks / Sub Tasks get rows (no condition on a level: all of it). A project with no cabinet
 *   left is left out;
 * - the cabinet's own status (or late), its due date from / to, shipped or not (a round holding it has gone out).
 */
class CabinetExport
{
    public const HEADERS = [
        'แถว', 'Project No.', 'ชื่อโครงการ', 'ลูกค้า', 'ทีมขาย', 'MO No.', 'ชื่อตู้', 'Task', 'Sub Task', 'แผนก', 'ผู้รับผิดชอบ',
        'ประเภทตู้', 'ขนาด', 'จำนวน', 'สถานะ', 'วันเริ่ม', 'กำหนดเสร็จ', 'เลยกำหนด (วัน)', 'ความคืบหน้า',
        'วัน FAT', 'ผล FAT', 'รอบส่ง', 'วันส่ง', 'สถานะการส่ง', 'หมายเหตุ',
    ];

    /** The kinds of row the file may hold (the box's "แถวที่ต้องการ"), and the ones ticked to start with. */
    public const ROWS = ['project' => 'โครงการ', 'cabinet' => 'ตู้', 'task' => 'Task', 'subtask' => 'Sub Task'];

    public const DEFAULT_ROWS = ['project', 'cabinet'];

    /**
     * How the file is laid out (the box's "รูปแบบไฟล์"): รายงาน = each project a heading line, its own column titles, its
     * cabinets / work under it, a blank line before the next (to read or print); ตาราง = one header, every row carrying
     * its parents' names (to filter / sort / pivot in Excel).
     */
    public const LAYOUTS = ['report' => 'รายงาน จัดกลุ่มตามโครงการ', 'table' => 'ตาราง สำหรับกรองใน Excel'];

    /** Status choices of the download box, ahead of each level's own (CabinetTask::$statuses, CabinetSubtask::$assignmentStatuses). */
    public const STATES = ['open' => 'ยังไม่เสร็จ', 'late' => 'เลยกำหนด และยังไม่เสร็จ'];

    public function __construct(private ProjectList $list) {}

    public static function rules(): array
    {
        return [
            'layout' => ['nullable', 'in:'.implode(',', array_keys(self::LAYOUTS))],
            'rows' => ['nullable', 'array'],
            'rows.*' => ['in:'.implode(',', array_keys(self::ROWS))],
            'st_names' => ['nullable', 'array', 'max:100'],
            'st_names.*' => ['string', 'max:255'],
            'st_status' => ['nullable', 'in:'.implode(',', array_merge(array_keys(self::STATES), array_keys(CabinetSubtask::$assignmentStatuses)))],
            't_names' => ['nullable', 'array', 'max:100'],
            't_names.*' => ['string', 'max:255'],
            't_status' => ['nullable', 'in:'.implode(',', array_merge(array_keys(self::STATES), array_keys(CabinetTask::$statuses)))],
            'cab_status' => ['nullable', 'in:not_started,in_progress,completed,on_hold,late,open'],
            'cab_from' => ['nullable', 'date_format:Y-m-d'],
            'cab_to' => ['nullable', 'date_format:Y-m-d'],   // before cab_from: the two are swapped
            'shipped' => ['nullable', 'in:yes,no'],
        ];
    }

    /**
     * The Task and Sub Task names to pick from: every name in use, A-Z. A name that is a Sub Task's too (a Task holding a
     * Sub Task of its own name, e.g. ส่งมอบ / DELIVERY) is offered under Sub Task only, not twice.
     */
    public static function names(): array
    {
        $names = fn (string $model) => $model::query()->whereNotNull('name')->distinct()->orderBy('name')->pluck('name')
            ->map(fn ($n) => trim($n))->filter()->unique()->values();
        $key = fn (string $n) => mb_strtolower(preg_replace('/\s+/u', '', $n));
        $subtasks = $names(CabinetSubtask::class);
        $taken = $subtasks->map($key)->flip();

        return ['tasks' => $names(CabinetTask::class)->reject(fn ($n) => $taken->has($key($n)))->values(), 'subtasks' => $subtasks];
    }

    /** The download as the box asked: [file rows, header row - empty for the report, whose titles are under each project]. */
    public function download(Request $request): array
    {
        $f = $request->validate(self::rules());
        if (($f['layout'] ?? 'report') === 'report') {
            return [$this->report($request), []];
        }
        // ตาราง: whose row it is, then the same columns as the report
        $cols = array_merge(['แถว', 'Project No.', 'ชื่อโครงการ'], self::columns(array_flip(($f['rows'] ?? []) ?: self::DEFAULT_ROWS)));
        $at = array_flip(self::HEADERS);

        return [$this->rows($request)->map(fn ($r) => array_map(fn ($h) => $r[$at[$h]], $cols)), $cols];
    }

    /**
     * The columns of the file (the users' pick, 9/12/2569): MO No., ชื่อตู้, วันเริ่ม, กำหนดเสร็จ, ขนาด, จำนวน, สถานะ -
     * with the Task / Sub Task name when those rows are in it, so a work row says what it is. Each row's dates are its
     * own: the cabinet's กำหนดเสร็จ (as on its page), a Sub Task's, a Task's (or the span of its Sub Tasks - taskDates()).
     */
    public static function columns(array $want): array
    {
        return array_merge(
            ['MO No.', 'ชื่อตู้'],
            isset($want['task']) || isset($want['subtask']) ? ['Task'] : [],
            isset($want['subtask']) ? ['Sub Task'] : [],
            ['วันเริ่ม', 'กำหนดเสร็จ', 'ขนาด', 'จำนวน', 'สถานะ'],
        );
    }

    /**
     * The รายงาน layout: per project a heading line (โครงการ …, its customer, team, status, due date, how many cabinets),
     * the column titles, then its rows - a parent's columns left blank under its own row (MO / ชื่อตู้ under the ตู้ row,
     * Task under the Task row), filled when that row is not in the file - and a blank line. The columns: columns().
     */
    public function report(Request $request): Collection
    {
        $want = array_flip(($request->validate(self::rules())['rows'] ?? []) ?: self::DEFAULT_ROWS);
        $at = array_flip(self::HEADERS);
        $cols = self::columns($want);
        $only = count($want) === 1 && isset($want['project']);   // just the headings

        $out = collect();
        foreach ($this->rows($request, withProjects: true) as $r) {
            $v = fn (string $h) => (string) $r[$at[$h]];
            if ($r[0] === 'โครงการ') {
                if ($out->isNotEmpty() && ! $only) {
                    $out->push([]);
                }
                $late = $v('เลยกำหนด (วัน)');
                $out->push([implode('  |  ', array_filter([
                    'โครงการ '.$v('Project No.').'  '.$v('ชื่อโครงการ'),
                    $v('ลูกค้า') !== '' ? 'ลูกค้า: '.$v('ลูกค้า') : '',
                    $v('ทีมขาย'),
                    'สถานะ: '.$v('สถานะ'),
                    $v('กำหนดเสร็จ') !== '' ? 'กำหนดส่ง '.$v('กำหนดเสร็จ').($late !== '' ? ' (เลย '.$late.' วัน)' : '') : 'ยังไม่มีกำหนดส่ง',
                    $v('จำนวน'),
                ]))]);
                if (! $only) {
                    $out->push($cols);
                }

                continue;
            }
            $show = fn (string $h) => match ($h) {
                'MO No.', 'ชื่อตู้' => $r[0] === 'ตู้' || ! isset($want['cabinet']),
                'Task' => $r[0] === 'Task' || ($r[0] === 'Sub Task' && ! isset($want['task'])),
                default => true,
            };
            $out->push(array_map(fn ($h) => $show($h) ? $r[$at[$h]] : '', $cols));
        }

        return $out;
    }

    /** @return Collection<int, array> the ตาราง rows: each project, as the list orders them, followed by its cabinets (and their work) */
    public function rows(Request $request, bool $withProjects = false): Collection
    {
        $f = $request->validate(self::rules());
        if (($f['cab_from'] ?? null) && ($f['cab_to'] ?? null) && $f['cab_from'] > $f['cab_to']) {
            [$f['cab_from'], $f['cab_to']] = [$f['cab_to'], $f['cab_from']];
        }
        foreach (['st_names', 't_names'] as $k) {
            $f[$k] = array_values(array_filter(array_map('trim', $f[$k] ?? [])));
        }
        $byWork = $f['t_names'] || ($f['t_status'] ?? null) || $f['st_names'] || ($f['st_status'] ?? null);
        $want = array_flip(($f['rows'] ?? []) ?: self::DEFAULT_ROWS);
        if ($withProjects) {
            $want['project'] = true;
        }
        $today = today();

        $projects = $this->list->ordered($this->list->query($request))
            ->with(['team:id,name', 'fats', 'deliveries',
                'cabinets' => fn ($q) => $q->orderBy('sequence')->orderBy('id'),
                'cabinets.tasks.subtasks.department:id,name', 'cabinets.tasks.subtasks.owner:id,name'])
            ->get();

        return $projects->flatMap(function (Project $p) use ($f, $byWork, $want, $today) {
            $cabinets = $p->cabinets
                ->filter(fn (Cabinet $c) => $this->keeps($c, $f, $today))
                ->map(fn (Cabinet $c) => ['cabinet' => $c, 'ship' => $this->shipment($p, $c), 'work' => $this->work($c, $f, $today)])
                ->filter(fn ($c) => match ($f['shipped'] ?? null) {
                    'yes' => $c['ship']['out'],
                    'no' => ! $c['ship']['out'],
                    default => true,
                })
                ->filter(fn ($c) => ! $byWork || $c['work']->isNotEmpty());

            if ($cabinets->isEmpty() && ($byWork || $this->narrowsCabinets($f))) {
                return [];
            }

            $rows = isset($want['project']) ? [$this->projectRow($p, $cabinets->count(), $today)] : [];
            foreach ($cabinets as $c) {
                if (isset($want['cabinet'])) {
                    $rows[] = $this->cabinetRow($p, $c['cabinet'], $c['ship'], $today);
                }
                foreach (isset($want['task']) || isset($want['subtask']) ? $c['work'] : [] as [$task, $subtasks]) {
                    if (isset($want['task'])) {
                        $rows[] = $this->taskRow($p, $c['cabinet'], $task, $today);
                    }
                    foreach (isset($want['subtask']) ? $subtasks : [] as $sub) {
                        $rows[] = $this->subtaskRow($p, $c['cabinet'], $task, $sub, $today);
                    }
                }
            }

            return $rows;
        })->values();
    }

    private function narrowsCabinets(array $f): bool
    {
        return (bool) (($f['cab_status'] ?? null) || ($f['cab_from'] ?? null) || ($f['cab_to'] ?? null) || ($f['shipped'] ?? null));
    }

    private function keeps(Cabinet $c, array $f, Carbon $today): bool
    {
        $status = $f['cab_status'] ?? null;
        if ($status === 'late' && ! $c->is_overdue) {
            return false;
        }
        if ($status === 'open' && $c->status === Cabinet::STATUS_COMPLETED) {
            return false;
        }
        if ($status && ! in_array($status, ['late', 'open'], true) && $c->status !== $status) {
            return false;
        }
        if (($from = $f['cab_from'] ?? null) && (! $c->due_date || $c->due_date->lt($from))) {
            return false;
        }

        return ! (($to = $f['cab_to'] ?? null) && (! $c->due_date || $c->due_date->gt($to)));
    }

    /**
     * The cabinet's Tasks that match the Task condition, each with its Sub Tasks that match the Sub Task condition:
     * [[task, subtasks], ...]. With a Sub Task condition a Task without a matching one drops out. No condition on a
     * level: all of that level.
     */
    private function work(Cabinet $c, array $f, Carbon $today): Collection
    {
        $bySub = $f['st_names'] || ($f['st_status'] ?? null);

        return $c->tasks
            ->filter(fn (CabinetTask $t) => ! $f['t_names'] || in_array(trim((string) $t->name), $f['t_names'], true))
            ->filter(fn (CabinetTask $t) => match ($f['t_status'] ?? null) {
                null => true,
                'open' => $t->status !== CabinetTask::STATUS_COMPLETED,
                'late' => $this->taskLate($t, $today),
                default => $t->status === $f['t_status'],
            })
            ->map(fn (CabinetTask $t) => [$t, $bySub ? $this->subtasks($t, $f, $today) : $t->subtasks])
            ->filter(fn ($w) => ! $bySub || $w[1]->isNotEmpty())
            ->values();
    }

    private function subtasks(CabinetTask $t, array $f, Carbon $today): Collection
    {
        return $t->subtasks
            ->filter(fn (CabinetSubtask $s) => ! $f['st_names'] || in_array(trim((string) $s->name), $f['st_names'], true))
            ->filter(fn (CabinetSubtask $s) => match ($f['st_status'] ?? null) {
                null => true,
                'open' => ! $s->isDone(),
                'late' => $s->isLateOn($today),
                CabinetSubtask::ASSIGNMENT_COMPLETED => $s->isDone(),
                default => ! $s->isDone() && $s->assignment_status === $f['st_status'],
            })
            ->values();
    }

    private function taskLate(CabinetTask $t, Carbon $today): bool
    {
        $due = $this->taskDates($t)[1];

        return $due && $due->lt($today) && $t->status !== CabinetTask::STATUS_COMPLETED;
    }

    /**
     * A Task's start and due: its own, or - as almost no Task has dates of its own (the Sub Tasks carry them) - the span of
     * its Sub Tasks: the earliest start, the latest due.
     */
    private function taskDates(CabinetTask $t): array
    {
        return [
            $t->start_date ?? $t->subtasks->pluck('start_date')->filter()->min(),
            $t->due_date ?? $t->subtasks->pluck('due_date')->filter()->max(),
        ];
    }

    /**
     * The cabinet's delivery: the furthest-along round that holds it (no cabinets picked = the whole project), and whether
     * it has gone out (left the factory or arrived).
     */
    private function shipment(Project $p, Cabinet $c): array
    {
        $order = array_flip(ProjectDelivery::STATUSES);
        $round = $p->deliveries
            ->filter(fn (ProjectDelivery $d) => $this->holds($d->cabinet_ids, $c))
            ->sortByDesc(fn (ProjectDelivery $d) => [$order[$d->status] ?? 0, $d->round])
            ->first();

        return ['round' => $round, 'out' => $round && in_array($round->status, [ProjectDelivery::DEPARTED, ProjectDelivery::DELIVERED], true)];
    }

    private function holds(?array $ids, Cabinet $c): bool
    {
        return ! $ids || in_array($c->id, array_map('intval', $ids), true);
    }

    /** A row of HEADERS from the cells given by name (the rest blank). */
    private function row(array $cells): array
    {
        static $at = null;
        $at ??= array_flip(self::HEADERS);
        $row = array_fill(0, count(self::HEADERS), '');
        foreach ($cells as $header => $value) {
            $row[$at[$header]] = $value ?? '';
        }

        return $row;
    }

    /** The names of a row's parents, which every row carries. */
    private function whose(Project $p, ?Cabinet $c = null, ?CabinetTask $t = null): array
    {
        return [
            'Project No.' => $p->project_no, 'ชื่อโครงการ' => $p->project_name, 'ลูกค้า' => $p->customer_name, 'ทีมขาย' => $p->team?->name,
            'MO No.' => $c?->mo_no, 'ชื่อตู้' => $c?->cabinet_name, 'Task' => $t ? trim((string) $t->name) : null,
        ];
    }

    private function lateDays(?Carbon $due, bool $late, Carbon $today): int|string
    {
        return $late ? (int) $due->diffInDays($today) : '';
    }

    private function projectRow(Project $p, int $cabinets, Carbon $today): array
    {
        $late = $p->due_date && $p->due_date->lt($today) && ! in_array($p->status, Project::LOCKED_STATUSES, true);

        return $this->row(['แถว' => 'โครงการ'] + $this->whose($p) + [
            'จำนวน' => $cabinets.' ตู้',
            'สถานะ' => Project::$statuses[$p->status] ?? $p->status,
            'วันเริ่ม' => $p->start_date?->thaiDate(), 'กำหนดเสร็จ' => $p->due_date?->thaiDate(),
            'เลยกำหนด (วัน)' => $this->lateDays($p->due_date, $late, $today),
            'ความคืบหน้า' => (int) $p->production_progress.'%',
        ]);
    }

    private function cabinetRow(Project $p, Cabinet $c, array $ship, Carbon $today): array
    {
        $fat = $p->fats->filter(fn (ProjectFat $f) => $this->holds($f->cabinet_ids, $c))->sortByDesc('round')->first();
        $d = $ship['round'];

        return $this->row(['แถว' => 'ตู้'] + $this->whose($p, $c) + [
            'ประเภทตู้' => $c->cabinet_type, 'ขนาด' => $c->size, 'จำนวน' => $c->quantity,
            'สถานะ' => Cabinet::$statuses[$c->status] ?? $c->status,
            'วันเริ่ม' => $c->start_date?->thaiDate(), 'กำหนดเสร็จ' => $c->due_date?->thaiDate(),
            'เลยกำหนด (วัน)' => $this->lateDays($c->due_date, $c->is_overdue, $today),
            'ความคืบหน้า' => (int) $c->progress.'%',
            'วัน FAT' => $fat?->fat_date?->thaiDate(),
            'ผล FAT' => $fat ? (ProjectFat::STATUS_LABELS[$fat->status] ?? $fat->status) : '',
            'รอบส่ง' => $d ? 'รอบ '.$d->round : '',
            'วันส่ง' => $d?->delivery_date?->thaiDate(),
            'สถานะการส่ง' => $d ? ProjectDelivery::statusName($d->status) : 'ยังไม่มีรอบส่ง',
            'หมายเหตุ' => $c->remark,
        ]);
    }

    private function taskRow(Project $p, Cabinet $c, CabinetTask $t, Carbon $today): array
    {
        [$start, $due] = $this->taskDates($t);

        return $this->row(['แถว' => 'Task'] + $this->whose($p, $c, $t) + [
            'สถานะ' => CabinetTask::$statuses[$t->status] ?? $t->status,
            'วันเริ่ม' => $start?->thaiDate(), 'กำหนดเสร็จ' => $due?->thaiDate(),
            'เลยกำหนด (วัน)' => $this->lateDays($due, $this->taskLate($t, $today), $today),
            'ความคืบหน้า' => (int) $t->progress.'%',
            'หมายเหตุ' => $t->remark,
        ]);
    }

    private function subtaskRow(Project $p, Cabinet $c, CabinetTask $t, CabinetSubtask $s, Carbon $today): array
    {
        return $this->row(['แถว' => 'Sub Task'] + $this->whose($p, $c, $t) + [
            'Sub Task' => trim((string) $s->name), 'แผนก' => $s->department?->name, 'ผู้รับผิดชอบ' => $s->owner?->name,
            'สถานะ' => $s->isDone() ? CabinetSubtask::$assignmentStatuses[CabinetSubtask::ASSIGNMENT_COMPLETED] : $s->assignment_status_label,
            'วันเริ่ม' => $s->start_date?->thaiDate(), 'กำหนดเสร็จ' => $s->due_date?->thaiDate(),
            'เลยกำหนด (วัน)' => $this->lateDays($s->due_date, $s->isLateOn($today), $today),
            'ความคืบหน้า' => (int) $s->progress.'%',
            'หมายเหตุ' => $s->remark,
        ]);
    }
}
