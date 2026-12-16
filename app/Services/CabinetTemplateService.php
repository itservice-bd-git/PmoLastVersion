<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Cabinet;
use App\Models\CabinetTemplate;

/**
 * Copies a CabinetTemplate's Task/SubTask/Checklist definitions into a
 * cabinet's own real records. After the copy, the cabinet owns its data
 * completely - editing a cabinet's tasks never touches the master template.
 */
class CabinetTemplateService
{
    public function applyToCabinet(Cabinet $cabinet, CabinetTemplate $template): void
    {
        $cabinet->cabinet_template_id = $template->id;
        $cabinet->save();

        $tasks = $template->taskTemplates->map(fn ($t) => [
            'fields' => ['cabinet_task_template_id' => $t->id, 'name' => $t->name, 'description' => $t->description, 'weight' => $t->weight, 'sequence' => $t->sequence],
            'subtasks' => $t->subtaskTemplates->map(fn ($s) => [
                'key' => $s->id, 'department_id' => $s->department_id,
                'fields' => ['cabinet_subtask_template_id' => $s->id, 'name' => $s->name, 'description' => $s->description, 'sequence' => $s->sequence],
                'checklists' => $s->checklistTemplates->map(fn ($c) => [
                    'checklist_template_id' => $c->id, 'name' => $c->name, 'description' => $c->description, 'sequence' => $c->sequence,
                ]),
            ]),
        ]);
        ['counts' => $counts, 'made' => $made] = app(CabinetTree::class)->build($cabinet, $tasks);   // made: template sub task id => the cabinet's, for the pairs that compare checklists

        app(SubtaskPairs::class)->copyFromTemplate($made);

        ActivityLog::record(
            $cabinet->project_id,
            auth()->id(),
            $cabinet,
            'template_applied',
            "สร้างโครงสร้างงานให้ตู้ {$cabinet->mo_no} จากเทมเพลต \"{$template->name}\" ({$counts['tasks']} Tasks, {$counts['subtasks']} Sub Tasks, {$counts['checklists']} Checklists, จ่ายงานให้แผนกแล้ว {$counts['assigned']} Sub Tasks)"
        );
    }
}
