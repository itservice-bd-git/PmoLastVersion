<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Cabinet;

/**
 * Copies an existing Cabinet's Task/SubTask/Checklist tree into another
 * (freshly created, empty) Cabinet - for cabinets that share the same
 * production structure (and, usually, the same schedule) as one already
 * built out/tweaked, without going back through a CabinetTemplate.
 * Start/due dates carry over (the new cabinet is expected to run on the same
 * schedule); progress/status/completion dates and the assignment workflow
 * (accepted/started/completed) reset, since the copy hasn't actually done
 * any of this work yet.
 */
class CabinetCopyService
{
    public function copyFrom(Cabinet $source, Cabinet $target): void
    {
        $tasks = $source->tasks->map(fn ($t) => [
            'fields' => [
                'cabinet_task_template_id' => $t->cabinet_task_template_id, 'name' => $t->name, 'description' => $t->description,
                'weight' => $t->weight, 'sequence' => $t->sequence, 'start_date' => $t->start_date, 'due_date' => $t->due_date,
                // completed_date is deliberately left out - the copy hasn't done any of this work yet.
            ],
            'subtasks' => $t->subtasks->map(fn ($s) => [
                'key' => $s->id, 'department_id' => $s->department_id,
                'fields' => [
                    'cabinet_subtask_template_id' => $s->cabinet_subtask_template_id, 'name' => $s->name, 'description' => $s->description,
                    'sequence' => $s->sequence, 'start_date' => $s->start_date, 'due_date' => $s->due_date,
                ],
                'checklists' => $s->checklists->map(fn ($c) => [
                    'checklist_template_id' => $c->checklist_template_id, 'name' => $c->name, 'description' => $c->description, 'sequence' => $c->sequence,
                ]),
            ]),
        ]);
        ['counts' => $counts, 'made' => $made] = app(CabinetTree::class)->build($target, $tasks);   // made: source sub task id => the copy's, for the pairs that compare checklists

        app(SubtaskPairs::class)->copyFromCabinet($made);

        ActivityLog::record(
            $target->project_id,
            auth()->id(),
            $target,
            'copied_from_cabinet',
            "คัดลอกตู้ {$target->mo_no} จากตู้ {$source->mo_no} ({$counts['tasks']} Tasks, {$counts['subtasks']} Sub Tasks, {$counts['checklists']} Checklists, จ่ายงานให้แผนกแล้ว {$counts['assigned']} Sub Tasks)"
        );
    }
}
