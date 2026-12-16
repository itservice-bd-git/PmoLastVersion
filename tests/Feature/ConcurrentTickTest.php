<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Cabinet;
use App\Models\CabinetChecklist;
use App\Models\CabinetSubtask;
use App\Models\CabinetTask;
use App\Models\Department;
use App\Models\Project;
use App\Models\User;
use App\Services\ProgressService;
use App\Services\SubtaskAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Ticks at the same time (ProgressService): what a test on one connection can show - the tick re-reads what it changes
 * under its locks, asks the permission again there, leaves a deleted item alone, and its notices wait for the save.
 * Two real connections at once are measured on MySQL outside the suite (two Sub Tasks of one Task ticked together:
 * 29 of 30 rounds left the Task % short before, 0 after).
 */
class ConcurrentTickTest extends TestCase
{
    use RefreshDatabase;

    private Department $busbar;

    private CabinetTask $task;

    protected function setUp(): void
    {
        parent::setUp();
        $this->busbar = Department::create(['name' => 'Busbar', 'code' => 'BUS']);
        $project = Project::forceCreate(['project_no' => 'P-C', 'project_name' => 'Conc', 'customer_name' => 'C', 'status' => 'planning']);
        $cabinet = Cabinet::forceCreate(['project_id' => $project->id, 'mo_no' => 'MO-C', 'cabinet_name' => 'Cab', 'quantity' => 1, 'status' => 'not_started', 'progress' => 0]);
        $this->task = CabinetTask::forceCreate(['cabinet_id' => $cabinet->id, 'name' => 'Work', 'status' => 'not_started', 'progress' => 0, 'sequence' => 1]);
    }

    private function user(?Department $department, string $role = User::ROLE_MEMBER): User
    {
        static $n = 0;

        return User::forceCreate(['name' => 'U'.++$n, 'email' => 'conc'.$n.'@example.com', 'password' => 'secret-pass', 'role' => $role, 'department_id' => $department?->id, 'is_active' => true]);
    }

    private function subtask(?Department $department, string $status, int $items = 2): CabinetSubtask
    {
        $s = CabinetSubtask::forceCreate(['cabinet_task_id' => $this->task->id, 'name' => 'Step', 'department_id' => $department?->id,
            'assignment_status' => $status, 'status' => 'not_started', 'progress' => 0]);
        for ($i = 1; $i <= $items; $i++) {
            $s->checklists()->create(['name' => 'Item '.$i, 'is_completed' => false, 'sequence' => $i]);
        }

        return $s;
    }

    public function test_a_department_changed_after_the_page_checked_is_refused_under_the_lock(): void
    {
        $member = $this->user($this->busbar);
        $subtask = $this->subtask($this->busbar, CabinetSubtask::ASSIGNMENT_ACCEPTED);
        $item = $subtask->checklists()->first();
        $this->assertTrue($item->subtask->isChecklistEditableBy($member));   // what the page's check saw

        CabinetSubtask::whereKey($subtask->id)->update(['department_id' => null, 'assignment_status' => CabinetSubtask::ASSIGNMENT_UNASSIGNED]);   // meanwhile

        try {
            app(ProgressService::class)->toggleChecklist($item, true, $member, fn (CabinetSubtask $now) => $now->isChecklistEditableBy($member) || abort(403));
            $this->fail('the tick went through');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertFalse($item->fresh()->is_completed);
        $this->assertSame(0, ActivityLog::where('loggable_type', CabinetChecklist::class)->whereIn('action', ['checked', 'unchecked'])->count());
        $this->assertSame(0, $subtask->fresh()->progress);
    }

    public function test_a_tick_on_an_item_deleted_meanwhile_changes_nothing(): void
    {
        $admin = $this->user(null, User::ROLE_ADMIN);
        $subtask = $this->subtask($this->busbar, CabinetSubtask::ASSIGNMENT_ACCEPTED);
        $item = $subtask->checklists()->first();
        CabinetChecklist::whereKey($item->id)->first()->delete();

        app(ProgressService::class)->toggleChecklist($item, true, $admin);

        $this->assertFalse((bool) CabinetChecklist::withTrashed()->find($item->id)->is_completed);
        $this->assertSame(0, ActivityLog::where('loggable_type', CabinetChecklist::class)->whereIn('action', ['checked', 'unchecked'])->count());
    }

    public function test_a_stale_copy_of_the_item_still_ticks_and_counts_right(): void
    {
        $admin = $this->user(null, User::ROLE_ADMIN);
        $subtask = $this->subtask($this->busbar, CabinetSubtask::ASSIGNMENT_ACCEPTED);
        [$a, $b] = $subtask->checklists()->orderBy('id')->get()->all();
        $staleA = CabinetChecklist::find($a->id);
        app(ProgressService::class)->toggleChecklist($b, true, $admin);   // someone else, first

        app(ProgressService::class)->toggleChecklist($staleA, true, $admin);

        $this->assertSame(100, $subtask->fresh()->progress);
        $this->assertSame(100, $this->task->fresh()->progress);
        $this->assertSame('1/2', ActivityLog::where('loggable_id', $a->id)->where('action', 'checked')->sole()->changes['progress']['old']);
    }

    public function test_a_notice_waits_for_the_save_and_a_save_undone_sends_none(): void
    {
        $pm = $this->user($this->busbar, User::ROLE_PROJECT_MANAGER);
        $member = $this->user($this->busbar);
        $subtask = $this->subtask(null, CabinetSubtask::ASSIGNMENT_UNASSIGNED);
        $this->actingAs($pm)->patchJson(route('cabinet-subtasks.department', $subtask), ['department_id' => $this->busbar->id])->assertOk();   // the PM hands it out
        $before = $pm->notifications()->count();

        try {
            DB::transaction(function () use ($subtask, $member) {
                app(SubtaskAssignmentService::class)->reject($subtask->fresh(), $member, 'ไม่ใช่งานของเรา');
                throw new \RuntimeException('undone');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame($before, $pm->notifications()->count());
        $this->assertSame(CabinetSubtask::ASSIGNMENT_ASSIGNED, $subtask->fresh()->assignment_status);

        app(SubtaskAssignmentService::class)->reject($subtask->fresh(), $member, 'ไม่ใช่งานของเรา');
        $this->assertStringContainsString('ไม่ใช่งานของเรา', $pm->notifications()->latest()->first()->data['latest']);
    }
}
