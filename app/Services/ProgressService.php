<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Cabinet;
use App\Models\CabinetChecklist;
use App\Models\CabinetSubtask;
use App\Models\CabinetTask;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Recalculates progress bottom-up: Checklist -> Sub Task -> Task -> Cabinet.
 * Each level's progress is the average of its children's persisted progress
 * (see cabinet_tasks.weight / cabinets.weight for the future weighted rollup).
 *
 * Done at the same time by many people: every change of progress holds the cabinet's row first (then the Sub Task, then the
 * item), so the changes of one cabinet go one at a time and each sees the others' ticks - two departments ticking two Sub
 * Tasks of one cabinet at once no longer leave the Task / cabinet % one tick short (measured 2026-12-16: 29 of 30 rounds
 * wrong before). Cabinets go by their id, so two changes never wait on each other. The counts are read with a lock, so they
 * are the latest even inside a longer save (Planning, a delivery round). Notices go after the save is written, holding
 * nothing, and a save MySQL stopped for a deadlock is run again from the start (ATTEMPTS).
 */
class ProgressService
{
    /** A save MySQL rolled back for a deadlock is run again from the start, this many times in all. */
    public const ATTEMPTS = 3;

    /**
     * One tick / untick. A tick that finds the item already so (a click sent twice, or someone else got there first) changes
     * nothing and logs nothing; an item deleted meanwhile is left alone. $recheck (optional) is asked again with the Sub Task
     * as it is now, under its lock - a department changed between the page's check and the tick - and throws to refuse.
     *
     * @param  (Closure(CabinetSubtask): void)|null  $recheck
     */
    public function toggleChecklist(CabinetChecklist $checklist, bool $completed, ?User $user = null, ?Closure $recheck = null): CabinetChecklist
    {
        $cabinets = $this->cabinetsOfItem($checklist->id);   // looked up before the save: its reads then come after the locks

        return $this->locked($cabinets, function () use ($checklist, $completed, $user, $recheck, $cabinets) {
            CabinetSubtask::withTrashed()->whereKey($checklist->cabinet_subtask_id)->lockForUpdate()->value('id');
            $row = CabinetChecklist::lockForUpdate()->find($checklist->id);
            if (! $row) {
                return $checklist;
            }
            if ((int) $row->cabinet_subtask_id !== (int) $checklist->cabinet_subtask_id) {   // moved to another Sub Task meanwhile
                $this->lockCabinets(array_diff($this->cabinetsOfItem($row->id), $cabinets));
                CabinetSubtask::withTrashed()->whereKey($row->cabinet_subtask_id)->lockForUpdate()->value('id');
            }
            $checklist->setRawAttributes($row->getAttributes(), true);
            $checklist->setRelation('subtask', CabinetSubtask::withTrashed()->find($row->cabinet_subtask_id));
            if ($recheck) {
                $recheck($checklist->subtask);
            }
            if ((bool) $row->is_completed === $completed) {
                return $checklist;   // the caller's copy as it is now (its answer shows the real state)
            }

            return $this->applyTick($checklist, $completed, $user);
        });
    }

    private function applyTick(CabinetChecklist $checklist, bool $completed, ?User $user): CabinetChecklist
    {
        // Sub Task checklist count before/after, kept on the log row so the Activity Log
        // can show "1/3 → 2/3" (rows logged before this change simply don't have it).
        $total = $checklist->subtask->checklists()->sharedLock()->count();
        $doneBefore = $checklist->subtask->checklists()->where('is_completed', true)->sharedLock()->count();

        $checklist->is_completed = $completed;
        $checklist->completed_by = $completed ? $user?->id : null;
        $checklist->completed_at = $completed ? now() : null;
        $checklist->save();

        $cabinet = $checklist->subtask->cabinetTask->cabinet;

        ActivityLog::record(
            $cabinet->project_id,
            $user?->id,
            $checklist,
            $completed ? 'checked' : 'unchecked',
            ($completed ? 'ทำเครื่องหมายเสร็จ Checklist "' : 'ยกเลิกเครื่องหมาย Checklist "').$checklist->name.'" ('.$cabinet->mo_no.' / '.$checklist->subtask->cabinetTask->name.')',
            ['progress' => [
                'label' => 'Checklist ที่เสร็จ',
                'old' => "{$doneBefore}/{$total}",
                'new' => $checklist->subtask->checklists()->where('is_completed', true)->sharedLock()->count()."/{$total}",
            ]]
        );

        $this->rollUpSubtask($checklist->subtask);
        if ($completed) {
            $finished = $doneBefore + 1 === $total;
            $this->afterSave(fn () => $this->announceTick($checklist, $finished, $user));
        }
        if ($checklist->source_checklist_id) {
            $this->followCopy($checklist, $completed, $user);
        }

        return $checklist->fresh();
    }

    /** A receiver ticked / unticked its copy (SharedChecklist): the source's item goes with it, logged, and its department hears it. */
    private function followCopy(CabinetChecklist $copy, bool $completed, ?User $user): void
    {
        $source = app(SharedChecklist::class)->copyTicked($copy, $completed, $user);
        if (! $source) {
            return;
        }
        $cabinet = $source->subtask->cabinetTask->cabinet;
        $by = $copy->subtask->department?->name ?? $copy->subtask->name;
        ActivityLog::record($cabinet->project_id, $user?->id, $source, $completed ? 'checked' : 'unchecked',
            ($completed ? "{$by} รับแล้ว — ทำเครื่องหมายเสร็จ Checklist \"" : "{$by} ยกเลิกการรับ — ยกเลิกเครื่องหมาย Checklist \"")
            .$source->name.'" ของ '.($source->subtask->department?->name ?? $source->subtask->name).' ('.$cabinet->mo_no.' / '.$source->subtask->cabinetTask->name.')');

        $this->rollUpSubtask($source->subtask);   // its cabinet is held too (cabinetsOfItem)
        if ($completed && ! app(ChecklistNoticeRules::class)->covers('tick', $copy->subtask)) {   // a "ติ๊กรายการ" rule of the receiver says it instead
            $this->afterSave(fn () => app(HandoffService::class)->receivedBack($copy, $source, $user));
        }
    }

    /**
     * Who hears a tick: Settings > แจ้งเตือน Checklist's rules of the department ("ติ๊กรายการ", and "ครบทั้งตู้" when this
     * tick finished its list); a department with neither keeps the built-in notice to the Sub Tasks paired with it.
     */
    private function announceTick(CabinetChecklist $checklist, bool $finished, ?User $user): void
    {
        $rules = app(ChecklistNoticeRules::class);
        $sub = $checklist->subtask;
        $ticked = $rules->fire('tick', $sub, collect([$checklist]), $user);
        $whole = $finished && $rules->fire('cabinet', $sub, $sub->checklists()->get(), $user);
        if (! $ticked && ! $whole && ! $rules->covers('cabinet', $sub)) {
            app(HandoffService::class)->ticked($checklist, $user);   // the next department hears it
        }
    }

    public function recalculateSubtask(CabinetSubtask $subtask): void
    {
        $this->locked($this->cabinetOfSubtask($subtask->id), fn () => $this->rollUpSubtask($subtask));
    }

    public function recalculateTask(CabinetTask $task): void
    {
        $this->locked($task->cabinet_id, fn () => $this->rollUpTask($task));
    }

    public function recalculateCabinet(Cabinet $cabinet): void
    {
        $this->locked($cabinet->id, fn () => $this->rollUpCabinet($cabinet));
    }

    /**
     * Runs $work in one save holding the cabinets' rows (by id), run again from the start after a deadlock. Inside a save
     * already open (Planning, a delivery round) it is part of that one, which then decides.
     */
    public function locked(int|array|null $cabinetIds, Closure $work): mixed
    {
        return DB::transaction(function () use ($cabinetIds, $work) {
            $this->lockCabinets((array) $cabinetIds);

            return $work();
        }, self::ATTEMPTS);
    }

    /** @param  array<int|null>  $ids */
    private function lockCabinets(array $ids): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        sort($ids);
        if ($ids) {
            DB::table('cabinets')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->pluck('id');
        }
    }

    private function cabinetOfSubtask(?int $subtaskId): ?int
    {
        return $subtaskId ? DB::table('cabinet_subtasks')->join('cabinet_tasks', 'cabinet_tasks.id', '=', 'cabinet_subtasks.cabinet_task_id')
            ->where('cabinet_subtasks.id', $subtaskId)->value('cabinet_tasks.cabinet_id') : null;
    }

    /** @return list<int> the item's cabinet, and its source item's when it is a copy (SharedChecklist ticks that one too) */
    private function cabinetsOfItem(int $itemId): array
    {
        $item = DB::table('cabinet_checklists')->where('id', $itemId)->first(['cabinet_subtask_id', 'source_checklist_id']);
        if (! $item) {
            return [];
        }
        $source = $item->source_checklist_id ? DB::table('cabinet_checklists')->where('id', $item->source_checklist_id)->value('cabinet_subtask_id') : null;

        return array_values(array_filter([$this->cabinetOfSubtask($item->cabinet_subtask_id), $this->cabinetOfSubtask($source)]));
    }

    /** The caller's copy brought up to the row as it is now, held till the save ends (a retry starts from the truth). */
    private function holdRow(Model $model): void
    {
        $row = $model::withTrashed()->lockForUpdate()->find($model->getKey());
        if ($row) {
            $model->setRawAttributes($row->getAttributes(), true);
        }
    }

    /** A notice sent once the save is written: it holds no row meanwhile, and one that fails is logged, not undoing the tick. */
    private function afterSave(Closure $notice): void
    {
        DB::afterCommit(fn () => rescue($notice));
    }

    private function rollUpSubtask(CabinetSubtask $subtask): void
    {
        $this->holdRow($subtask);
        $total = $subtask->checklists()->sharedLock()->count();

        if ($total > 0) {
            $completed = $subtask->checklists()->where('is_completed', true)->sharedLock()->count();
            $progress = (int) round($completed / $total * 100);

            $subtask->progress = $progress;
            $subtask->status = $this->deriveStatus($progress, $subtask->status);
            $subtask->completed_date = $progress >= 100 ? ($subtask->completed_date ?? now()) : null;
            $subtask->save();
            // the checklist decides the work's status: all ticked = เสร็จงานแล้ว, unticked again = back a step
            app(SubtaskAssignmentService::class)->followChecklist($subtask, auth()->user());
        }

        $this->rollUpTask($subtask->cabinetTask);
    }

    private function rollUpTask(CabinetTask $task): void
    {
        $this->holdRow($task);
        $progress = (int) round($task->subtasks()->sharedLock()->avg('progress') ?? 0);

        $task->progress = $progress;
        $task->status = $this->deriveStatus($progress, $task->status);
        $task->completed_date = $progress >= 100 ? ($task->completed_date ?? now()) : null;
        $task->save();

        $this->rollUpCabinet($task->cabinet);
    }

    private function rollUpCabinet(Cabinet $cabinet): void
    {
        $this->holdRow($cabinet);
        $progress = (int) round($cabinet->tasks()->sharedLock()->avg('progress') ?? 0);
        if ($progress < 100 && $this->builtAndPacked($cabinet, true)) {
            $progress = 100;   // ผลิตเสร็จ: what is left (เปิดบิล, ออกจากโรงงาน, ส่งถึง) is the delivery round's to follow
        }

        $cabinet->progress = $progress;
        $cabinet->status = $this->deriveStatus($progress, $cabinet->status);
        $cabinet->save();
    }

    /**
     * A cabinet is made (ผลิตเสร็จ) once every item of its Checklist is ticked and it is packed (ห่อตู้เสร็จสิ้น) - the
     * delivery steps after packing (แจ้งเปิดบิล, ดำเนินการส่งมอบ, ส่งมอบเสร็จสิ้น) don't count. A cabinet without the packing
     * item keeps the plain rule: every Task at 100%. $locking: the items read with a lock (a progress save).
     */
    public function builtAndPacked(Cabinet $cabinet, bool $locking = false): bool
    {
        $subtasks = CabinetSubtask::whereIn('cabinet_task_id', CabinetTask::where('cabinet_id', $cabinet->id)->pluck('id'))->pluck('id');
        $items = CabinetChecklist::whereIn('cabinet_subtask_id', $subtasks)->when($locking, fn ($q) => $q->sharedLock())
            ->get(['name', 'is_completed'])->map(fn ($c) => [DeliveryChecklist::stepOf($c->name), (bool) $c->is_completed]);
        $packed = $items->first(fn ($i) => $i[0] === DeliveryChecklist::PACK);

        return $packed && $packed[1] && $items->every(fn ($i) => $i[1] || in_array($i[0], [DeliveryChecklist::BILL, DeliveryChecklist::DEPART, DeliveryChecklist::DELIVER], true));
    }

    private function deriveStatus(int $progress, string $currentStatus): string
    {
        if ($currentStatus === 'on_hold') {
            return 'on_hold';
        }

        return match (true) {
            $progress >= 100 => 'completed',
            $progress > 0 => 'in_progress',
            default => 'not_started',
        };
    }
}
