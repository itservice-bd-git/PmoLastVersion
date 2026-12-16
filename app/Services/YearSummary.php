<?php

namespace App\Services;

use App\Models\Cabinet;
use App\Models\CabinetSubtask;
use App\Models\CabinetTask;
use App\Models\CommentAttachment;
use App\Models\Project;
use App\Models\ProjectDelivery;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * สรุปรายปี (YearSummaryController): every project the viewer sees that is due in the year, one row each, for the page to add up by month
 * (cards, table, calendar). Status as สรุปงานรายโครงการ words it (project-summary.js statusOf): ผลิตครบ at 100%, เลยวันส่ง past
 * the due date, ช้ากว่าแผน work inside past its own due date (only the dates set, 2026-12-16 - no pace against the time
 * used), otherwise ตามแผน. Money (before VAT) only for data.finance; null for everyone else.
 */
class YearSummary
{
    public function build(User $user, int $year, Carbon $today): array
    {
        $money = $user->allows('data.finance');
        $today = $today->copy()->startOfDay();

        $projects = Project::visibleTo($user)
            ->whereYear('due_date', $year)
            ->whereNotIn('status', [Project::STATUS_DRAFT, Project::STATUS_CANCELLED])
            ->with(['team:id,name', 'jobType:id,name',
                'deliveries:id,project_id,status,delivery_date,delivered_at,billed_at'])
            ->withAvg('cabinets', 'progress')
            ->withCount(['cabinets', 'cabinets as cabinets_done_count' => fn ($q) => $q->where('status', 'completed')])
            ->orderBy('due_date')->orderBy('project_no')
            ->get();

        $photos = $this->photos($projects->pluck('id')->all(), 1)->map(fn ($list) => $list[0] ?? null);
        $lateWork = $this->lateWork($projects->modelKeys(), $today);
        $rows = $projects->map(function (Project $p) use ($today, $money, $photos, $lateWork) {
            $progress = min(100, $p->production_progress);
            $due = $p->due_date->copy()->startOfDay();
            $rounds = $p->deliveries->where('status', '!=', ProjectDelivery::DRAFT);
            $delivered = $p->deliveries->where('status', ProjectDelivery::DELIVERED)
                ->map(fn ($d) => ($d->delivered_at ?? $d->delivery_date)?->format('Y-m-d'))->filter()->max();

            return [
                'id' => $p->id,
                'url' => route('projects.show', $p),
                'so' => $p->project_no,
                'name' => trim(preg_replace('/\s+/u', ' ', (string) $p->project_name)),
                'customer' => trim((string) $p->customer_name),
                'team' => $p->team?->name,
                'job' => $p->jobType?->name,
                'start' => $p->start_date?->format('Y-m-d'),
                'due' => $due->format('Y-m-d'),
                'month' => $due->month,
                'day' => $due->day,
                'progress' => $progress,
                'cabinets' => (int) $p->cabinets_count,
                'cabinetsDone' => (int) $p->cabinets_done_count,
                'delivered' => $delivered,
                'rounds' => $rounds->count(),
                'billed' => $rounds->whereNotNull('billed_at')->count(),
                'deliveredRounds' => $rounds->where('status', ProjectDelivery::DELIVERED)->count(),
                'photo' => $photos[$p->id]['url'] ?? null,
                'key' => $this->status($p, $progress, $due, $today, $lateWork[$p->id] ?? 0),
                'lateDays' => $progress < 100 && $due->lt($today) ? (int) $due->diffInDays($today) : 0,
                'value' => $money && $p->contract_value !== null ? (float) $p->contract_value : null,
                'margin' => $money && $p->margin !== null ? (float) $p->margin : null,
            ];
        })->values()->all();

        $years = Project::visibleTo($user)->whereNotNull('due_date')
            ->whereNotIn('status', [Project::STATUS_DRAFT, Project::STATUS_CANCELLED])
            ->pluck('due_date')->map(fn ($d) => $d->year)
            ->push($today->year)->unique()->sort()->values()->all();

        return [
            'year' => $year,
            'years' => $years,
            'today' => $today->format('Y-m-d'),
            'money' => $money,
            'rows' => $rows,
            'sales' => $money ? $this->sales($user, $year) : [],
            'monthUrl' => route('reports.projects'),
        ];
    }

    /**
     * ยอดขาย (data.finance only): every project the viewer sees opened (its start date, the SO's day) in the year, and the
     * December before it (so January has a month to be set against). Value before VAT; no target is kept.
     */
    private function sales(User $user, int $year): array
    {
        return Project::visibleTo($user)
            ->whereBetween('start_date', [($year - 1).'-12-01', $year.'-12-31'])
            ->whereNotIn('status', [Project::STATUS_DRAFT, Project::STATUS_CANCELLED])
            ->with('team:id,name', 'jobType:id,name')
            ->withCount(['cabinets', 'cabinets as cabinets_done_count' => fn ($q) => $q->where('status', 'completed')])   // as the rows count them
            ->orderBy('start_date')->orderBy('project_no')
            ->get(['id', 'project_no', 'project_name', 'customer_name', 'team_id', 'job_type_id', 'status', 'contract_value', 'start_date'])
            ->map(fn (Project $p) => [
                'id' => $p->id,
                'url' => route('projects.show', $p),
                'so' => $p->project_no,
                'name' => trim(preg_replace('/\s+/u', ' ', (string) $p->project_name)),
                'customer' => trim((string) $p->customer_name),
                'team' => $p->team?->name,
                'type' => $p->jobType?->name,
                'cabinets' => (int) $p->cabinets_count,
                'cabinetsDone' => (int) $p->cabinets_done_count,
                'status' => $p->status,
                'statusName' => Project::$statuses[$p->status] ?? $p->status,
                'value' => $p->contract_value !== null ? (float) $p->contract_value : null,
                'day' => $p->start_date->format('Y-m-d'),
            ])->values()->all();
    }

    /**
     * One project from its plan to its delivery, for the card the modal opens: who looks after it, its cabinets, and each
     * delivery round
     * with its steps (packed, แจ้งเปิดบิล, left, arrived), who took it, the documents and the files sent with ส่งถึงแล้ว.
     */
    public function detail(User $user, Project $project, Carbon $today): array
    {
        $money = $user->allows('data.finance');
        $today = $today->copy()->startOfDay();
        $project->load(['team:id,name', 'jobType:id,name', 'projectManager:id,name',
            'cabinets' => fn ($q) => $q->orderBy('sequence')->orderBy('id'),
            'deliveries' => fn ($q) => $q->where('status', '!=', ProjectDelivery::DRAFT)->orderBy('round')->orderBy('id'),
            'deliveries.cabinets:id,cabinet_name,mo_no', 'deliveries.vehicles.vehicle', 'deliveries.biller:id,name', 'deliveries.rejecter:id,name']);
        $progress = min(100, $project->production_progress);
        $due = $project->due_date?->copy()->startOfDay();

        $files = ProjectDelivery::filesOf($project->deliveries->where('status', ProjectDelivery::DELIVERED)->pluck('id'));
        $day = fn ($at) => $at?->format('Y-m-d H:i');
        $rounds = $project->deliveries->map(fn (ProjectDelivery $d) => [
            'round' => $d->round,
            'state' => $d->stateLabel(),
            'color' => $d->stateColor(),
            'step' => $d->step()['n'],
            'stepText' => $d->step()['text'],
            'when' => $d->when(),
            'transport' => $d->transport(),
            'people' => $d->peopleText(),
            'cabinets' => $d->cabinets->isNotEmpty() ? $d->cabinets->map(fn ($c) => $c->cabinet_name.($c->mo_no ? ' ('.$c->mo_no.')' : ''))->all() : [$d->cabinetsText()],
            'packed' => $d->packedCount().'/'.count($d->cabinet_ids ?? []),
            'billedAt' => $day($d->billed_at), 'billedBy' => $d->biller?->name,
            'departedAt' => $day($d->departed_at),
            'deliveredAt' => $day($d->delivered_at),
            'late' => $d->status !== ProjectDelivery::DELIVERED && $d->isOverdue($today),
            'site' => $d->site, 'mapUrl' => $d->navUrl(),
            'receiver' => $d->receiver, 'docNo' => $d->doc_no, 'invoiceNo' => $d->invoice_no, 'issue' => $d->issue,
            'rejected' => $d->status === ProjectDelivery::REJECTED ? trim(($d->rejected_reason ?? '').' '.($d->rejected_note ?? '')) : null,
            'note' => $d->note,
            'files' => ($files[$d->id] ?? collect())->map(fn ($f) => ProjectDelivery::fileView($f))->values()->all(),
        ])->values()->all();

        return [
            'id' => $project->id,
            'url' => route('projects.show', $project),
            'so' => $project->project_no,
            'name' => $project->project_name,
            'customer' => $project->customer_name,
            'job' => $project->jobType?->name,
            'team' => $project->team?->name,
            'pm' => $project->projectManager?->name,
            'start' => $project->start_date?->format('Y-m-d'),
            'due' => $due?->format('Y-m-d'),
            'duePending' => $project->isDuePending(),
            'progress' => $progress,
            'key' => $due ? $this->status($project, $progress, $due, $today, $this->lateWork([$project->id], $today)[$project->id] ?? 0) : 'ok',
            'lateDays' => $due && $progress < 100 && $due->lt($today) ? (int) $due->diffInDays($today) : 0,
            'value' => $money && $project->contract_value !== null ? (float) $project->contract_value : null,
            'margin' => $money && $project->margin !== null ? (float) $project->margin : null,
            'cabinets' => $project->cabinets->map(fn ($c) => ['id' => $c->id, 'name' => $c->cabinet_name, 'mo' => $c->mo_no, 'progress' => min(100, (int) $c->progress),
                'done' => $c->status === 'completed'])->all(),
            'rounds' => $rounds,
            'photos' => $this->photos([$project->id], 12)[$project->id] ?? [],
        ];
    }

    /**
     * One cabinet down to its last piece of work: its tasks in order, each with its subtasks (which department, who,
     * where the work stands, when it is due, late or not).
     */
    public function cabinet(Cabinet $cabinet, Carbon $today): array
    {
        $today = $today->copy()->startOfDay();
        $cabinet->load(['tasks.subtasks.department:id,name', 'tasks.subtasks.owner:id,name']);
        $subs = $cabinet->tasks->flatMap->subtasks;

        return [
            'id' => $cabinet->id,
            'name' => $cabinet->cabinet_name,
            'mo' => $cabinet->mo_no,
            'progress' => min(100, (int) $cabinet->progress),
            'done' => $cabinet->status === 'completed',
            'count' => ['all' => $subs->count(), 'done' => $subs->filter->isDone()->count(), 'late' => $subs->filter(fn ($s) => $s->isLateOn($today))->count()],
            'tasks' => $cabinet->tasks->map(fn (CabinetTask $t) => [
                'name' => $t->name,
                'progress' => min(100, (int) $t->progress),
                'due' => $t->due_date?->format('Y-m-d'),
                'subtasks' => $t->subtasks->map(fn (CabinetSubtask $s) => $this->work($s, $today))->values()->all(),
            ])->values()->all(),
        ];
    }

    /** one subtask as the page shows it */
    private function work(CabinetSubtask $s, Carbon $today): array
    {
        return [
            'name' => $s->name,
            'dept' => $s->department?->name,
            'owner' => $s->owner?->name,
            'state' => $s->work_status_label,
            'key' => $s->isDone() ? 'done' : ($s->isLateOn($today) ? 'late' : ($s->status === CabinetSubtask::STATUS_ON_HOLD ? 'held' : ($s->assignment_status === CabinetSubtask::ASSIGNMENT_ASSIGNED ? 'wait' : 'open'))),
            'progress' => min(100, (int) $s->progress),
            'due' => $s->due_date?->format('Y-m-d'),
            'doneAt' => $s->isDone() ? ($s->completed_at ?? $s->completed_date)?->format('Y-m-d') : null,
            'lateDays' => $s->isLateOn($today) ? (int) $s->due_date->diffInDays($today) : 0,
        ];
    }

    /**
     * The photos people attached to a project (its comments, ส่งถึงแล้ว), newest first, up to $each a project:
     * [project id => [[url, name, at], ...]]
     */
    private function photos(array $projectIds, int $each)
    {
        if ($projectIds === []) {
            return collect();
        }

        return CommentAttachment::query()
            ->join('activity_logs', 'activity_logs.id', '=', 'comment_attachments.activity_log_id')
            ->whereIn('activity_logs.project_id', $projectIds)
            ->where(fn ($q) => $q->where('comment_attachments.mime_type', 'like', 'image/%')
                ->orWhere('comment_attachments.path', 'like', '%.jpg')->orWhere('comment_attachments.path', 'like', '%.jpeg')
                ->orWhere('comment_attachments.path', 'like', '%.png'))
            ->orderByDesc('comment_attachments.id')
            ->get(['comment_attachments.*', 'activity_logs.project_id as project_id'])
            ->groupBy('project_id')
            ->map(fn ($g) => $g->take($each)->map(fn (CommentAttachment $f) => [
                'url' => $f->url, 'name' => (string) $f->original_name, 'at' => $f->created_at?->format('Y-m-d'),
            ])->values()->all());
    }

    /**
     * Sub Tasks past their own due date and not done (CabinetSubtask::isLateOn), per project.
     *
     * @param  list<int>  $projectIds
     * @return array<int, int>
     */
    private function lateWork(array $projectIds, Carbon $today): array
    {
        return $projectIds ? CabinetSubtask::query()   // not done, as CabinetSubtask::scopeNotDone (columns named: tasks / cabinets have a status too)
            ->where('cabinet_subtasks.status', '!=', CabinetSubtask::STATUS_COMPLETED)->where('cabinet_subtasks.assignment_status', '!=', CabinetSubtask::ASSIGNMENT_COMPLETED)
            ->whereNotNull('cabinet_subtasks.due_date')->where('cabinet_subtasks.due_date', '<', $today->toDateString())
            ->join('cabinet_tasks', 'cabinet_tasks.id', '=', 'cabinet_subtasks.cabinet_task_id')->whereNull('cabinet_tasks.deleted_at')
            ->join('cabinets', 'cabinets.id', '=', 'cabinet_tasks.cabinet_id')->whereNull('cabinets.deleted_at')
            ->whereIn('cabinets.project_id', $projectIds)
            ->groupBy('cabinets.project_id')->selectRaw('cabinets.project_id as project_id, count(*) as n')
            ->pluck('n', 'project_id')->map(fn ($n) => (int) $n)->all() : [];
    }

    /** done | late | behind | ok */
    private function status(Project $p, int $progress, Carbon $due, Carbon $today, int $lateWork): string
    {
        if ($progress >= 100) {
            return 'done';
        }
        if ($p->isDuePending()) {   // the due date is being moved: no date to be late against yet
            return 'ok';
        }
        if ($due->lt($today)) {
            return 'late';
        }

        return $lateWork > 0 ? 'behind' : 'ok';
    }
}
