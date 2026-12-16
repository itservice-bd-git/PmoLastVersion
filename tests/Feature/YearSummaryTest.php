<?php

namespace Tests\Feature;

use App\Models\Cabinet;
use App\Models\CabinetSubtask;
use App\Models\CabinetTask;
use App\Models\Department;
use App\Models\Project;
use App\Models\ProjectDelivery;
use App\Models\User;
use App\Services\YearSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** สรุปรายปี (YearSummaryController, App\Services\YearSummary): the year's projects by due month, their status, money only with data.finance. */
class YearSummaryTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::forceCreate(['name' => 'A', 'email' => 'ys-admin', 'password' => 'secret-pass', 'role' => 'admin', 'is_active' => true]);
    }

    private function project(string $no, string $start, string $due, int $progress, ?float $value = null, string $status = 'in_progress'): Project
    {
        $project = Project::forceCreate(['project_no' => $no, 'project_name' => 'งาน '.$no, 'customer_name' => 'ลูกค้า', 'status' => $status,
            'priority' => 'normal', 'start_date' => $start, 'due_date' => $due, 'contract_value' => $value, 'margin' => $value ? $value / 5 : null]);
        Cabinet::forceCreate(['project_id' => $project->id, 'mo_no' => 'MO-'.$no, 'cabinet_name' => 'MDB', 'status' => $progress >= 100 ? 'completed' : 'in_progress', 'progress' => $progress]);

        return $project;
    }

    public function test_each_project_gets_its_month_and_the_month_pages_status_word(): void
    {
        Carbon::setTestNow('2026-12-04 09:00');
        $this->project('SO-DONE', '2026-10-01', '2026-11-10', 100, 400000);
        $this->project('SO-LATE', '2026-10-01', '2026-11-20', 60, 300000);
        $behind = $this->project('SO-BEHIND', '2026-11-04', '2026-12-04', 10, 200000);   // due today, with work inside past its own date
        $task = CabinetTask::forceCreate(['cabinet_id' => $behind->cabinets()->value('id'), 'name' => 'ประกอบ', 'status' => 'in_progress', 'progress' => 10]);
        CabinetSubtask::forceCreate(['cabinet_task_id' => $task->id, 'name' => 'Busbar', 'status' => 'in_progress', 'progress' => 10, 'due_date' => '2026-12-01',
            'assignment_status' => CabinetSubtask::ASSIGNMENT_IN_PROGRESS]);
        $this->project('SO-SLOW', '2026-11-04', '2026-12-30', 5);   // 5% made, half the time gone, no date passed: on plan (only the dates set)
        $this->project('SO-OK', '2026-12-01', '2026-12-31', 20);
        $this->project('SO-NEXT', '2026-12-01', '2027-02-01', 0);
        $this->project('SO-DRAFT', '2026-12-01', '2026-12-20', 0, null, 'draft');

        $data = app(YearSummary::class)->build($this->admin(), 2026, today());
        $by = collect($data['rows'])->keyBy('so');

        $this->assertSame(['SO-DONE', 'SO-LATE', 'SO-BEHIND', 'SO-SLOW', 'SO-OK'], $by->keys()->all(), 'due in 2026, a draft left out, in due order');
        $this->assertSame(['done', 'late', 'behind', 'ok', 'ok'], $by->pluck('key')->values()->all());
        $this->assertSame([11, 11, 12, 12, 12], $by->pluck('month')->values()->all());
        $this->assertSame(14, $by['SO-LATE']['lateDays']);
        $this->assertSame(400000.0, $by['SO-DONE']['value']);
        $this->assertSame([2026, 2027], $data['years']);
        $this->assertTrue($data['money']);
    }

    public function test_money_stays_out_without_the_finance_permission(): void
    {
        Carbon::setTestNow('2026-12-04 09:00');
        $this->project('SO-1', '2026-11-01', '2026-12-20', 30, 500000);
        $staff = User::forceCreate(['name' => 'P', 'email' => 'ys-staff', 'password' => 'secret-pass', 'role' => 'production', 'is_active' => true]);
        $this->assertFalse($staff->allows('data.finance'));

        $data = app(YearSummary::class)->build($staff, 2026, today());
        $this->assertFalse($data['money']);
        $this->assertSame([], collect($data['rows'])->pluck('value')->filter()->all());
        $this->assertSame([], collect($data['rows'])->pluck('margin')->filter()->all());
        $this->assertSame([], $data['sales'], 'ยอดขาย is for data.finance only');
    }

    public function test_sales_are_the_projects_opened_in_the_year_and_the_december_before(): void
    {
        Carbon::setTestNow('2026-12-04 09:00');
        $team = \App\Models\Team::forceCreate(['department_id' => \App\Models\Department::forceCreate(['name' => 'ขาย', 'code' => 'SAL'])->id, 'name' => 'ทีม A']);
        $this->project('SO-PREV', '2025-12-15', '2026-03-01', 100, 100000);
        $this->project('SO-NOV', '2026-11-03', '2027-02-01', 10, 250000)->update(['team_id' => $team->id]);
        $this->project('SO-OLD', '2025-11-30', '2026-02-01', 100, 90000);   // before the December before: out
        $this->project('SO-DRAFT', '2026-11-05', '2027-01-01', 0, 50000, 'draft');

        $sales = collect(app(YearSummary::class)->build($this->admin(), 2026, today())['sales'])->keyBy('so');
        $this->assertSame(['SO-PREV', 'SO-NOV'], $sales->keys()->all(), 'by the SO\'s start date, the draft left out');
        $this->assertSame(['2025-12-15', 'ทีม A', 250000.0], [$sales['SO-PREV']['day'], $sales['SO-NOV']['team'], $sales['SO-NOV']['value']]);
        $this->assertSame([$sales['SO-NOV']['status'], \App\Models\Project::$statuses[$sales['SO-NOV']['status']]], [$sales['SO-NOV']['status'], $sales['SO-NOV']['statusName']], 'its status, as the app names it');
        $this->assertArrayHasKey('type', $sales['SO-NOV'], 'its ประเภทงาน (null = none)');
        $this->assertSame(\App\Models\Cabinet::where('project_id', $sales['SO-NOV']['id'])->count(), $sales['SO-NOV']['cabinets'], 'how many cabinets the job has');
        $this->assertSame([0, 1], [$sales['SO-NOV']['cabinetsDone'], $sales['SO-PREV']['cabinetsDone']], 'finished (completed) of them');
    }

    public function test_the_page_opens_with_its_three_looks(): void
    {
        Carbon::setTestNow('2026-12-04 09:00');
        $this->project('SO-77', '2026-11-01', '2026-12-20', 30, 500000);

        $this->actingAs($this->admin())->get(route('reports.year', ['year' => 2026]))->assertOk()
            ->assertSee('สรุปรายปี')->assertSee('ปี 2569')
            ->assertSee('data-view="sales" aria-pressed="true"', false)->assertSee('การ์ดรายเดือน')
            ->assertDontSee('data-view="table"', false)->assertDontSee('data-view="cal"', false)->assertDontSee('data-view="chart"', false)
            ->assertSee('data-show="money"', false)
            ->assertSee('SO-77');
    }

    public function test_the_trials_old_address_lands_on_the_page(): void
    {
        $this->actingAs($this->admin())->get('/test/year-summary')->assertRedirect('/reports/year');
    }

    public function test_another_year_comes_as_json_for_the_page_to_redraw_in_place(): void
    {
        Carbon::setTestNow('2026-12-04 09:00');
        $this->project('SO-25', '2025-03-01', '2025-06-20', 100, 300000);

        $d = $this->actingAs($this->admin())->getJson(route('reports.year', ['year' => 2025]))->assertOk()->json();

        $this->assertSame([2025, '2026-12-04'], [$d['year'], $d['today']]);
        $this->assertContains('SO-25', array_column($d['rows'], 'so'));
        $this->assertStringContainsString('__ID__', $d['detailUrl']);
    }

    public function test_a_project_opens_down_to_its_delivery_rounds(): void
    {
        Carbon::setTestNow('2026-12-04 09:00');
        $admin = $this->admin();
        $project = $this->project('SO-D', '2026-10-01', '2026-11-10', 100, 400000);
        ProjectDelivery::forceCreate(['project_id' => $project->id, 'round' => 1, 'status' => ProjectDelivery::DELIVERED, 'delivery_date' => '2026-11-09',
            'method' => ProjectDelivery::COMPANY, 'cabinet_ids' => [], 'all_cabinets' => true, 'departed_at' => '2026-11-09 08:00', 'delivered_at' => '2026-11-09 14:20',
            'receiver' => 'คุณสมศรี', 'doc_no' => 'DO-1', 'issue' => 'ประตูโรงงานแคบ']);
        ProjectDelivery::forceCreate(['project_id' => $project->id, 'round' => 2, 'status' => ProjectDelivery::DRAFT, 'method' => ProjectDelivery::COMPANY, 'cabinet_ids' => []]);

        $d = $this->actingAs($admin)->getJson(route('reports.year.project', $project))->assertOk()->json();

        $this->assertSame('SO-D', $d['so']);
        $this->assertSame('done', $d['key']);
        $this->assertCount(1, $d['rounds'], 'a draft round is not a delivery yet');
        $this->assertSame(4, $d['rounds'][0]['step']);
        $this->assertSame('2026-11-09 14:20', $d['rounds'][0]['deliveredAt']);
        $this->assertSame(['คุณสมศรี', 'DO-1', 'ประตูโรงงานแคบ'], [$d['rounds'][0]['receiver'], $d['rounds'][0]['docNo'], $d['rounds'][0]['issue']]);
        $this->assertEquals(400000, $d['value']);   // JSON drops the .0

        $row = collect(app(YearSummary::class)->build($admin, 2026, today())['rows'])->firstWhere('so', 'SO-D');
        $this->assertSame([1, 1], [$row['rounds'], $row['deliveredRounds']]);
    }

    public function test_a_cabinet_opens_down_to_its_subtasks(): void
    {
        Carbon::setTestNow('2026-12-04 09:00');
        $admin = $this->admin();
        $project = $this->project('SO-C', '2026-10-01', '2026-12-20', 40);
        $cabinet = $project->cabinets()->first();
        $dept = Department::forceCreate(['name' => 'ประกอบ', 'code' => 'ASM']);
        $task = CabinetTask::forceCreate(['cabinet_id' => $cabinet->id, 'name' => 'ประกอบตู้', 'status' => 'in_progress', 'progress' => 50, 'sequence' => 1]);
        CabinetSubtask::forceCreate(['cabinet_task_id' => $task->id, 'name' => 'เดินสาย', 'department_id' => $dept->id, 'assignment_status' => 'ACCEPTED',
            'status' => 'in_progress', 'progress' => 0, 'due_date' => '2026-12-01', 'sequence' => 1, 'owner_id' => $admin->id]);
        CabinetSubtask::forceCreate(['cabinet_task_id' => $task->id, 'name' => 'ติดบัสบาร์', 'department_id' => $dept->id, 'assignment_status' => 'COMPLETED',
            'status' => 'completed', 'progress' => 100, 'due_date' => '2026-11-20', 'sequence' => 2]);

        $d = $this->actingAs($admin)->getJson(route('reports.year.project', $project))->assertOk()->json();
        $this->assertSame($cabinet->id, $d['cabinets'][0]['id']);
        $this->assertArrayNotHasKey('hold', $d);   // งานที่ยังค้าง (by department) is not shown (2026-12-08)

        $c = $this->getJson(route('reports.year.cabinet', $cabinet))->assertOk()->json();
        $this->assertSame(['all' => 2, 'done' => 1, 'late' => 1], $c['count']);
        $this->assertSame('ประกอบตู้', $c['tasks'][0]['name']);
        $this->assertSame([['เดินสาย', 'late', 'A'], ['ติดบัสบาร์', 'done', null]], collect($c['tasks'][0]['subtasks'])
            ->map(fn ($s) => [$s['name'], $s['key'], $s['owner']])->all());
    }

    public function test_a_project_out_of_sight_does_not_open(): void
    {
        $project = $this->project('SO-X', '2026-10-01', '2026-11-10', 50);
        $staff = User::forceCreate(['name' => 'S', 'email' => 'ys-s', 'password' => 'secret-pass', 'role' => 'production', 'is_active' => true]);

        if (Project::visibleTo($staff)->whereKey($project->id)->exists()) {
            $this->markTestSkipped('production sees every project in this setup');
        }
        // no page.today: 403 at the door; with it but not this project: 404
        $this->assertContains($this->actingAs($staff)->getJson(route('reports.year.project', $project))->status(), [403, 404]);
        $this->assertContains($this->actingAs($staff)->getJson(route('reports.year.cabinet', $project->cabinets()->first()))->status(), [403, 404]);
    }
}
