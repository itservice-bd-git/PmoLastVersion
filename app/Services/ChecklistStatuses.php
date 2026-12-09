<?php

namespace App\Services;

use App\Exceptions\PlanningRejected;
use App\Models\ActivityLog;
use App\Models\CabinetChecklist;
use App\Models\ChecklistStatus;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Settings > สีสถานะ Checklist: coloured tags on a cabinet's checklist items, several per item (e.g. "ของสั่งนอก" + "รอของ").
 *
 * - Statuses sharing a group are exclusive: picking one replaces the other ("รอของ" → "ของเข้าแล้ว").
 * - A status may be limited to some departments (the department of the item's Sub Task).
 * - A switched-off status stays on the items that have it (and can be taken off) but cannot be picked again.
 * - Each item keeps its own: a pair's copy (SharedChecklist) does not follow the source's tags.
 * - Who may tag = who may edit the list (isChecklistEditableBy), checked by the callers (ChecklistEditor, PlanningSync).
 */
class ChecklistStatuses
{
    /** @var Collection<int, ChecklistStatus>|null in the order every menu shows them */
    private ?Collection $all = null;

    /** @return Collection<int, ChecklistStatus> keyed by id */
    public function all(): Collection
    {
        return $this->all ??= ChecklistStatus::orderBy('sort')->orderBy('id')->get()->keyBy('id');
    }

    /** What the pages draw chips and menus from. */
    public function catalog(): array
    {
        return $this->all()->values()->map->payload()->all();
    }

    /**
     * item id => its status ids, in menu order (one query for any number of items).
     *
     * @param  iterable<int>  $itemIds
     * @return array<int, list<int>>
     */
    public function idsFor(iterable $itemIds): array
    {
        $ids = collect($itemIds)->map(fn ($id) => (int) $id)->filter()->unique()->values();
        if ($ids->isEmpty() || $this->all()->isEmpty()) {
            return [];
        }
        $order = $this->all()->keys()->flip();
        // many items (the planning board asks about thousands): the table holds far fewer rows than that, so read it once
        // and keep the asked ones (2026-12-03), rather than send thousands of ids in chunks
        $rows = $ids->count() > 800
            ? (fn ($want) => DB::table('cabinet_checklist_status')->get(['cabinet_checklist_id', 'checklist_status_id'])->filter(fn ($r) => isset($want[(int) $r->cabinet_checklist_id])))($ids->flip()->all())
            : $ids->chunk(800)->flatMap(fn ($chunk) => DB::table('cabinet_checklist_status')->whereIn('cabinet_checklist_id', $chunk)->get(['cabinet_checklist_id', 'checklist_status_id']));

        return $rows
            ->groupBy('cabinet_checklist_id')
            ->map(fn ($rows) => $rows->pluck('checklist_status_id')->map(fn ($id) => (int) $id)->sortBy(fn ($id) => $order[$id] ?? PHP_INT_MAX)->values()->all())
            ->all();
    }

    /**
     * The statuses on the other items of the same linked list (SharedChecklist), for each item: the source, every copy of
     * it, and copies of copies (a "ใช้รายการเดียวกัน" pair) - e.g. จัดซื้อ → คลัง → Production all see each other's. Shown
     * read-only beside the item's own, with the department that put them there.
     *
     * @param  iterable<CabinetChecklist>  $items  (id, source_checklist_id, cabinet_subtask_id)
     * @return array<int, list<array{id: int, dept: string, sub: string}>> sub: the Sub Task ('s'.id), so a page that already
     *                                                                     shows that list beside the item can leave it out
     */
    public function peersFor(iterable $items): array
    {
        $items = collect($items);
        if ($items->isEmpty() || $this->all()->isEmpty()) {
            return [];
        }
        // only a list with a status on one of its items has anything to show, so the walk starts from the items that carry
        // one (a few hundred) rather than from every item asked about (thousands on the planning board: 2026-12-03, it was
        // the slowest part of that page); plain rows and arrays, no models
        $tagged = DB::table('cabinet_checklist_status')->distinct()->pluck('cabinet_checklist_id')->map(fn ($id) => (int) $id)->all();
        if (! $tagged) {
            return [];
        }
        $known = [];   // id => [src, sub]
        $add = function (iterable $rows) use (&$known): array {
            $new = [];
            foreach ($rows as $r) {
                if (! isset($known[$r->id])) {
                    $known[(int) $r->id] = ['src' => $r->source_checklist_id ? (int) $r->source_checklist_id : null, 'sub' => (int) $r->cabinet_subtask_id];
                    $new[] = $r;
                }
            }

            return $new;
        };
        $fetch = fn (string $col, array $ids) => collect(array_values(array_unique($ids)))->chunk(800)
            ->flatMap(fn ($chunk) => CabinetChecklist::query()->toBase()->whereIn($col, $chunk->all())->get(['id', 'source_checklist_id', 'cabinet_subtask_id']))->all();
        $unknownSources = function (array $rows) use (&$known): array {
            $ids = [];
            foreach ($rows as $r) {
                if ($r->source_checklist_id && ! isset($known[(int) $r->source_checklist_id])) {
                    $ids[] = (int) $r->source_checklist_id;
                }
            }

            return $ids;
        };

        // up to each list's source, then down to every copy of it (a few steps at most: no loops, copies of copies one deep)
        $up = $unknownSources($add($fetch('id', $tagged)));
        for ($i = 0; $i < 5 && $up; $i++) {
            $up = $unknownSources($add($fetch('id', $up)));
        }
        $down = array_keys($known);
        for ($i = 0; $i < 5 && $down; $i++) {
            $down = array_map(fn ($r) => (int) $r->id, $add($fetch('source_checklist_id', $down)));
        }

        $root = function (int $id) use (&$known): int {
            for ($i = 0; $i < 6 && ($src = $known[$id]['src'] ?? null) && isset($known[$src]); $i++) {
                $id = $src;
            }

            return $id;
        };
        $groups = [];
        foreach (array_keys($known) as $id) {
            $groups[$root($id)][] = $id;
        }
        $groups = array_filter($groups, fn ($g) => count($g) > 1);
        if (! $groups) {
            return [];
        }
        $members = array_merge(...array_values($groups));
        $tags = $this->idsFor($members);
        $dept = DB::table('cabinet_subtasks')->leftJoin('departments', 'departments.id', '=', 'cabinet_subtasks.department_id')
            ->whereIn('cabinet_subtasks.id', array_values(array_unique(array_map(fn ($id) => $known[$id]['sub'], $members))))->pluck('departments.name', 'cabinet_subtasks.id');

        $out = [];
        foreach ($items as $item) {
            $itemId = (int) $item->id;
            if (! isset($known[$itemId])) {
                continue;   // in no list that has a status anywhere
            }
            foreach ($groups[$root($itemId)] ?? [] as $other) {
                if ($other === $itemId || $known[$other]['sub'] === (int) $item->cabinet_subtask_id) {
                    continue;   // its own, or another item of the same Sub Task
                }
                foreach ($tags[$other] ?? [] as $id) {
                    $row = ['id' => $id, 'dept' => (string) ($dept[$known[$other]['sub']] ?? 'แผนกที่เทียบ'), 'sub' => 's'.$known[$other]['sub']];
                    if (! in_array($row, $out[$item->id] ?? [], true)) {
                        $out[$item->id][] = $row;
                    }
                }
            }
        }

        return $out;
    }

    /**
     * Give one item exactly these statuses. Returns the Activity Log line, or null when nothing changed.
     *
     * @param  list<int|string>  $ids
     *
     * @throws PlanningRejected
     */
    public function set(CabinetChecklist $item, array $ids, User $user): ?string
    {
        $all = $this->all();
        $before = $this->idsFor([$item->id])[$item->id] ?? [];
        $want = collect($ids)->map(fn ($id) => (int) $id)->unique()->filter(fn ($id) => $all->has($id))->values();
        $deptId = $item->subtask?->department_id;

        foreach ($want->diff($before) as $id) {
            $s = $all[$id];
            if (! $s->is_active) {
                throw new PlanningRejected("สถานะ \"{$s->name}\" ปิดใช้แล้ว เลือกใหม่ไม่ได้");
            }
            if (! $s->fitsDepartment($deptId)) {
                throw new PlanningRejected("สถานะ \"{$s->name}\" ใช้กับงานของแผนกนี้ไม่ได้ (ตั้งค่า › สีสถานะ Checklist)");
            }
        }
        // one per group: the one just picked replaces the one the item had
        foreach ($want->filter(fn ($id) => $all[$id]->group_name)->groupBy(fn ($id) => $all[$id]->group_name) as $group => $inGroup) {
            if ($inGroup->count() < 2) {
                continue;
            }
            $fresh = $inGroup->diff($before)->values();
            if ($fresh->count() !== 1) {
                throw new PlanningRejected("กลุ่ม \"{$group}\" เลือกได้อย่างเดียว");
            }
            $want = $want->reject(fn ($id) => $inGroup->contains($id) && $id !== $fresh->first())->values();
        }

        $add = $want->diff($before)->values();
        $remove = collect($before)->diff($want)->values();
        if ($add->isEmpty() && $remove->isEmpty()) {
            return null;
        }

        $projectId = $item->subtask?->cabinetTask?->cabinet?->project_id;
        ProjectLock::assertOpen($projectId);
        $item->statuses()->detach($remove->all());
        $item->statuses()->attach($add->mapWithKeys(fn ($id) => [$id => ['created_by' => $user->id]])->all());
        CabinetChecklist::whereKey($item->id)->update(['updated_at' => now()]);   // the cabinet page's / board's stamps notice it

        // a status set to tick the item ("ของเข้าแล้ว") ticks it as a hand would - progress, the pair's source, Automation,
        // notices; taking the status off leaves the tick (the callers checked this user may edit, so may tick, the list)
        $ticked = false;
        if (! $item->is_completed && $add->contains(fn ($id) => $all[$id]->ticks_item) && ! app(DeliveryChecklist::class)->lockedBy($item)) {   // a delivery round's item: the round ticks it
            $item->loadMissing('subtask.cabinetTask.cabinet');
            if (app(SubtaskAssignmentService::class)->acceptByTick($item->subtask, $user)) {
                $item->setRelation('subtask', $item->subtask->fresh());
            }
            app(ProgressService::class)->toggleChecklist($item, true, $user);
            app(AutomationService::class)->afterChecklistTicked($item->subtask->fresh(), $user);
            $ticked = true;
        }

        $name = fn ($id) => '"'.$all[$id]->name.'"';
        $parts = [];
        $swapped = [];
        foreach ($add as $id) {   // a group's old status swapped for its new one reads as one change
            $old = $remove->first(fn ($r) => $all[$id]->group_name && $all[$r]->group_name === $all[$id]->group_name);
            if ($old) {
                $parts[] = 'เปลี่ยน '.$name($old).' → '.$name($id);
                $swapped[] = $old;
            }
        }
        $plain = $add->reject(fn ($id) => $remove->contains(fn ($r) => $all[$id]->group_name && $all[$r]->group_name === $all[$id]->group_name));
        if ($plain->isNotEmpty()) {
            $parts[] = 'ติด '.$plain->map($name)->implode(', ');
        }
        if (($off = $remove->diff($swapped))->isNotEmpty()) {
            $parts[] = 'เอาออก '.$off->map($name)->implode(', ');
        }
        if ($ticked) {
            $parts[] = 'ติ๊กรายการให้';
        }
        $line = "สถานะของ Checklist \"{$item->name}\": ".implode(' · ', $parts);
        ActivityLog::record($projectId, $user->id, $item, 'checklist_status', $line);
        PlanningBoard::touch();

        return $line;
    }

    /**
     * How many items carry each status ("สถานะในตู้นี้", a Task's header): status payload + n + open (not ticked yet).
     *
     * @param  iterable<CabinetChecklist>  $items
     * @param  array<int, list<int>>  $map  idsFor() of those items
     */
    public function tally(iterable $items, array $map): array
    {
        $rows = [];
        foreach ($items as $c) {
            foreach ($map[$c->id] ?? [] as $id) {
                $rows[$id] ??= ['n' => 0, 'open' => 0];
                $rows[$id]['n']++;
                $rows[$id]['open'] += $c->is_completed ? 0 : 1;
            }
        }

        return $this->all()->only(array_keys($rows))->values()->map(fn ($s) => $s->payload() + $rows[$s->id])->all();
    }
}
