<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Cabinet;
use App\Models\CabinetChecklist;
use App\Models\CabinetSubtask;
use App\Models\CabinetTask;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A tick sent twice (a double click, or a click the page sent again) changes nothing the second time: no second log row,
 * the count stays right. "กดแล้วเด้ง": the page keeps a second click from going out; this is the server's side of it.
 */
class ChecklistTickTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_tick_sent_twice_is_logged_once_and_an_untick_after_it_still_works(): void
    {
        $admin = User::forceCreate(['name' => 'Admin', 'email' => 'tick@example.com', 'password' => 'secret-pass', 'role' => User::ROLE_ADMIN, 'is_active' => true]);
        $project = Project::forceCreate(['project_no' => 'P-T', 'project_name' => 'Tick', 'customer_name' => 'C', 'status' => 'planning']);
        $cabinet = Cabinet::forceCreate(['project_id' => $project->id, 'mo_no' => 'MO-T', 'cabinet_name' => 'Cab', 'quantity' => 1, 'status' => 'not_started', 'progress' => 0]);
        $task = CabinetTask::forceCreate(['cabinet_id' => $cabinet->id, 'name' => 'Work', 'status' => 'not_started', 'progress' => 0, 'sequence' => 1]);
        $subtask = CabinetSubtask::forceCreate(['cabinet_task_id' => $task->id, 'name' => 'Step', 'status' => 'not_started', 'progress' => 0]);
        $a = $subtask->checklists()->create(['name' => 'A', 'is_completed' => false, 'sequence' => 1]);
        $subtask->checklists()->create(['name' => 'B', 'is_completed' => false, 'sequence' => 2]);
        $logs = fn (string $action) => ActivityLog::where('loggable_type', CabinetChecklist::class)->where('loggable_id', $a->id)->where('action', $action)->count();

        $this->actingAs($admin)->patchJson(route('checklists.toggle', $a), ['is_completed' => true])->assertOk()->assertJsonPath('checklist.is_completed', true);
        $this->actingAs($admin)->patchJson(route('checklists.toggle', $a), ['is_completed' => true])->assertOk()->assertJsonPath('checklist.is_completed', true)
            ->assertJsonPath('subtask.completed_checklists', 1);
        $this->assertSame(1, $logs('checked'));
        $this->assertSame(50, $subtask->fresh()->progress);

        $this->actingAs($admin)->patchJson(route('checklists.toggle', $a), ['is_completed' => false])->assertOk()->assertJsonPath('checklist.is_completed', false);
        $this->assertSame(1, $logs('unchecked'));
        $this->assertFalse($a->fresh()->is_completed);
    }
}
