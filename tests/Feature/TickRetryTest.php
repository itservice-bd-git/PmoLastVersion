<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Cabinet;
use App\Models\CabinetChecklist;
use App\Models\CabinetSubtask;
use App\Models\CabinetTask;
use App\Models\Project;
use App\Models\User;
use App\Services\ProgressService;
use Tests\TestCase;

/**
 * A tick MySQL stopped for a deadlock is run again from the start (ProgressService::ATTEMPTS) and lands once. Not in a
 * test transaction (a fresh in-memory database of its own): Laravel only runs the outermost save again.
 */
class TickRetryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->artisan('migrate');
    }

    public function test_a_tick_stopped_by_a_deadlock_after_it_wrote_runs_again_and_lands_once(): void
    {
        $admin = User::forceCreate(['name' => 'Admin', 'email' => 'retry@example.com', 'password' => 'secret-pass', 'role' => User::ROLE_ADMIN, 'is_active' => true]);
        $project = Project::forceCreate(['project_no' => 'P-R', 'project_name' => 'Retry', 'customer_name' => 'C', 'status' => 'planning']);
        $cabinet = Cabinet::forceCreate(['project_id' => $project->id, 'mo_no' => 'MO-R', 'cabinet_name' => 'Cab', 'quantity' => 1, 'status' => 'not_started', 'progress' => 0]);
        $task = CabinetTask::forceCreate(['cabinet_id' => $cabinet->id, 'name' => 'Work', 'status' => 'not_started', 'progress' => 0, 'sequence' => 1]);
        $subtask = CabinetSubtask::forceCreate(['cabinet_task_id' => $task->id, 'name' => 'Step', 'status' => 'not_started', 'progress' => 0]);
        $item = $subtask->checklists()->create(['name' => 'A', 'is_completed' => false, 'sequence' => 1]);
        $subtask->checklists()->create(['name' => 'B', 'is_completed' => false, 'sequence' => 2]);

        $stopped = 0;
        ActivityLog::creating(function () use (&$stopped) {   // the item is already saved in this try: the deadlock undoes it
            if ($stopped++ === 0) {
                throw new \PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction');
            }
        });

        app(ProgressService::class)->toggleChecklist($item, true, $admin);

        $this->assertSame(2, $stopped);
        $this->assertTrue($item->fresh()->is_completed);
        $this->assertSame(1, ActivityLog::where('loggable_type', CabinetChecklist::class)->where('action', 'checked')->count());
        $this->assertSame([50, 50, 50], [$subtask->fresh()->progress, $task->fresh()->progress, $cabinet->fresh()->progress]);
    }
}
