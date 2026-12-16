<?php

namespace App\Services;

use App\Models\Cabinet;
use App\Models\CabinetChecklist;
use App\Models\CabinetSubtask;
use App\Models\Project;
use App\Models\User;
use App\Support\ThaiDate;
use Illuminate\Support\Carbon;

/**
 * "ความคืบหน้าสัปดาห์นี้" on the ภาพรวมผู้บริหาร tab: every project on the week's board (PmWeek, the สัปดาห์นี้ tab)
 * and how much of it was made during the week - its production % on Monday 00:00 against now (or the week's end),
 * the Checklist items ticked, the Sub Tasks and cabinets finished, and the departments that did the work.
 *
 * Production % at a moment is worked out again from the Checklist's tick times, by ProgressService's own rollup
 * (Checklist → Sub Task → Task → Cabinet, a built and packed cabinet = 100%). An item ticked then unticked later counts
 * as not done; a Sub Task without a Checklist keeps its % unless it was finished in the week.
 */
class WeekProgress
{
    public function __construct(private PmWeek $pmWeek) {}

    /** @param int $offset 0 = this week, -1 = last week (no later: a week to come has done nothing yet) */
    public function build(User $user, int $offset = 0, ?Carbon $now = null): array
    {
        $now ??= now();
        $offset = max(-8, min(0, $offset));
        $from = $now->copy()->startOfDay()->startOfWeek(Carbon::MONDAY)->addWeeks($offset);
        $end = $from->copy()->addWeek();
        $until = $now->lt($end) ? $now->copy() : $end;

        // the projects on that week's board, one entry each (its งานผลิต card when it has one, else its FAT card)
        $board = $this->pmWeek->build($user, false, $now, $offset)['board'];
        $cards = collect($board['days'])->flatMap(fn ($d) => $d['items'])->merge($board['pending'])
            ->sortBy(fn ($c) => $c['kind'] === 'work' ? 0 : 1)->unique('projectId')->keyBy('projectId');

        $projects = Project::whereIn('id', $cards->keys())
            ->with(['projectManager:id,name', 'cabinets.tasks.subtasks.department:id,name',
                'cabinets.tasks.subtasks.checklists:id,cabinet_subtask_id,name,is_completed,completed_at'])
            ->get();

        // each item read once - ticked or not, when (unix time), its delivery step: cabinetAt asks for every cabinet twice and
        // the rows again, and a cast / date object / name match on every ask was most of the build (2026-12-14, 2026-12-16)
        $this->items = [];
        foreach ($projects->flatMap->cabinets->flatMap->tasks->flatMap->subtasks->flatMap->checklists as $i) {
            $raw = $i->getAttributes()['completed_at'] ?? null;
            $this->items[$i->id] = [
                'done' => (bool) $i->is_completed,
                'at' => $raw === null || $raw === '' ? null : $i->completed_at->getTimestamp(),
                'step' => DeliveryChecklist::stepOf($i->name),
            ];
        }
        // ticked in [from, until): whole seconds, so from rounds up and until too (until may be "now", with its microseconds)
        $fromAt = $from->getTimestamp() + ($from->micro > 0 ? 1 : 0);
        $untilAt = $until->getTimestamp() + ($until->micro > 0 ? 1 : 0);

        $rows = $projects->map(function (Project $p) use ($cards, $from, $until, $fromAt, $untilAt) {
            $card = $cards[$p->id];
            $cabs = $p->cabinets;
            $items = $cabs->flatMap->tasks->flatMap(fn ($t) => $t->subtasks->flatMap(fn (CabinetSubtask $s) => $s->checklists->each->setRelation('subtask', $s)));
            $ticked = $items->filter(function (CabinetChecklist $c) use ($fromAt, $untilAt) {
                $i = $this->items[$c->id];

                return $i['done'] && $i['at'] !== null && $i['at'] >= $fromAt && $i['at'] < $untilAt;
            });
            // by id: intersect() on these compares whole models as JSON, their Sub Task and its list included
            // (2026-12-14: ~30 s for the 32 projects of a week)
            $tickedIds = $ticked->pluck('id')->flip();
            $before = $cabs->mapWithKeys(fn (Cabinet $c) => [$c->id => $this->cabinetAt($c, $from)]);
            $after = $cabs->mapWithKeys(fn (Cabinet $c) => [$c->id => $this->cabinetAt($c, $until)]);
            $start = $cabs->isEmpty() ? 0 : (int) round($before->avg());
            $now = $cabs->isEmpty() ? 0 : (int) round($after->avg());

            return [
                'id' => $p->id, 'no' => $p->project_no, 'name' => $p->project_name, 'url' => route('projects.show', $p),
                'pm' => $p->projectManager?->name, 'jobType' => $card['jobType'] ?? null,
                'tag' => $card['tag'], 'ev' => $card['ev'], 'when' => $card['when'],
                'start' => $start, 'now' => $now, 'added' => max(0, $now - $start),
                'ticks' => $ticked->count(),
                'subtasksDone' => $cabs->flatMap->tasks->flatMap->subtasks
                    ->filter(fn (CabinetSubtask $s) => $s->isDone() && $s->completed_at && $s->completed_at->gte($from) && $s->completed_at->lt($until))->count(),
                'cabinetsDone' => $cabs->filter(fn (Cabinet $c) => $before[$c->id] < 100 && $after[$c->id] >= 100)->count(),
                'cabinets' => $cabs->count(), 'cabinetsMade' => $after->filter(fn ($v) => $v >= 100)->count(),
                'departments' => $ticked->groupBy(fn ($c) => $c->subtask->department?->name ?? 'ยังไม่จ่ายงาน')->map->count()->sortDesc()->take(3)->all(),
                // opened in place on the row: each cabinet, what was done in it this week (by Task) and what is left
                'cabinetList' => $cabs->sortBy('sequence')->values()->map(function (Cabinet $c) use ($before, $after, $tickedIds) {
                    $mine = fn ($t) => $t->subtasks->flatMap->checklists;

                    return [
                        'mo' => $c->mo_label ?: '-', 'name' => $c->cabinet_name, 'start' => $before[$c->id], 'now' => $after[$c->id],
                        'done' => $c->tasks->sortBy('sequence')->mapWithKeys(fn ($t) => [$t->name => $mine($t)->filter(fn ($i) => isset($tickedIds[$i->id]))->count()])->filter()->all(),
                        'left' => $c->tasks->sortBy('sequence')->mapWithKeys(fn ($t) => [$t->name => $mine($t)->filter(fn ($i) => ! $this->items[$i->id]['done'])->count()])->filter()->all(),
                    ];
                })->all(),
            ];
        })->sortBy(fn ($r) => [-$r['added'], -$r['ticks'], $r['no']])->values();

        $moved = $rows->filter(fn ($r) => $r['added'] > 0 || $r['ticks'] > 0);
        $last = $until->copy()->subSecond();

        // the week in one sentence, and the projects that did not move by name
        $avg = $moved->isEmpty() ? 0 : (int) round($moved->avg('added'));
        $sentence = $rows->isEmpty() ? null : ($moved->isEmpty()
            ? 'ยังไม่มีโครงการใดมีความคืบหน้าในช่วงนี้'
            : $moved->count().' จาก '.$rows->count().' โครงการมีความคืบหน้า ผลิตเพิ่มเฉลี่ย +'.$avg.'%'
                .($rows->sum('cabinetsDone') ? ' ตู้ผลิตเสร็จ '.$rows->sum('cabinetsDone').' ตู้' : ''));

        return [
            'offset' => $offset,
            'sentence' => $sentence,
            'still' => $rows->reject(fn ($r) => $r['added'] > 0 || $r['ticks'] > 0)->map(fn ($r) => $r['no'])->values()->all(),
            'label' => $this->short($from).' – '.$this->short($from->copy()->addDays(6)),
            'span' => $offset === 0 ? 'จ. '.$this->short($from).' ถึงวันนี้ '.ThaiDate::day($last).' '.$this->short($last).' '.$now->format('H:i').' น.' : 'ทั้งสัปดาห์ จ. – อา.',
            'rows' => $rows->all(),
            'totals' => [
                'projects' => $rows->count(),
                'moved' => $moved->count(),
                'still' => $rows->count() - $moved->count(),
                'ticks' => $rows->sum('ticks'),
                'subtasks' => $rows->sum('subtasksDone'),
                'cabinets' => $rows->sum('cabinetsDone'),
                'avgAdded' => $avg,
            ],
        ];
    }

    /** @var array<int, array{done: bool, at: int|null, step: string|null}> checklist item id => ticked, when (unix time, null = no time), delivery step */
    private array $items = [];

    /**
     * A cabinet's production % at $at, by ProgressService's rollup over what was ticked before it. Plain loops over the
     * loaded rows, one pass: it runs twice for every cabinet of the week, thousands of items each time (2026-12-16).
     */
    private function cabinetAt(Cabinet $c, Carbon $at): int
    {
        $atTime = $at->getTimestamp();
        $after = [DeliveryChecklist::BILL, DeliveryChecklist::DEPART, DeliveryChecklist::DELIVER];
        $packed = null;          // the first packing item: done by then or not
        $restDone = true;        // every item done by then, the delivery steps after packing aside
        $tasks = [];
        foreach ($c->tasks as $t) {
            $subs = [];
            foreach ($t->subtasks as $s) {
                if ($s->checklists->isEmpty()) {
                    $subs[] = $s->completed_at && $s->completed_at->gte($at) ? 0 : (int) $s->progress;

                    continue;
                }
                $done = 0;
                foreach ($s->checklists as $i) {
                    $item = $this->items[$i->id];
                    $isDone = $item['done'] && ($item['at'] === null || $item['at'] < $atTime);
                    $done += $isDone ? 1 : 0;
                    if ($packed === null && $item['step'] === DeliveryChecklist::PACK) {
                        $packed = $isDone;
                    }
                    if (! $isDone && ! in_array($item['step'], $after, true)) {
                        $restDone = false;
                    }
                }
                $subs[] = (int) round($done / $s->checklists->count() * 100);
            }
            $tasks[] = $subs === [] ? 0 : (int) round(array_sum($subs) / count($subs));
        }
        $progress = $tasks === [] ? 0 : (int) round(array_sum($tasks) / count($tasks));

        // built and packed (ProgressService::builtAndPacked): every item ticked but the delivery steps after packing
        if ($progress < 100 && $packed && $restDone) {
            $progress = 100;
        }

        return $progress;
    }

    private function short(Carbon $d): string
    {
        return ThaiDate::dayMonth($d);
    }
}
