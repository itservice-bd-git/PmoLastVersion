<?php

namespace Tests\Feature;

use App\Models\Cabinet;
use App\Models\CabinetChecklist;
use App\Models\CabinetSubtask;
use App\Models\CabinetTask;
use App\Models\Department;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** /planning/board - the Planning page written as a normal Blade + Alpine page (no embedded SPA). */
class PlanningBoardPageTest extends TestCase
{
    use RefreshDatabase;

    private Department $busbar;

    private Department $wiring;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-07 09:00:00');
        $this->busbar = Department::create(['name' => 'Busbar', 'code' => 'BUS', 'is_active' => true]);
        $this->wiring = Department::create(['name' => 'Wiring', 'code' => 'WIR', 'is_active' => true]);

        $project = Project::forceCreate(['project_no' => 'P-1', 'project_name' => 'MDB <b>x</b>', 'customer_name' => 'C', 'status' => 'in_progress', 'priority' => 'high', 'start_date' => '2026-10-01', 'due_date' => '2026-10-31']);
        $cab = Cabinet::forceCreate(['project_id' => $project->id, 'mo_no' => 'MO-1', 'cabinet_name' => 'Cab', 'quantity' => 1, 'status' => 'not_started', 'progress' => 0]);
        $task = CabinetTask::forceCreate(['cabinet_id' => $cab->id, 'name' => 'T', 'status' => 'not_started', 'progress' => 0]);
        foreach ([$this->busbar, $this->wiring] as $d) {
            $s = CabinetSubtask::forceCreate(['cabinet_task_id' => $task->id, 'name' => $d->name, 'department_id' => $d->id, 'assignment_status' => 'ACCEPTED', 'due_date' => '2026-10-20', 'status' => 'not_started', 'progress' => 0]);
            CabinetChecklist::forceCreate(['cabinet_subtask_id' => $s->id, 'name' => 'secret-'.$d->code, 'is_completed' => false, 'sequence' => 1]);
        }
    }

    private function user(?Department $d, string $role = 'member'): User
    {
        static $n = 0;

        return User::forceCreate(['name' => 'U'.++$n, 'email' => 'board'.$n, 'password' => 'secret-pass', 'role' => $role, 'department_id' => $d?->id, 'is_active' => true]);
    }

    public function test_guests_go_to_login(): void
    {
        $this->get(route('planning.board'))->assertRedirect(route('login'));
    }

    public function test_the_page_is_a_normal_blade_page_with_one_alpine_component(): void
    {
        $res = $this->actingAs($this->user($this->busbar, 'project_manager'))->get(route('planning.board'))->assertOk();
        $html = $res->getContent();

        // the app layout (sidebar etc.), not a stand-alone page
        $this->assertStringContainsString('Avatar Electric', $html);
        $this->assertStringContainsString('x-data="planningBoard(', $html);
        foreach (['งานที่ต้องเสร็จ', 'ไทม์ไลน์', 'แดชบอร์ด', "mode = 'fat'", "mode = 'del'", 'evCount().wait', 'ส่งต่อแผนก', 'Activity', 'ลบโครงการ'] as $needle) {
            $this->assertStringContainsString($needle, $html, "missing: $needle");
        }
        $this->assertStringContainsString("Alpine.data('planningBoard'", file_get_contents(resource_path('js/planning/index.js')), 'the component lives in the bundle');
        $this->assertStringContainsString("import('./planning')", file_get_contents(resource_path('js/app.js')), 'fetched on the Planning page only');
        $this->assertMatchesRegularExpression('#planning.{1,8}sync#', $html, 'edits go through the existing operations endpoint (@js escapes the slash)');
        $this->assertStringNotContainsString('__PMO__', $html, 'no embedded SPA / config script');
        $this->assertNotNull($res->headers->get('Server-Timing'));
        // the page's own templates only (~90 KB of Blade + the app layout), not the 600 KB single-file SPA, and not its script:
        // the Alpine component moved into the cached bundle (resources/js/planning/, was planning-board.js), so the page dropped from ~290 KB.
        // gzip (GzipResponse) sends a small fraction of it. (240 -> 256 KB with the project window's "หมายเหตุ" tab, 2026-10;
        // 256 -> 260 KB with "เลื่อน n" and "เลื่อน / แก้วัน", 2026-11; 260 -> 270 KB with การจัดส่ง, 2026-11; 270 -> 275 KB with the
        // dashboard table laid out as the projects list, 2026-11; 275 -> 280 KB with the งานขนส่ง tag on the month / timeline bars, 2026-11; 280 -> 285 KB with the
        // delivery department's รอบส่ง window, 2026-11; 285 -> 300 KB with the round cards, the ทั้งหมด / รอบส่ง / งาน Sub Task tabs
        // and หมายเหตุรายวัน (its badge on every day of the month grid + its window), 2026-11.)
        $this->assertLessThan(300 * 1024, strlen($html));
    }

    public function test_pmo_roles_can_edit_and_department_users_start_on_their_own_department(): void
    {
        $pm = $this->actingAs($this->user($this->busbar, 'project_manager'))->get(route('planning.board'))->assertOk()->viewData('config');
        $this->assertTrue($pm['canEdit']);
        $this->assertSame('', $pm['myDept'], 'PMO roles see every department');

        $member = $this->actingAs($this->user($this->busbar))->get(route('planning.board'))->assertOk()->viewData('config');
        $this->assertFalse($member['canEdit'], 'project data and dates: Admin / PM only');
        $this->assertFalse($member['isPmo']);
        $this->assertTrue($pm['isPmo']);
        $this->assertSame('d_'.$this->busbar->id, $member['myDept']);
    }

    public function test_a_department_user_only_receives_their_own_departments_data(): void
    {
        $me = $this->user($this->busbar);
        $html = $this->actingAs($me)->get(route('planning.board'))->assertOk()->getContent();
        $this->assertStringNotContainsString('secret-', $html, 'the board carries checklist counts only - the items come with the project');

        // the project's items, when its window opens: still only my department's
        $json = $this->actingAs($me)->getJson(route('planning.project', Project::first()))->assertOk()->getContent();
        $this->assertStringContainsString('secret-BUS', $json);
        $this->assertStringNotContainsString('secret-WIR', $json, "another department's checklist items never reach the page");
    }

    public function test_the_board_counts_each_departments_items_and_the_project_brings_them(): void
    {
        $cab = fn ($u) => $this->actingAs($u)->get(route('planning.board'))->viewData('config')['root']['boards']['pmo']['tasks'][0]['subtasks'][0];

        $board = $cab($this->user($this->busbar, 'admin'));
        $this->assertSame([], $board['checklist']);
        $this->assertSame(['d_'.$this->busbar->id => [0, 1], 'd_'.$this->wiring->id => [0, 1]], (array) $board['prog']);
        $this->assertSame(['d_'.$this->busbar->id], array_keys((array) $cab($this->user($this->busbar))['prog']), 'a department counts only its own items');

        $full = $this->actingAs($this->user($this->busbar, 'admin'))->getJson(route('planning.project', Project::first()))->assertOk()->json('tasks.0.subtasks.0');
        $this->assertCount(2, $full['checklist']);
        $this->assertArrayNotHasKey('prog', $full);
    }

    public function test_the_poll_sends_only_the_projects_that_changed(): void
    {
        $admin = $this->user($this->busbar, 'admin');
        $other = Project::forceCreate(['project_no' => 'P-2', 'project_name' => 'Two', 'customer_name' => 'C', 'status' => 'in_progress', 'priority' => 'low', 'start_date' => '2026-10-01', 'due_date' => '2026-10-31']);
        $gone = Project::forceCreate(['project_no' => 'P-3', 'project_name' => 'Three', 'customer_name' => 'C', 'status' => 'in_progress', 'priority' => 'low', 'start_date' => '2026-10-01', 'due_date' => '2026-10-31']);
        $this->actingAs($admin)->get(route('planning.board'));   // the saves above move the version when a request ends
        $etag = $this->actingAs($admin)->get(route('planning.board'))->viewData('config')['etag'];
        $poll = fn (?string $tag) => $this->actingAs($admin)->get(route('planning.data'), $tag ? ['If-None-Match' => $tag] : []);

        $this->assertSame(304, $poll($etag)->status(), 'nothing changed: nothing sent');

        $other->update(['project_name' => 'Two (new)']);
        $gone->delete();
        $res = $poll($etag)->assertOk();
        $b = $res->json('root.boards.pmo');
        $this->assertTrue($b['delta']);
        $this->assertSame(['p'.$other->id], array_column($b['tasks'], 'id'), 'only the project that changed');
        $this->assertSame('Two (new)', $b['tasks'][0]['title']);
        $this->assertSame(['p'.$gone->id], $b['removed']);
        $this->assertNotEmpty($b['departments'], 'the lookups still come every time');

        $this->assertArrayNotHasKey('delta', $poll('"unknown"')->json('root.boards.pmo'), 'a copy it does not know: the whole board');
        $this->assertSame(3 - 1, count($poll(null)->json('root.boards.pmo.tasks')));
        $now = $poll(null)->headers->get('ETag');   // (the edits above moved the version when that request ended)
        $this->assertSame(304, $poll($now)->status(), 'caught up: nothing sent again');
    }

    public function test_the_board_keeps_each_projects_copy_until_that_project_changes(): void
    {
        $admin = $this->user($this->busbar, 'admin');
        $lite = fn () => app(\App\Services\PlanningBoard::class)->build($admin, null, null, false)['boards']['pmo']['tasks'];
        $item = CabinetChecklist::where('name', 'secret-BUS')->first();
        $project = Project::first();

        $this->travel(2)->seconds();
        $this->assertSame([0, 1], $lite()[0]['subtasks'][0]['prog']['d_'.$this->busbar->id]);
        $this->travel(2)->seconds();
        \Illuminate\Support\Facades\DB::table('projects')->where('id', $project->id)->update(['project_name' => 'unseen']);   // no updated_at: nothing tells
        $this->assertNotSame('unseen', $lite()[0]['title'], 'unchanged fingerprint: the kept copy');

        $item->update(['is_completed' => true]);
        $this->assertSame([1, 1], $lite()[0]['subtasks'][0]['prog']['d_'.$this->busbar->id], 'changed in this very second: built again');
        $this->assertSame('unseen', $lite()[0]['title']);
        $this->travel(2)->seconds();
        $item->update(['is_completed' => false]);
        $this->travel(2)->seconds();
        $this->assertSame([0, 1], $lite()[0]['subtasks'][0]['prog']['d_'.$this->busbar->id], 'an item ticked off again: built again');

        \Illuminate\Support\Facades\DB::table('projects')->where('id', $project->id)->update(['project_name' => 'later']);
        $this->travel(\App\Support\ProjectCopies::AGE + 1)->seconds();
        $this->assertSame('later', $lite()[0]['title'], 'never older than ProjectCopies::AGE');
        $this->assertEquals(app(\App\Services\PlanningBoard::class)->tasks($admin, null, null, null, false), $lite());
    }

    public function test_user_written_text_is_escaped_not_injected(): void
    {
        $html = $this->actingAs($this->user($this->busbar, 'admin'))->get(route('planning.board'))->assertOk()->getContent();

        $this->assertStringNotContainsString('MDB <b>x</b>', $html);
        $this->assertStringContainsString('MDB', $html);
    }

    public function test_the_at_picker_lists_only_people_the_user_may_tag(): void
    {
        $mate = $this->user($this->busbar);
        $pm = $this->user($this->wiring, 'project_manager');
        $other = $this->user($this->wiring);                   // another department, not PMO
        $gone = $this->user($this->busbar);
        $gone->update(['is_active' => false]);
        $me = $this->user($this->busbar);

        $names = fn ($u) => array_column($this->actingAs($u)->get(route('planning.board'))->assertOk()->viewData('config')['people'], 'name');

        $member = $names($me);
        $this->assertEqualsCanonicalizing([$mate->name, $pm->name], $member, 'own department + PMO roles; not myself, not others, not inactive');
        $this->assertNotContains($other->name, $member);
        $this->assertNotContains($gone->name, $member);

        $all = $names($pm);
        $this->assertContains($other->name, $all);
        $this->assertContains($me->name, $all);
        $this->assertNotContains($pm->name, $all);
        $this->assertNotContains($gone->name, $all);
    }

    public function test_a_notification_link_opens_the_project(): void
    {
        $project = Project::where('project_no', 'P-1')->first();

        $this->assertSame($project->id, $this->actingAs($this->user($this->busbar, 'admin'))->get(route('planning.board', ['project' => $project->id]))->viewData('config')['open']);
        $this->assertNull($this->actingAs($this->user($this->busbar, 'admin'))->get(route('planning.board'))->viewData('config')['open']);
    }
}
