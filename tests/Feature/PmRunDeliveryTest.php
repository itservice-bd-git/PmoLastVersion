<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Cabinet;
use App\Models\CabinetChecklist;
use App\Models\CabinetSubtask;
use App\Models\CabinetTask;
use App\Models\CommentAttachment;
use App\Models\Department;
use App\Models\Project;
use App\Models\ProjectDelivery;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\PlanningBoard;
use App\Services\PmWeek;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * A round PM runs alone (ลูกค้ามารับเอง, ไม่มีการจัดส่ง): it never reaches the delivery department; PM marks แจ้งเปิดบิล
 * once every other Checklist item of its cabinets is ticked, then ส่งมอบเสร็จสิ้น, which ticks the delivery items.
 */
class PmRunDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private User $pm;

    private User $clerk;   // แผนกจัดส่งสินค้า

    private User $billing;

    private Project $project;

    private Cabinet $cab1;

    private Cabinet $cab2;

    private CabinetChecklist $work;   // a production item of cab1, not ticked yet

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-10 08:00');

        $ship = Department::create(['name' => 'จัดส่งสินค้า', 'code' => 'SH', 'is_active' => true]);
        $acc = Department::create(['name' => 'บัญชี', 'code' => 'AC', 'is_active' => true]);
        AppSetting::put('department_permissions', [(string) $ship->id => ['edit.delivery' => true]]);
        AppSetting::put('delivery_billing_department', $acc->id);
        $this->pm = User::forceCreate(['name' => 'PM', 'email' => 'own-pm', 'password' => 'secret-pass', 'role' => 'project_manager', 'is_active' => true]);
        $this->clerk = User::forceCreate(['name' => 'นิด', 'email' => 'own-sh', 'password' => 'secret-pass', 'role' => 'member', 'department_id' => $ship->id, 'is_active' => true]);
        $this->billing = User::forceCreate(['name' => 'บัญชี', 'email' => 'own-ac', 'password' => 'secret-pass', 'role' => 'member', 'department_id' => $acc->id, 'is_active' => true]);
        $this->project = Project::forceCreate(['project_no' => 'SO-9', 'project_name' => 'MDB', 'customer_name' => 'C', 'status' => 'in_progress', 'priority' => 'normal',
            'due_date' => '2026-11-20', 'project_manager_id' => $this->pm->id]);
        $this->cab1 = Cabinet::forceCreate(['project_id' => $this->project->id, 'mo_no' => 'MO-1', 'cabinet_name' => 'A', 'quantity' => 1, 'status' => 'in_progress', 'progress' => 50]);
        $this->cab2 = Cabinet::forceCreate(['project_id' => $this->project->id, 'mo_no' => 'MO-2', 'cabinet_name' => 'B', 'quantity' => 1, 'status' => 'in_progress', 'progress' => 50]);
        foreach ([$this->cab1, $this->cab2] as $cab) {
            foreach ([[14, 'แพ็กสินค้าและจัดคิวรถ', ['ห่อตู้เสร็จสิ้น', 'แจ้งเปิดบิล']], [15, 'ส่งมอบ / ติดตั้ง Onsite', ['ดำเนินการส่งมอบ', 'ส่งมอบ เสร็จสิ้น']]] as [$seq, $name, $items]) {
                $t = CabinetTask::forceCreate(['cabinet_id' => $cab->id, 'name' => $name, 'status' => 'not_started', 'progress' => 0, 'sequence' => $seq]);
                $sub = CabinetSubtask::forceCreate(['cabinet_task_id' => $t->id, 'name' => $name, 'department_id' => $ship->id, 'assignment_status' => 'ACCEPTED', 'status' => 'not_started', 'progress' => 0]);
                foreach ($items as $i => $item) {
                    CabinetChecklist::forceCreate(['cabinet_subtask_id' => $sub->id, 'name' => $item, 'is_completed' => false, 'sequence' => $i + 1]);
                }
            }
        }
        Vehicle::create(['name' => 'กระบะขาว', 'type' => 'กระบะ', 'plate' => '2กข-555', 'driver_name' => 'อนันต์', 'is_active' => true]);
        $t = CabinetTask::forceCreate(['cabinet_id' => $this->cab1->id, 'name' => 'ประกอบตู้', 'status' => 'in_progress', 'progress' => 0, 'sequence' => 5]);
        $sub = CabinetSubtask::forceCreate(['cabinet_task_id' => $t->id, 'name' => 'ประกอบตู้', 'assignment_status' => 'ACCEPTED', 'status' => 'not_started', 'progress' => 0]);
        $this->work = CabinetChecklist::forceCreate(['cabinet_subtask_id' => $sub->id, 'name' => 'ประกอบเสร็จ', 'is_completed' => false, 'sequence' => 1]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function send(string $method = ProjectDelivery::NONE, array $over = []): ProjectDelivery
    {
        $this->actingAs($this->pm)->post(route('projects.deliveries.store', $this->project), $over + ['delivery_date' => '2026-11-20', 'cabinet_ids' => [$this->cab1->id, $this->cab2->id],
            'method' => $method, 'vehicle_types' => ['กระบะ'], 'crew_size' => 3])->assertSessionHasNoErrors();

        return ProjectDelivery::latest('id')->firstOrFail();
    }

    /** cabinet MO => the ticked items of its Task 14-15 */
    private function ticked(): array
    {
        return collect([$this->cab1, $this->cab2])->mapWithKeys(fn ($c) => [$c->mo_no => CabinetChecklist::whereHas('subtask.cabinetTask', fn ($q) => $q->where('cabinet_id', $c->id)->where('sequence', '>=', 14))
            ->where('is_completed', true)->orderBy('id')->pluck('name')->all()])->all();
    }

    private function titles(User $user): array
    {
        return $user->fresh()->notifications()->get()->map(fn ($n) => $n->data['title'])->values()->all();
    }

    public function test_a_round_without_delivery_skips_the_delivery_department(): void
    {
        $this->actingAs($this->pm)->post(route('projects.deliveries.store', $this->project), ['delivery_date' => '2026-11-20', 'cabinet_ids' => [$this->cab1->id], 'method' => ProjectDelivery::NONE])
            ->assertSessionHas('success', 'บันทึกรอบส่งมอบแล้ว');
        $d = ProjectDelivery::latest('id')->firstOrFail();
        $this->assertSame([true, ProjectDelivery::SCHEDULED, null, null, 'to_bill', 'รอแจ้งเปิดบิล'], [$d->pm_run, $d->status, $d->vehicle_types, $d->crew_size, $d->stateKey(), $d->stateLabel()]);
        $this->assertSame('ไม่มีการจัดส่ง', $d->transport());
        $this->assertSame([], $this->titles($this->clerk), 'the delivery department hears nothing');

        // not on งานจัดส่ง, the week, the drivers' schedule; its steps there are refused
        $this->actingAs($this->clerk)->get(route('deliveries.index'))->assertOk()->assertDontSee('SO-9');
        $this->actingAs($this->clerk)->get(route('deliveries.index', ['view' => 'week', 'offset' => 1]))->assertOk()->assertDontSee('SO-9');
        $this->actingAs($this->clerk)->post(route('deliveries.assign', $d), ['vehicles' => []])->assertSessionHasErrors(['delivery' => 'รอบนี้ไม่ผ่านแผนกจัดส่ง · PM บันทึกเองที่หน้าโครงการ']);
        $this->actingAs($this->clerk)->post(route('deliveries.bill', $d))->assertSessionHasErrors('delivery');
        // the project page: its two steps and แจ้งเปิดบิล
        $this->actingAs($this->pm)->get(route('projects.show', $this->project))->assertOk()
            ->assertSee('รอแจ้งเปิดบิล')->assertSee(route('project-deliveries.bill', $d))->assertDontSee(route('deliveries.index', ['round' => $d->id]));
    }

    public function test_pm_bills_once_the_work_is_done_then_hands_it_over_and_steps_back(): void
    {
        $d = $this->send();

        // the work of cab1 is not done
        $this->actingAs($this->pm)->post(route('project-deliveries.bill', $d))->assertSessionHas('error', 'แจ้งเปิดบิลไม่ได้ · งานยังไม่เสร็จ: MO-1 (เหลือ 1 รายการ)');
        $this->actingAs($this->pm)->get(route('projects.show', $this->project))->assertSee('งานยังไม่เสร็จ 1 รายการ');
        $this->actingAs($this->clerk)->post(route('project-deliveries.bill', $d))->assertForbidden();
        $this->work->forceFill(['is_completed' => true])->saveQuietly();

        // แจ้งเปิดบิล: billing hears it, as a delivery department round
        $this->actingAs($this->pm)->post(route('project-deliveries.bill', $d))->assertSessionHas('success', 'แจ้งเปิดบิลแล้ว');
        $d->refresh();
        $this->assertSame(['billed', 'แจ้งเปิดบิลแล้ว', ['n' => 1, 'text' => 'แจ้งเปิดบิลแล้ว']], [$d->stateKey(), $d->stateLabel(), $d->step()]);
        $this->assertSame(['แจ้งเปิดบิล'], $this->titles($this->billing));
        $this->assertSame(['MO-1' => ['แจ้งเปิดบิล'], 'MO-2' => ['แจ้งเปิดบิล']], $this->ticked());
        $this->actingAs($this->pm)->post(route('project-deliveries.bill', $d))->assertSessionHas('error', 'รอบนี้แจ้งเปิดบิลแล้ว');

        // ส่งมอบเสร็จสิ้น: the receiver, the delivery note, the IV, files; every delivery item ticked
        $this->actingAs($this->pm)->post(route('project-deliveries.handover', $d), ['delivered_at' => '2026-11-20'])->assertSessionHasErrors(['delivered_at'], null, 'handover');
        $this->actingAs($this->pm)->post(route('project-deliveries.handover', $d), ['delivered_at' => '2026-11-20 14:30', 'receiver' => 'คุณวิทยา', 'doc_no' => 'DO-77',
            'invoice_no' => 'IV2611-0099', 'files' => [UploadedFile::fake()->image('ใบส่งของ.jpg')]])->assertSessionHas('success', 'บันทึกส่งมอบแล้ว');
        CommentAttachment::all()->each(fn ($f) => @unlink(public_path($f->path)));   // not left in public/uploads
        $d->refresh();
        $this->assertSame([ProjectDelivery::DELIVERED, 'handed', 'ส่งมอบแล้ว', 'คุณวิทยา', 'DO-77', 'IV2611-0099', '2026-11-20 14:30'],
            [$d->status, $d->stateKey(), $d->stateLabel(), $d->receiver, $d->doc_no, $d->invoice_no, $d->delivered_at->format('Y-m-d H:i')]);
        $all = ['ห่อตู้เสร็จสิ้น', 'แจ้งเปิดบิล', 'ดำเนินการส่งมอบ', 'ส่งมอบ เสร็จสิ้น'];
        $this->assertSame(['MO-1' => $all, 'MO-2' => $all], $this->ticked());
        $this->assertSame(1, ProjectDelivery::filesOf([$d->id])->get($d->id)->count());
        $this->assertSame([], $this->titles($this->clerk));
        $this->assertSame('completed', $this->cab1->fresh()->status, 'every item ticked: made');

        // a correction keeps it delivered; a step back unticks what the step ticked
        $this->actingAs($this->pm)->post(route('project-deliveries.handover', $d), ['delivered_at' => '2026-11-20 15:00', 'receiver' => 'คุณวิทยา', 'invoice_no' => 'IV2611-0100'])
            ->assertSessionHas('success', 'แก้การส่งมอบแล้ว');
        $this->assertSame('IV2611-0100', $d->fresh()->invoice_no);
        $this->actingAs($this->pm)->post(route('project-deliveries.back', $d))->assertSessionHas('success', 'ย้อนขั้นแล้ว');
        $this->assertSame(['MO-1' => ['แจ้งเปิดบิล'], 'MO-2' => ['แจ้งเปิดบิล']], $this->ticked());
        $this->assertSame([ProjectDelivery::SCHEDULED, 'billed', null], [$d->fresh()->status, $d->fresh()->stateKey(), $d->fresh()->delivered_at]);
        $this->actingAs($this->pm)->post(route('project-deliveries.back', $d));
        $this->assertSame(['to_bill', ['MO-1' => [], 'MO-2' => []]], [$d->fresh()->stateKey(), $this->ticked()]);
        $this->actingAs($this->pm)->post(route('project-deliveries.back', $d))->assertSessionHas('error', 'ไม่มีขั้นให้ย้อน');
    }

    public function test_a_pickup_is_pm_run_and_a_round_switches_to_and_from_the_delivery_department(): void
    {
        $d = $this->send(ProjectDelivery::COMPANY);
        $this->assertSame([false, ProjectDelivery::WAITING], [$d->pm_run, $d->status]);
        $this->assertSame(['งานจัดส่งใหม่ · จัดรถ / คน'], $this->titles($this->clerk));

        // to ลูกค้ามารับเอง: off the delivery department's list, which hears it once
        $this->actingAs($this->pm)->put(route('project-deliveries.update', $d), ['delivery_date' => '2026-11-20', 'cabinet_ids' => [$this->cab1->id, $this->cab2->id], 'method' => ProjectDelivery::PICKUP])
            ->assertSessionHasNoErrors();
        $d->refresh();
        $this->assertSame([true, ProjectDelivery::SCHEDULED, 'to_bill'], [$d->pm_run, $d->status, $d->stateKey()]);
        $this->assertSame(['งานจัดส่งใหม่ · จัดรถ / คน', 'PM เปลี่ยนเป็นลูกค้ามารับเอง · ไม่ต้องจัดรถ'], $this->titles($this->clerk));
        // moved: nobody else to tell
        $this->actingAs($this->pm)->put(route('project-deliveries.update', $d), ['delivery_date' => '2026-11-21', 'cabinet_ids' => [$this->cab1->id, $this->cab2->id], 'method' => ProjectDelivery::PICKUP]);
        $this->assertCount(2, $this->titles($this->clerk));

        // back to รถบริษัท: on the list again, รอจัดรถ
        $this->actingAs($this->pm)->put(route('project-deliveries.update', $d), ['delivery_date' => '2026-11-21', 'cabinet_ids' => [$this->cab1->id, $this->cab2->id], 'method' => ProjectDelivery::COMPANY, 'vehicle_types' => ['กระบะ']])
            ->assertSessionHasNoErrors();
        $this->assertSame([false, ProjectDelivery::WAITING], [$d->fresh()->pm_run, $d->fresh()->status]);
        $this->assertCount(3, $this->titles($this->clerk));

        // billed as PM's own: it cannot go back to the delivery department before a step back
        $this->work->forceFill(['is_completed' => true])->saveQuietly();
        $this->actingAs($this->pm)->put(route('project-deliveries.update', $d), ['delivery_date' => '2026-11-21', 'cabinet_ids' => [$this->cab1->id, $this->cab2->id], 'method' => ProjectDelivery::PICKUP]);
        $this->actingAs($this->pm)->post(route('project-deliveries.bill', $d))->assertSessionHas('success');
        $this->actingAs($this->pm)->put(route('project-deliveries.update', $d), ['delivery_date' => '2026-11-21', 'cabinet_ids' => [$this->cab1->id, $this->cab2->id], 'method' => ProjectDelivery::COMPANY, 'vehicle_types' => ['กระบะ']])
            ->assertSessionHasErrors(['delivery' => 'รอบนี้แจ้งเปิดบิลแล้ว เปลี่ยนเป็นส่งผ่านแผนกจัดส่งไม่ได้ · ย้อนขั้นก่อน']);
        $this->assertTrue($d->fresh()->pm_run);
    }

    public function test_planning_draws_pm_run_rounds_with_their_own_states(): void
    {
        $d = $this->send();
        $round = collect(collect(app(PlanningBoard::class)->tasks($this->pm))->firstWhere('id', 'p'.$this->project->id)['deliveries'] ?? [])->firstWhere('id', $d->id);
        $this->assertNotNull($round);
        $this->assertSame([true, 'ไม่มีการจัดส่ง', 0], [$round['own'], $round['car'], $round['step']]);
    }

    public function test_the_pm_board_marks_pm_run_rounds_in_violet(): void
    {
        $d = $this->send();
        $card = fn () => collect(app(PmWeek::class)->build($this->pm, false, null, 1)['board']['days'])->flatMap(fn ($x) => $x['items'])->firstWhere('roundId', $d->id);
        $this->assertNotSame('tobill', $card()['tag'], 'not made yet: the usual colours');

        $this->work->forceFill(['is_completed' => true])->saveQuietly();
        $t = CabinetTask::forceCreate(['cabinet_id' => $this->cab2->id, 'name' => 'ประกอบตู้', 'status' => 'completed', 'progress' => 100, 'sequence' => 5]);   // made: an item, ticked
        $sub = CabinetSubtask::forceCreate(['cabinet_task_id' => $t->id, 'name' => 'ประกอบตู้', 'assignment_status' => 'ACCEPTED', 'status' => 'completed', 'progress' => 100]);
        CabinetChecklist::forceCreate(['cabinet_subtask_id' => $sub->id, 'name' => 'ประกอบเสร็จ', 'is_completed' => true, 'sequence' => 1]);
        $this->assertSame(['tobill', 'พร้อมเปิดบิล', true], [$card()['tag'], $card()['ev'], $card()['own']]);
        $this->actingAs($this->pm)->post(route('project-deliveries.bill', $d));
        $this->assertSame(['billed', 'แจ้งเปิดบิลแล้ว'], [$card()['tag'], $card()['ev']]);
        $this->actingAs($this->pm)->post(route('project-deliveries.handover', $d), ['delivered_at' => '2026-11-20 14:30']);
        $this->assertSame(['handed', 'ส่งมอบแล้ว'], [$card()['tag'], $card()['ev']]);
        $this->actingAs($this->pm)->get(route('dashboard', ['view' => 'pm', 'week' => 1]))->assertOk()->assertSee('✓ ส่งมอบแล้ว');
    }
}
