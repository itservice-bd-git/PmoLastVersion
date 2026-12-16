<?php

namespace App\Services;

use App\Models\Cabinet;
use App\Models\CabinetSubtask;
use Illuminate\Database\Eloquent\Model;

/**
 * Makes a cabinet's Task → Sub Task → Checklist rows from a shape: what CabinetTemplateService (a template) and
 * CabinetCopyService (another cabinet) both do, in one place. Every row starts not started, at 0%, nothing ticked; a Sub
 * Task with a department is handed to it (CabinetSubtask::initialAssignment).
 */
class CabinetTree
{
    /**
     * The fields of each row come from the caller; a sub task's key is the source's own id (a template's, or the other
     * cabinet's), for SubtaskPairs to pair the new ones as the source's were.
     *
     * @param  iterable<array{fields: array, subtasks: iterable<array{key: int, department_id: ?int, fields: array, checklists: iterable<array>}>}>  $tasks
     * @return array{counts: array{tasks: int, subtasks: int, checklists: int, assigned: int}, made: array<int, int>}
     */
    public function build(Cabinet $cabinet, iterable $tasks): array
    {
        $counts = ['tasks' => 0, 'subtasks' => 0, 'checklists' => 0, 'assigned' => 0];
        $made = [];

        // Suppressed: logging every copied row would bury the timeline in boilerplate noise; the caller writes one entry.
        Model::withoutEvents(function () use ($cabinet, $tasks, &$counts, &$made) {
            foreach ($tasks as $t) {
                $task = $cabinet->tasks()->create($t['fields'] + ['status' => 'not_started', 'progress' => 0]);
                $counts['tasks']++;

                foreach ($t['subtasks'] as $s) {
                    $subtask = $task->subtasks()->create($s['fields'] + ['status' => 'not_started', 'progress' => 0]
                        + CabinetSubtask::initialAssignment($s['department_id']));
                    $made[$s['key']] = $subtask->id;
                    $counts['subtasks']++;
                    $counts['assigned'] += $subtask->department_id ? 1 : 0;

                    foreach ($s['checklists'] as $c) {
                        $subtask->checklists()->create($c + ['is_completed' => false]);
                        $counts['checklists']++;
                    }
                }
            }
        });

        return ['counts' => $counts, 'made' => $made];
    }
}
