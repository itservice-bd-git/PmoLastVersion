<?php

namespace Tests\Feature;

use App\Models\Cabinet;
use App\Models\CabinetSubtask;
use App\Models\CabinetTask;
use App\Models\Department;
use App\Models\Project;
use App\Models\User;
use App\Services\ProgressService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Project $project;

    private CabinetSubtask $subtask;

    private Department $wiring;

    protected function setUp(): void
    {
        parent::setUp();

        $this->wiring = Department::create(['name' => 'Wiring', 'code' => 'WIR']);
        $this->admin = User::forceCreate(['name' => 'Admin', 'email' => 'exp@example.com', 'password' => 'secret-pass', 'role' => User::ROLE_ADMIN, 'is_active' => true]);
        $this->actingAs($this->admin);

        $this->project = Project::forceCreate(['project_no' => 'P-1', 'project_name' => '=HYPERLINK("x")', 'customer_name' => 'บริษัท ก', 'status' => 'planning']);
        $cabinet = Cabinet::forceCreate(['project_id' => $this->project->id, 'mo_no' => 'MO-1', 'cabinet_name' => 'Cab', 'quantity' => 1, 'status' => 'not_started', 'progress' => 0]);
        $task = CabinetTask::forceCreate(['cabinet_id' => $cabinet->id, 'name' => 'Task', 'status' => 'not_started', 'progress' => 0]);
        $this->subtask = CabinetSubtask::forceCreate(['cabinet_task_id' => $task->id, 'name' => 'Power Wiring', 'status' => 'not_started', 'progress' => 0,
            'department_id' => $this->wiring->id, 'assignment_status' => CabinetSubtask::ASSIGNMENT_ASSIGNED, 'start_date' => '2026-10-01', 'due_date' => '2026-10-10']);
    }

    private function csv($response): string
    {
        $response->assertOk();
        $this->assertStringStartsWith('text/csv', $response->headers->get('Content-Type'));
        $body = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $body, 'Excel needs the UTF-8 BOM for Thai text');

        return $body;
    }

    public function test_projects_csv_follows_the_list_filters_and_neutralises_formulas(): void
    {
        Project::forceCreate(['project_no' => 'P-2', 'project_name' => 'Other', 'customer_name' => 'X', 'status' => 'completed']);

        $body = $this->csv($this->get(route('projects.export', ['status' => 'planning'])));

        $this->assertStringContainsString('P-1', $body);
        $this->assertStringNotContainsString('P-2', $body);
        $this->assertStringContainsString("'=HYPERLINK", $body);
        $this->assertStringContainsString('บริษัท ก', $body);
    }

    public function test_my_department_csv_matches_the_screen_scope(): void
    {
        $body = $this->csv($this->get(route('my-department.export', ['from' => '2026-10-01', 'to' => '2026-10-31', 'department_id' => $this->wiring->id])));

        $this->assertStringContainsString('Power Wiring', $body);
        $this->assertStringContainsString('10/10/2569', $body);

        $member = User::forceCreate(['name' => 'W', 'email' => 'w2@example.com', 'password' => 'secret-pass', 'role' => User::ROLE_MEMBER, 'department_id' => $this->wiring->id, 'is_active' => true]);
        $other = Department::create(['name' => 'Busbar', 'code' => 'BUS']);
        $this->actingAs($member)
            ->get(route('my-department.export', ['from' => '2026-10-01', 'to' => '2026-10-31', 'department_id' => $other->id]))
            ->assertForbidden();
    }

    public function test_activity_csv_flattens_the_tree_with_its_path(): void
    {
        $checklist = $this->subtask->checklists()->create(['name' => 'Done', 'is_completed' => false, 'sequence' => 1]);
        app(ProgressService::class)->toggleChecklist($checklist, true, $this->admin);

        $body = $this->csv($this->get(route('projects.activity-export', $this->project)));

        $this->assertStringContainsString('MO-1 › Task › Power Wiring › Done', $body);
        $this->assertStringContainsString('ทำเครื่องหมายเสร็จ', $body);
        $this->assertStringContainsString('0/1 → 1/1', $body);

        $this->assertStringNotContainsString('MO-1 › Task', $this->csv($this->get(route('projects.activity-export', [$this->project, 'q' => 'zzz-none']))));
    }

    public function test_cabinets_csv_lists_each_project_then_its_cabinets(): void
    {
        $this->travelTo('2026-12-09');
        $first = Cabinet::where('mo_no', 'MO-1')->first();
        $first->update(['due_date' => '2026-12-01', 'status' => 'in_progress']);   // 8 days late
        $done = Cabinet::forceCreate(['project_id' => $this->project->id, 'mo_no' => 'MO-2', 'cabinet_name' => 'Cab 2', 'quantity' => 1, 'status' => 'completed', 'progress' => 100, 'due_date' => '2026-12-20']);
        $task = CabinetTask::forceCreate(['cabinet_id' => $done->id, 'name' => 'Task', 'status' => 'completed', 'progress' => 100]);
        CabinetSubtask::forceCreate(['cabinet_task_id' => $task->id, 'name' => 'Power Wiring', 'status' => 'completed', 'progress' => 100,
            'department_id' => $this->wiring->id, 'assignment_status' => CabinetSubtask::ASSIGNMENT_COMPLETED]);
        \App\Models\ProjectFat::forceCreate(['project_id' => $this->project->id, 'round' => 1, 'fat_date' => '2026-11-20', 'status' => \App\Models\ProjectFat::PASSED, 'cabinet_ids' => []]);
        \App\Models\ProjectDelivery::forceCreate(['project_id' => $this->project->id, 'round' => 1, 'delivery_date' => '2026-12-05', 'status' => \App\Models\ProjectDelivery::DELIVERED, 'cabinet_ids' => [$done->id]]);
        $closed = Project::forceCreate(['project_no' => 'P-9', 'project_name' => 'Closed', 'customer_name' => 'X', 'status' => 'in_progress']);
        Cabinet::forceCreate(['project_id' => $closed->id, 'mo_no' => 'MO-9', 'cabinet_name' => 'Old', 'quantity' => 1, 'status' => 'completed', 'progress' => 100]);
        $closed->update(['status' => 'completed']);

        $lines = fn (array $q) => array_map('str_getcsv', array_filter(explode("\n", substr($this->csv($this->get(route('projects.export-cabinets', $q + ['layout' => 'table']))), 3))));
        // the rows, each keyed by its column title
        $rows = fn (array $q) => array_map(fn ($r) => array_combine(($l = $lines($q))[0], $r), array_slice($lines($q), 1));
        // each row as "kind project MO task subtask"
        $shape = fn (array $q) => array_map(fn ($r) => trim(preg_replace('/\s+/', ' ', implode(' ', [$r['แถว'], $r['Project No.'], $r['MO No.'], $r['Task'] ?? '', $r['Sub Task'] ?? '']))), $rows($q));
        $everything = ['rows' => ['project', 'cabinet', 'task', 'subtask']];

        // the columns: whose row, then MO No., ชื่อตู้, (Task, Sub Task when in the file), กำหนดส่ง, ขนาด, จำนวน, สถานะ
        $this->assertSame(['แถว', 'Project No.', 'ชื่อโครงการ', 'MO No.', 'ชื่อตู้', 'วันเริ่ม', 'กำหนดเสร็จ', 'ขนาด', 'จำนวน', 'สถานะ'], $lines([])[0]);
        $this->assertSame(['แถว', 'Project No.', 'ชื่อโครงการ', 'MO No.', 'ชื่อตู้', 'Task', 'Sub Task', 'วันเริ่ม', 'กำหนดเสร็จ', 'ขนาด', 'จำนวน', 'สถานะ'], $lines($everything)[0]);

        // a Task without dates of its own: the span of its Sub Tasks
        $task1 = $rows(['rows' => ['task'], 't_status' => 'open'])[0];
        $this->assertSame(['01/10/2569', '10/10/2569'], [$task1['วันเริ่ม'], $task1['กำหนดเสร็จ']]);
        $this->assertSame(['Task P-1 MO-1 Task'], $shape(['rows' => ['task'], 't_status' => 'late']), 'late by its Sub Tasks\' latest due');

        $this->assertSame(['โครงการ P-1', 'ตู้ P-1 MO-1', 'ตู้ P-1 MO-2'], $shape([]), 'nothing ticked: the project and cabinet rows; the open projects only, as the list');
        $this->assertSame(['โครงการ P-1', 'ตู้ P-1 MO-1', 'Task P-1 MO-1 Task', 'Sub Task P-1 MO-1 Task Power Wiring', 'ตู้ P-1 MO-2', 'Task P-1 MO-2 Task', 'Sub Task P-1 MO-2 Task Power Wiring'],
            $shape($everything), 'every kind ticked: under each project its cabinets, under each its Tasks and Sub Tasks');
        $this->assertSame(['Task P-1 MO-1 Task', 'Task P-1 MO-2 Task'], $shape(['rows' => ['task']]), 'Tasks alone');

        $all = $rows([]);
        $this->assertSame(["'=HYPERLINK(\"x\")", '2 ตู้', 'วางแผน'], [$all[0]['ชื่อโครงการ'], $all[0]['จำนวน'], $all[0]['สถานะ']], 'the project row, formulas neutralised');
        $this->assertSame(['MO-1', 'Cab', '01/12/2569', '1', 'กำลังดำเนินการ'], [$all[1]['MO No.'], $all[1]['ชื่อตู้'], $all[1]['กำหนดเสร็จ'], $all[1]['จำนวน'], $all[1]['สถานะ']]);

        // only the Sub Tasks picked: no project / cabinet / Task rows, but each row says whose it is
        $sub = $rows(['rows' => ['subtask'], 'st_names' => ['Power Wiring'], 'st_status' => 'open']);
        $this->assertSame([['แถว' => 'Sub Task', 'Project No.' => 'P-1', 'ชื่อโครงการ' => "'=HYPERLINK(\"x\")", 'MO No.' => 'MO-1', 'ชื่อตู้' => 'Cab',
            'Task' => 'Task', 'Sub Task' => 'Power Wiring', 'วันเริ่ม' => '01/10/2569', 'กำหนดเสร็จ' => '10/10/2569', 'ขนาด' => '', 'จำนวน' => '', 'สถานะ' => 'รอรับงาน']], $sub);

        // Sub Task: name and status - only the cabinets with a matching one, and only those rows
        $this->assertSame(['โครงการ P-1', 'ตู้ P-1 MO-1', 'Task P-1 MO-1 Task', 'Sub Task P-1 MO-1 Task Power Wiring'], $shape($everything + ['st_names' => ['Power Wiring'], 'st_status' => 'open']));
        $this->assertSame('1 ตู้', $rows(['st_status' => 'open'])[0]['จำนวน']);
        $this->assertSame(['โครงการ P-1', 'ตู้ P-1 MO-1'], $shape(['st_status' => 'late']));
        $this->assertSame(['โครงการ P-1', 'ตู้ P-1 MO-2'], $shape(['st_names' => ['Power Wiring'], 'st_status' => 'COMPLETED']));
        $this->assertSame(['โครงการ P-1', 'ตู้ P-1 MO-1'], $shape(['st_status' => 'ASSIGNED']));
        $this->assertSame([], $shape(['st_names' => ['No such work']]), 'no cabinet left: the project is left out too');

        // Task: name and status; with a Sub Task condition too, the Task must hold a matching Sub Task
        $this->assertSame(['Task P-1 MO-1 Task'], $shape(['rows' => ['task'], 't_names' => ['Task'], 't_status' => 'open']), 'the Task picked alone, none of its Sub Tasks');
        $this->assertSame(['โครงการ P-1', 'ตู้ P-1 MO-1', 'Task P-1 MO-1 Task', 'Sub Task P-1 MO-1 Task Power Wiring'], $shape($everything + ['t_names' => ['Task'], 't_status' => 'open']), 'a Task condition alone: all its Sub Tasks');
        $this->assertSame(['โครงการ P-1', 'ตู้ P-1 MO-2'], $shape(['t_status' => 'completed']));
        $this->assertSame([], $shape(['t_names' => ['Task'], 't_status' => 'open', 'st_status' => 'COMPLETED']), 'its Task is open but its Sub Task is not done');

        // the cabinet's own filters
        $this->assertSame(['โครงการ P-1', 'ตู้ P-1 MO-1'], $shape(['cab_status' => 'late']));
        $this->assertSame(['โครงการ P-1', 'ตู้ P-1 MO-2'], $shape(['shipped' => 'yes']));
        $this->assertSame(['โครงการ P-1', 'ตู้ P-1 MO-2'], $shape(['cab_from' => '2026-12-31', 'cab_to' => '2026-12-10']), 'from / to the wrong way round: swapped');
        $this->assertSame(['โครงการ P-1', 'ตู้ P-1 MO-1', 'ตู้ P-1 MO-2', 'โครงการ P-9', 'ตู้ P-9 MO-9'], $shape(['status' => 'all']), 'the list\'s ทั้งหมด tab: closed projects too');
        $this->assertSame([], $shape(['q' => 'nothing-like-this']));
    }

    public function test_cabinets_report_groups_each_project_under_its_heading(): void
    {
        $this->travelTo('2026-12-09');
        Cabinet::where('mo_no', 'MO-1')->update(['due_date' => '2026-12-01', 'status' => 'in_progress']);
        $this->project->update(['due_date' => '2026-12-20']);   // the list puts the nearer due date first
        $other = Project::forceCreate(['project_no' => 'P-2', 'project_name' => 'Second', 'customer_name' => 'ลูกค้า 2', 'status' => 'in_progress', 'due_date' => '2026-12-31']);
        Cabinet::forceCreate(['project_id' => $other->id, 'mo_no' => 'MO-5', 'cabinet_name' => 'Cab 5', 'quantity' => 1, 'status' => 'not_started', 'progress' => 0]);

        $lines = fn (array $q) => array_map(fn ($l) => $l === '' ? [] : str_getcsv($l), explode("\n", rtrim(substr($this->csv($this->get(route('projects.export-cabinets', $q))), 3), "\n")));

        // the default: a heading per project, its column titles, its cabinets, a blank line before the next
        $r = $lines([]);
        $this->assertStringStartsWith('โครงการ P-1  ', $r[0][0]);
        $this->assertStringContainsString('ลูกค้า: บริษัท ก', $r[0][0]);
        $this->assertStringContainsString('1 ตู้', $r[0][0]);
        $this->assertSame(['MO No.', 'ชื่อตู้', 'วันเริ่ม', 'กำหนดเสร็จ', 'ขนาด', 'จำนวน', 'สถานะ'], $r[1], 'no Task rows ticked: no Task column');
        $this->assertSame(['MO-1', 'Cab', '', '01/12/2569', '', '1', 'กำลังดำเนินการ'], $r[2]);
        $this->assertSame([], $r[3], 'a blank line between projects');
        $this->assertStringStartsWith('โครงการ P-2  ', $r[4][0]);
        $this->assertStringContainsString('กำหนดส่ง 31/12/2569', $r[4][0]);
        $this->assertSame('MO-5', $r[6][0]);

        // the work under its cabinet: the parent's columns blank under its own row
        $r = $lines(['rows' => ['cabinet', 'subtask'], 'st_names' => ['Power Wiring']]);
        $this->assertSame(['MO No.', 'ชื่อตู้', 'Task', 'Sub Task', 'วันเริ่ม', 'กำหนดเสร็จ', 'ขนาด', 'จำนวน', 'สถานะ'], $r[1]);
        $this->assertSame(['MO-1', 'Cab', '', ''], array_slice($r[2], 0, 4));
        $this->assertSame(['', '', 'Task', 'Power Wiring', '01/10/2569', '10/10/2569', '', '', 'รอรับงาน'], $r[3], 'no Task row: its name on the Sub Task row');
        $this->assertCount(4, $r, 'P-2 has no Power Wiring: left out');

        // Sub Tasks alone: each row says which cabinet
        $r = $lines(['rows' => ['subtask'], 'st_names' => ['Power Wiring']]);
        $this->assertSame(['MO-1', 'Cab', 'Task', 'Power Wiring'], array_slice($r[2], 0, 4));
    }

    public function test_a_task_name_that_is_a_sub_task_name_too_is_offered_under_sub_task_only(): void
    {
        $cabinet = Cabinet::where('mo_no', 'MO-1')->first();
        $task = CabinetTask::forceCreate(['cabinet_id' => $cabinet->id, 'name' => 'ส่งมอบ / DELIVERY', 'status' => 'not_started', 'progress' => 0]);
        CabinetSubtask::forceCreate(['cabinet_task_id' => $task->id, 'name' => 'ส่งมอบ / DELIVERY ', 'status' => 'not_started', 'progress' => 0]);

        $names = \App\Services\CabinetExport::names();

        $this->assertSame(['Task'], $names['tasks']->all());
        $this->assertSame(['Power Wiring', 'ส่งมอบ / DELIVERY'], $names['subtasks']->all());
    }

    public function test_cabinets_csv_needs_the_export_permission(): void
    {
        $this->get(route('projects.index'))->assertSee('ดาวน์โหลดตู้ (CSV)');

        $viewer = User::forceCreate(['name' => 'V', 'email' => 'v@example.com', 'password' => 'secret-pass', 'role' => User::ROLE_MEMBER, 'is_active' => true]);
        $this->actingAs($viewer)->get(route('projects.export-cabinets'))->assertForbidden();
    }
}
