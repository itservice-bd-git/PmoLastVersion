<?php

namespace App\Services;

use App\Models\CabinetSubtask;
use App\Models\Department;
use App\Models\Project;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * "สรุปงาน" (reports/today): per department, what came in on a day - or over a range of days - and what got done,
 * read at a glance (or from a screen on the wall). Read only. Which departments the viewer may see is decided by the caller with
 * DepartmentDashboard::scopeFor() and passed in as $departmentIds - this class never widens it.
 *
 *  - received      a Sub Task dispatched to the department in the range (assigned_at; moving it to another department
 *                  dispatches it again, so it counts for the department that holds it now)
 *  - completed     a Sub Task done in the range by the one done rule (CabinetSubtask::isDone()): the department pressed
 *                  "เสร็จงาน" (completed_at) or its checklist became complete (completed_date, timed by its last tick).
 *                  The earlier of the two is the day it was done, so a Sub Task is done on one day only.
 *  - new cabinets  cabinets (ตู้ / อุปกรณ์, by quantity) added to a project in the range; a department sees only those
 *                  it has work in. Not per department: a new cabinet's work is spread over many of them.
 *  - pending       the work it holds right now, not on a closed project: waiting (ASSIGNED), in progress (ACCEPTED /
 *                  IN_PROGRESS), and of those, overdue (due before today) - the same counts as the dashboard's "งานตามแผนก"
 *  - new work      ("มีงานเข้า") pending work nobody has opened from this page yet: cabinet_subtasks.is_active = 0 until
 *                  someone in its department's scope clicks it here (acknowledge()); then 1. Not tied to the range.
 * "ตู้" is the cabinets' quantity, as in ProductionReport.
 */
class DailyWork
{
    use Concerns\DailyWorkChart;
    use Concerns\DailyWorkFeed;
    use Concerns\DailyWorkProjects;

    /** one card per department (reports/today) */
    public const BY_DEPARTMENT = 'department';

    /** one card per project (reports/today/projects, DailyWorkProjects) */
    public const BY_PROJECT = 'project';

    /** one day shown: its small chart covers this many days, ending on it */
    public const CHART_DAYS_FOR_ONE_DAY = 7;

    /** "ความเคลื่อนไหว": the latest this many work events; new cabinets are listed besides */
    public const FEED_WORK_LIMIT = 40;

    /** "ความเคลื่อนไหว": at most this many new cabinets, newest first */
    public const FEED_NEW_CABINET_LIMIT = 200;

    /** "มีงานเข้า": per department, at most this many of the work not opened yet are listed, newest first */
    public const NEW_WORK_LIMIT = 30;

    public const EVENT_RECEIVED = 'received';

    public const EVENT_ACCEPTED = 'accepted';

    public const EVENT_STARTED = 'started';

    public const EVENT_COMPLETED = 'completed';

    public const EVENT_NEW_CABINET = 'new_cabinet';

    /** feed event type => the label on its tag */
    public const EVENT_LABELS = [
        self::EVENT_RECEIVED => 'งานเข้า',
        self::EVENT_ACCEPTED => 'รับงาน',
        self::EVENT_STARTED => 'เริ่มทำ',
        self::EVENT_COMPLETED => 'เสร็จ',
        self::EVENT_NEW_CABINET => 'ของเข้า',
    ];

    /** dispatched and not finished: what a department holds */
    private const PENDING_ASSIGNMENT_STATUSES = [
        CabinetSubtask::ASSIGNMENT_ASSIGNED,
        CabinetSubtask::ASSIGNMENT_ACCEPTED,
        CabinetSubtask::ASSIGNMENT_IN_PROGRESS,
    ];

    /**
     * @param  list<int>|null  $departmentIds  null = every department, [] = none
     * @param  Carbon  $firstDay  the first day shown
     * @param  Carbon|null  $lastDay  the last day shown (null = $firstDay only); the caller keeps it on or before today
     * @param  string  $by  self::BY_DEPARTMENT or self::BY_PROJECT: what each card (the "departments" rows) is
     * @param  int|null  $onlyProject  BY_PROJECT: work out that project's row only (the dashboard's project panel)
     */
    public function build(?array $departmentIds, Carbon $firstDay, ?Carbon $lastDay = null, ?Carbon $now = null, string $by = self::BY_DEPARTMENT, ?int $onlyProject = null): array
    {
        // the dashboard's panel asks for one project: every query below keeps to it (not the whole factory, then filtered)
        $this->onlyProject = $by === self::BY_PROJECT ? $onlyProject : null;
        try {
            return $this->summaryOf($departmentIds, $firstDay, $lastDay, $now, $by, $onlyProject);
        } finally {
            $this->onlyProject = null;
        }
    }

    /** the project the queries keep to (build's $onlyProject), null = all */
    private ?int $onlyProject = null;

    /** @see build() */
    private function summaryOf(?array $departmentIds, Carbon $firstDay, ?Carbon $lastDay, ?Carbon $now, string $by, ?int $onlyProject): array
    {
        $byProject = $by === self::BY_PROJECT;
        $now = ($now ?? now())->copy();
        $today = $now->copy()->startOfDay();
        $rangeStart = $firstDay->copy()->startOfDay();
        $rangeEnd = ($lastDay ?? $firstDay)->copy()->endOfDay();
        $lastDay = $rangeEnd->copy()->startOfDay();
        $dayCount = (int) $rangeStart->diffInDays($lastDay) + 1;
        $chartBars = $this->chartBars($rangeStart, $rangeEnd, $dayCount);
        $chartStart = $chartBars[0]['start']->copy()->min($rangeStart);   // one day: its chart starts a week before

        $departments = $departmentIds === [] ? collect() : Department::query()->where('is_active', true)
            ->when($departmentIds !== null, fn ($query) => $query->whereIn('id', $departmentIds))
            ->orderBy('name')->get(['id', 'name', 'color', 'icon']);
        $shownDepartmentIds = $departments->pluck('id')->all();

        $movedSubtasks = $this->movedSubtasks($shownDepartmentIds, $chartStart, $rangeEnd);
        $receivedSubtasks = $movedSubtasks->filter(fn ($subtask) => $subtask->assigned_at && $subtask->assigned_at->between($chartStart, $rangeEnd));
        $completions = $movedSubtasks
            ->map(fn ($subtask) => ['subtask' => $subtask, 'completed' => $this->completion($subtask)])
            ->filter(fn ($completion) => $completion['completed'] && $completion['completed']['at']->between($chartStart, $rangeEnd));
        $newCabinets = $this->newCabinets($departmentIds, $shownDepartmentIds, $rangeStart, $rangeEnd);
        $pendingSubtasks = $this->pendingSubtasks($shownDepartmentIds, $byProject);

        // asked for every project and every bar of its chart: each Sub Task's time read once, as whole seconds (the column's
        // own precision), not a date object made again on every ask (2026-12-16: a quarter of สรุปงานรายโครงการ's build).
        // Inclusive at both ends, as between(): a whole second t is in [start, end] when ceil(start) <= t <= floor(end).
        $receivedAt = [];
        $completedAt = [];
        $within = fn (Carbon $start, Carbon $end) => [$start->getTimestamp() + ($start->micro > 0 ? 1 : 0), $end->getTimestamp()];
        $receivedBetween = function (Collection $subtasks, Carbon $start, Carbon $end) use (&$receivedAt, $within) {
            [$from, $to] = $within($start, $end);

            return $subtasks->filter(function ($subtask) use (&$receivedAt, $from, $to) {
                $at = $receivedAt[$subtask->id] ??= $subtask->assigned_at->getTimestamp();

                return $at >= $from && $at <= $to;
            });
        };
        $completedBetween = function (Collection $completions, Carbon $start, Carbon $end) use (&$completedAt, $within) {
            [$from, $to] = $within($start, $end);

            return $completions->filter(function ($completion) use (&$completedAt, $from, $to) {
                $at = $completedAt[$completion['subtask']->id] ??= $completion['completed']['at']->getTimestamp();

                return $at >= $from && $at <= $to;
            })->map(fn ($completion) => $completion['subtask']);
        };

        // each department's work, grouped once (not filtered again for every department)
        $receivedBy = $receivedSubtasks->groupBy('department_id');
        $completedBy = $completions->groupBy(fn ($completion) => $completion['subtask']->department_id);
        $pendingBy = $pendingSubtasks->groupBy('department_id');
        $departmentRows = $departments->map(function (Department $department) use (
            $receivedBy, $completedBy, $pendingBy, $chartBars, $rangeStart, $rangeEnd, $today, $receivedBetween, $completedBetween, $byProject
        ) {
            $received = $receivedBy->get($department->id, collect());
            $completed = $completedBy->get($department->id, collect());
            $pending = $pendingBy->get($department->id, collect());
            $receivedInRange = $receivedBetween($received, $rangeStart, $rangeEnd);
            $completedInRange = $completedBetween($completed, $rangeStart, $rangeEnd);
            $waitingCount = $pending->where('assignment_status', CabinetSubtask::ASSIGNMENT_ASSIGNED)->count();

            $row = [
                'id' => $department->id,
                'name' => (string) $department->name,
                'icon' => (string) $department->icon,
                'received' => $receivedInRange->count(),
                'receivedCabinets' => $this->cabinetQuantity($receivedInRange),
                'completed' => $completedInRange->count(),
                'completedCabinets' => $this->cabinetQuantity($completedInRange),
                'waiting' => $waitingCount,
                'inProgress' => $pending->count() - $waitingCount,
                'overdue' => $pending->filter(fn ($subtask) => $subtask->isLateOn($today))->count(),
                'pending' => $pending->count(),
                'unacknowledged' => $pending->filter(fn ($subtask) => ! $subtask->is_active)->count(),
                // the department's own chart: its cards only (by project, the rows are the projects': only the totals are read)
                'chart' => $byProject ? [] : array_map(fn ($bar) => [
                    'date' => $bar['start']->format('Y-m-d'),
                    'shortLabel' => $bar['shortLabel'],
                    'label' => $bar['label'],
                    'isHighlighted' => $bar['isHighlighted'],
                    'received' => $receivedBetween($received, $bar['start'], $bar['end'])->count(),
                    'completed' => $completedBetween($completed, $bar['start'], $bar['end'])->count(),
                ], $chartBars),
            ];
            $row['isQuiet'] = $row['received'] + $row['completed'] + $row['pending'] === 0;

            return $row;
        });

        // departments with work first, each group in name order, so cards stay put between refreshes
        $departmentRows = $departmentRows->sortBy(fn ($row) => [$row['isQuiet'] ? 1 : 0, $row['name']])->values();
        $departmentNames = $departments->pluck('name', 'id');
        $rows = $byProject
            ? $this->projectRows($departmentIds, $departmentNames, $receivedSubtasks, $completions, $pendingSubtasks, $chartBars, $rangeStart, $rangeEnd, $today, $receivedBetween, $completedBetween, $onlyProject)
            : $departmentRows;
        [$feed, $workEventCount] = $this->feed($movedSubtasks, $newCabinets, $rangeStart, $rangeEnd, $dayCount > 1);
        $shiftRange = fn (int $days) => [
            'from' => $rangeStart->copy()->addDays($days)->format('Y-m-d'),
            'to' => $lastDay->copy()->addDays($days)->format('Y-m-d'),
        ];
        $chartValues = $rows->flatMap(fn ($row) => array_merge(array_column($row['chart'], 'received'), array_column($row['chart'], 'completed')));

        return [
            'range' => [
                'from' => $rangeStart->format('Y-m-d'),
                'to' => $lastDay->format('Y-m-d'),
                'dayCount' => $dayCount,
                'label' => $this->rangeLabel($rangeStart, $lastDay),
                'isLive' => $lastDay->isSameDay($now),                         // ends today: keep it live
                'isToday' => $dayCount === 1 && $rangeStart->isSameDay($now),
                'previous' => $shiftRange(-$dayCount),                          // the same length, just before / after
                'next' => $lastDay->copy()->addDays($dayCount)->lte($now) ? $shiftRange($dayCount) : null,
                'chartLabel' => $this->chartLabel($dayCount, $chartBars[0]['unit']),
            ],
            'by' => $by,
            'today' => $now->format('Y-m-d'),
            'updatedAt' => $now->format('H:i:s'),
            'totals' => [
                'received' => $departmentRows->sum('received'),
                'receivedCabinets' => $this->cabinetQuantity($receivedBetween($receivedSubtasks, $rangeStart, $rangeEnd)),
                'completed' => $departmentRows->sum('completed'),
                'completedCabinets' => $this->cabinetQuantity($completedBetween($completions, $rangeStart, $rangeEnd)),
                'newCabinetQuantity' => (int) $newCabinets->sum(fn ($cabinet) => max(1, (int) $cabinet->quantity)),
                'newCabinetCount' => $newCabinets->count(),
                'newCabinetProjectCount' => $newCabinets->unique('project_id')->count(),
                'waiting' => $departmentRows->sum('waiting'),
                'inProgress' => $departmentRows->sum('inProgress'),
                'overdue' => $departmentRows->sum('overdue'),
                'pending' => $departmentRows->sum('pending'),
                'unacknowledged' => $departmentRows->sum('unacknowledged'),
                'activeDepartmentCount' => $departmentRows->filter(fn ($row) => $row['received'] + $row['completed'] > 0)->count(),
                'activeProjectCount' => $byProject ? $rows->filter(fn ($row) => $row['received'] + $row['completed'] > 0)->count() : null,
            ],
            'chartMax' => max(1, (int) $chartValues->max()),
            'departments' => $rows->all(),   // the cards: departments, or projects (by)
            'departmentNames' => $departmentNames->map(fn ($name) => (string) $name)->all(),
            'feed' => $feed,
            'workEventCount' => $workEventCount,
            'newWork' => $byProject ? [] : $this->newWork($shownDepartmentIds),   // only สรุปงาน has "มีงานเข้า" (not สรุปงานรายโครงการ, nor its panel)
        ];
    }

    /**
     * Someone opened work that came in: it is seen ("มีงานเข้า" goes away) for everyone. Only work within the viewer's
     * department scope, and not on a closed project (read only). A plain update: no activity log, updated_at untouched.
     *
     * @param  list<int>|null  $departmentIds  the viewer's scope (null = every department)
     * @return bool false = not the viewer's work, gone, or on a closed project
     */
    public function acknowledge(?array $departmentIds, int $subtaskId): bool
    {
        $subtask = CabinetSubtask::query()
            ->whereKey($subtaskId)
            ->whereNotNull('department_id')
            ->when($departmentIds !== null, fn ($query) => $query->whereIn('department_id', $departmentIds))
            ->whereHas('cabinetTask.cabinet.project', fn ($query) => $query->whereNotIn('status', Project::LOCKED_STATUSES))
            ->first(['id', 'is_active']);
        if (! $subtask) {
            return false;
        }
        if (! $subtask->is_active) {
            CabinetSubtask::query()->whereKey($subtask->id)->toBase()->update(['is_active' => true]);
        }

        return true;
    }
}
