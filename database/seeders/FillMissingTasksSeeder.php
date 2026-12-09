<?php

namespace Database\Seeders;

use App\Models\Cabinet;
use App\Models\CabinetSubtask;
use App\Models\CabinetTemplate;
use App\Models\Project;
use App\Models\User;
use App\Services\CabinetTemplateService;
use App\Services\ProgressService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Test data: every cabinet with no Task gets the STANDARD template's Tasks, Sub Tasks and checklist, ticked as far as
 * its project has come (a closed project all, a draft / planning one none, a running one about as far as the time used,
 * a little behind when it is past due), and its unfinished Sub Tasks handed to their departments, some past due.
 * Cabinets that have Tasks are left alone, so it can run again.
 *
 *   php artisan db:seed --class=FillMissingTasksSeeder
 */
class FillMissingTasksSeeder extends Seeder
{
    public function run(): void
    {
        $template = CabinetTemplate::with('taskTemplates.subtaskTemplates.checklistTemplates')->where('code', 'STANDARD')->firstOrFail();
        $today = Carbon::today();
        $cabinets = Cabinet::whereDoesntHave('tasks')->with('project')->orderBy('project_id')->orderBy('sequence')->get();

        foreach ($cabinets as $c) {
            $p = $c->project;
            if (! $p) {
                continue;
            }
            // a closed project is locked against edits: open it for the moment, put its status back after
            $closed = in_array($p->status, [Project::STATUS_COMPLETED, Project::STATUS_CANCELLED], true);
            if ($closed) {
                DB::table('projects')->where('id', $p->id)->update(['status' => Project::STATUS_IN_PROGRESS]);
            }
            app(CabinetTemplateService::class)->applyToCabinet($c, $template);

            $elapsed = $p->start_date && $p->due_date && $p->due_date->gt($p->start_date)
                ? max(0, min(1, $p->start_date->diffInDays($today, false) / $p->start_date->diffInDays($p->due_date)))
                : 0.3;
            $pastDue = $p->due_date && $p->due_date->lt($today);
            $ratio = match ($p->status) {
                Project::STATUS_COMPLETED => 1.0,
                Project::STATUS_CANCELLED => 0.3,
                Project::STATUS_DRAFT, Project::STATUS_PLANNING => 0.0,
                default => round(max(0.1, $elapsed * ($pastDue ? 0.6 : 0.8) - 0.05 * ($c->sequence ?? 0)), 2),
            };
            $this->tick($c, $ratio);
            if ($ratio < 1 && in_array($p->status, [Project::STATUS_IN_PROGRESS, Project::STATUS_ON_HOLD], true)) {
                $this->handOut($c, $today, $pastDue || $elapsed - $ratio > 0.2);
            }
            if ($closed) {
                DB::table('projects')->where('id', $p->id)->update(['status' => $p->status]);
            }
        }

        $this->command?->info($cabinets->count().' cabinets given Tasks.');
    }

    private function tick(Cabinet $cabinet, float $ratio): void
    {
        if ($ratio <= 0) {
            return;
        }
        $items = $cabinet->tasks()->with('subtasks.checklists')->orderBy('sequence')->get()->flatMap->subtasks->flatMap->checklists;
        $items->take((int) round($items->count() * $ratio))->each(fn ($c) => app(ProgressService::class)->toggleChecklist($c, true));
    }

    /** As PmWeekDemoSeeder: the first two unfinished ones late (the first not accepted), the rest accepted and due soon. */
    private function handOut(Cabinet $cabinet, Carbon $today, bool $lateWork): void
    {
        $open = $cabinet->tasks()->with('subtasks')->orderBy('sequence')->get()->flatMap->subtasks
            ->filter(fn (CabinetSubtask $s) => ! $s->isDone() && $s->department_id)->values();
        foreach ($open as $n => $s) {
            $person = User::where('is_active', true)->where('department_id', $s->department_id)->orderBy('id')->first();
            $late = $lateWork && $n < 2;
            $s->forceFill([
                'assignment_status' => $late && $n === 0 ? CabinetSubtask::ASSIGNMENT_ASSIGNED : ($person ? CabinetSubtask::ASSIGNMENT_ACCEPTED : CabinetSubtask::ASSIGNMENT_ASSIGNED),
                'assigned_at' => $today->copy()->subDays($late ? 8 : 3),
                'accepted_by' => $late && $n === 0 ? null : $person?->id,
                'accepted_at' => $late && $n === 0 ? null : ($person ? $today->copy()->subDays(2) : null),
                'start_date' => $today->copy()->subDays(12),
                'due_date' => $late ? $today->copy()->subDays(4 - $n) : $today->copy()->addDays(2 + $n),
            ])->saveQuietly();
        }
    }
}
