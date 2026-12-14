<?php

namespace Tests\Feature;

use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\DriverLinkController;
use App\Models\ActivityLog;
use App\Models\AppSetting;
use App\Models\Cabinet;
use App\Models\CabinetChecklist;
use App\Models\CabinetSubtask;
use App\Models\CabinetTask;
use App\Models\CommentAttachment;
use App\Models\Department;
use App\Models\EventDateChange;
use App\Models\Project;
use App\Models\ProjectDelivery;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\CommentAttachmentUploader;
use App\Services\DeliveryBrief;
use App\Services\DeliveryChecklist;
use App\Services\DeliveryFlow;
use App\Services\DeliveryWindow;
use App\Services\PlanningBoard;
use App\Services\ProgressService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * การจัดส่ง (App\Services\DeliveryFlow): PM keeps a round as a draft or sends it with its day, the kinds of vehicle and
 * how many people; the delivery department puts the vehicles and the people on it (several) or sends it back for another
 * day, packs each cabinet, แจ้งเปิดบิล, records it leaving and arriving - and each of those ticks the cabinets' Checklist
 * (DeliveryChecklist), which a hand may no longer tick.
 */
class ProjectDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private User $pm;

    private User $admin;

    private User $member;

    private User $clerk;   // แผนกจัดส่งสินค้า

    private Project $project;

    private Cabinet $cab1;

    private Cabinet $cab2;

    private Vehicle $truck;

    private Vehicle $van;

    private Vehicle $pickup;

    private Department $ship;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-10 08:00');

        $dept = Department::create(['name' => 'ไฟฟ้า', 'code' => 'EL', 'is_active' => true]);
        $ship = $this->ship = Department::create(['name' => 'จัดส่งสินค้า', 'code' => 'SH', 'is_active' => true]);
        AppSetting::put('department_permissions', [(string) $ship->id => ['edit.delivery' => true]]);
        $this->pm = User::forceCreate(['name' => 'PM', 'email' => 'dl-pm', 'password' => 'secret-pass', 'role' => 'project_manager', 'is_active' => true]);
        $this->admin = User::forceCreate(['name' => 'แอดมิน', 'email' => 'dl-admin', 'password' => 'secret-pass', 'role' => 'admin', 'is_active' => true]);
        $this->member = User::forceCreate(['name' => 'วิภา', 'email' => 'dl-el', 'password' => 'secret-pass', 'role' => 'member', 'department_id' => $dept->id, 'is_active' => true]);
        $this->clerk = User::forceCreate(['name' => 'นิด', 'email' => 'dl-sh', 'password' => 'secret-pass', 'role' => 'member', 'department_id' => $ship->id, 'is_active' => true]);
        $this->project = Project::forceCreate(['project_no' => 'SO-1', 'project_name' => 'MDB', 'customer_name' => 'C', 'status' => 'in_progress', 'priority' => 'normal',
            'due_date' => '2026-11-20', 'project_manager_id' => $this->pm->id]);
        $this->cab1 = Cabinet::forceCreate(['project_id' => $this->project->id, 'mo_no' => 'MO-1', 'cabinet_name' => 'A', 'quantity' => 1, 'status' => 'not_started', 'progress' => 100]);
        $this->cab2 = Cabinet::forceCreate(['project_id' => $this->project->id, 'mo_no' => 'MO-2', 'cabinet_name' => 'B', 'quantity' => 1, 'status' => 'not_started', 'progress' => 40]);
        $this->truck = Vehicle::create(['name' => '6 ล้อเครน', 'type' => '6 ล้อเครน', 'plate' => '3กข-1234', 'capacity' => 1, 'driver_name' => 'สมศักดิ์', 'is_active' => true]);
        $this->van = Vehicle::create(['name' => '4 ล้อ', 'type' => '4 ล้อ', 'plate' => '1กก-4455', 'driver_name' => 'ประยุทธ', 'is_active' => true]);
        $this->pickup = Vehicle::create(['name' => 'กระบะขาว', 'type' => 'กระบะ', 'plate' => '2กข-555', 'driver_name' => 'อนันต์', 'is_active' => true]);
        foreach ([$this->cab1, $this->cab2] as $cab) {   // Task 14-15 of the template: the items the round's steps tick
            foreach ([[14, 'แพ็กสินค้าและจัดคิวรถ', ['ห่อตู้เสร็จสิ้น', 'แจ้งเปิดบิล']], [15, 'ส่งมอบ / ติดตั้ง Onsite', ['ดำเนินการส่งมอบ', 'ส่งมอบ เสร็จสิ้น']]] as [$seq, $name, $items]) {
                $t = CabinetTask::forceCreate(['cabinet_id' => $cab->id, 'name' => $name, 'status' => 'not_started', 'progress' => 0, 'sequence' => $seq]);
                $sub = CabinetSubtask::forceCreate(['cabinet_task_id' => $t->id, 'name' => $name, 'department_id' => $ship->id, 'assignment_status' => 'ACCEPTED', 'status' => 'not_started', 'progress' => 0]);
                foreach ($items as $i => $item) {
                    CabinetChecklist::forceCreate(['cabinet_subtask_id' => $sub->id, 'name' => $item, 'is_completed' => false, 'sequence' => $i + 1]);
                }
            }
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_everyone_lands_on_the_step_tabs_and_the_calendar_is_the_second_tab(): void
    {
        ProjectDelivery::forceCreate(['project_id' => $this->project->id, 'round' => 1, 'delivery_date' => '2026-11-12', 'status' => ProjectDelivery::WAITING,
            'cabinet_ids' => [$this->cab1->id], 'method' => ProjectDelivery::COMPANY, 'site' => 'โรงงานลูกค้า', 'vehicle_types' => ['รถกระบะ'], 'crew_size' => 2]);
        ProjectDelivery::forceCreate(['project_id' => $this->project->id, 'round' => 2, 'delivery_date' => '2026-11-14', 'status' => ProjectDelivery::WAITING,   // a Saturday
            'cabinet_ids' => [$this->cab2->id], 'method' => ProjectDelivery::COMPANY, 'site' => 'โรงงานลูกค้า', 'vehicle_types' => ['รถกระบะ'], 'crew_size' => 2]);

        // two tabs, จัดการรอบส่ง first: PM / Admin and the delivery department alike land on it; ปฏิทินสัปดาห์ when pressed
        foreach ([$this->admin, $this->clerk] as $user) {
            $this->actingAs($user)->get(route('deliveries.index'))->assertOk()->assertViewIs('deliveries.index')
                ->assertSee('id="dl-tabs"', false)->assertSee('โรงงานลูกค้า')->assertSeeInOrder(['จัดการรอบส่ง', 'ปฏิทินสัปดาห์']);
            $week = $this->actingAs($user)->get(route('deliveries.index', ['view' => 'week']))->assertOk()->assertViewIs('deliveries.week')
                ->assertSeeInOrder(['จัดการรอบส่ง', 'ปฏิทินสัปดาห์'])->assertSee('9–15 พ.ย. 2569')->assertSee('โรงงานลูกค้า');
            $this->assertSame([[], [], [], [1], [], [2], []], array_map(fn ($d) => array_column($d['items'], 'round'), $week->viewData('days')), 'Monday to Sunday: Thursday 12, Saturday 14 on its own');
            $this->assertSame(['จ.', 'อ.', 'พ.', 'พฤ.', 'ศ.', 'ส.', 'อา.'], array_column($week->viewData('days'), 'short'));
        }
        // a notice's round and an old tab link: the step tabs
        $this->actingAs($this->admin)->get(route('deliveries.index', ['tab' => 'waiting']))->assertOk()->assertViewIs('deliveries.index');
    }

    public function test_a_cabinet_is_made_once_its_checklist_is_ticked_and_it_is_packed(): void
    {
        // a production item of cab1 (Task 5 in the template), not ticked yet
        $t = CabinetTask::forceCreate(['cabinet_id' => $this->cab1->id, 'name' => 'ประกอบตู้', 'status' => 'in_progress', 'progress' => 0, 'sequence' => 5]);
        $sub = CabinetSubtask::forceCreate(['cabinet_task_id' => $t->id, 'name' => 'ประกอบตู้', 'assignment_status' => 'ACCEPTED', 'status' => 'not_started', 'progress' => 0]);
        $item = CabinetChecklist::forceCreate(['cabinet_subtask_id' => $sub->id, 'name' => 'ประกอบเสร็จ', 'is_completed' => false, 'sequence' => 1]);
        $progress = app(ProgressService::class);
        $state = fn () => [$this->cab1->fresh()->status, $this->cab1->fresh()->progress];

        $d = $this->send();
        $this->assign($d)->assertSessionHasNoErrors();
        // its Checklist is not done: it cannot be packed, and it says which cabinet and how many items are left
        $this->pack($d, [$this->cab1])->assertSessionHasErrors(['delivery' => 'ห่อไม่ได้ · Checklist ยังไม่ครบ: MO-1 (เหลือ 1 รายการ)']);
        $this->assertFalse($d->fresh()->isPacked($this->cab1->id));
        $left = app(DeliveryChecklist::class);
        $this->assertSame([[$this->cab1->id => 1], []], [$left->remaining([$this->cab1->id]), $left->remaining([$this->cab2->id])], 'the delivery steps\' own items do not count');
        $this->actingAs($this->clerk)->get(route('deliveries.index'))->assertOk();

        $progress->toggleChecklist($item->fresh(), true, $this->pm);
        $this->assertNotSame('completed', $state()[0], 'ticked, not packed yet');
        $this->pack($d, [$this->cab1])->assertSessionHasNoErrors();
        $this->assertSame(['completed', 100], $state(), 'ticked + packed = made, without waiting for the bill, the leaving or the arrival');

        $this->pack($d, [$this->cab1], false)->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $state()[0], 'unpacked: not made any more');
    }

    public function test_the_data_fix_completes_the_cabinets_already_made_and_packed(): void
    {
        foreach (CabinetChecklist::all() as $c) {   // cab1: packed and every item but the delivery steps ticked; cab2: nothing
            $c->forceFill(['is_completed' => $c->subtask->cabinetTask->cabinet_id === $this->cab1->id && $c->name === 'ห่อตู้เสร็จสิ้น'])->saveQuietly();
        }
        $this->cab1->forceFill(['status' => 'in_progress', 'progress' => 60])->saveQuietly();
        (require database_path('migrations/2026_11_20_000001_complete_packed_cabinets.php'))->up();
        $this->assertSame([['completed', 100], ['not_started', 40]], [[$this->cab1->fresh()->status, $this->cab1->fresh()->progress], [$this->cab2->fresh()->status, $this->cab2->fresh()->progress]]);
    }

    private function data(array $over = []): array
    {
        return $over + ['delivery_date' => '2026-11-20', 'delivery_time' => '09:00', 'cabinet_ids' => [$this->cab1->id, $this->cab2->id],
            'method' => 'company', 'vehicle_types' => ['6 ล้อเครน', 'กระบะ'], 'crew_size' => 3, 'site' => 'บางนา ประตู 2', 'contact_name' => 'คุณวิทยา', 'contact_phone' => '0812345678'];
    }

    private function send(array $over = []): ProjectDelivery
    {
        $this->actingAs($this->pm)->post(route('projects.deliveries.store', $this->project), $this->data($over))->assertSessionHasNoErrors();

        return ProjectDelivery::latest('id')->firstOrFail();
    }

    /** The delivery department puts the truck (and whatever else is given) on the round. */
    private function assign(ProjectDelivery $d, ?array $vehicles = null)
    {
        return $this->actingAs($this->clerk)->post(route('deliveries.assign', $d), ['vehicles' => $vehicles ?? [['vehicle_id' => $this->truck->id, 'crew' => ['วิชัย']]]]);
    }

    private function pack(ProjectDelivery $d, array $cabinets, bool $packed = true)
    {
        return $this->actingAs($this->clerk)->post(route('deliveries.pack', $d), ['cabinet_ids' => array_map(fn ($c) => $c->id, $cabinets), 'packed' => $packed ? 1 : 0]);
    }

    /** cabinet MO => the ticked items of its Task 14-15 */
    private function ticked(): array
    {
        return collect([$this->cab1, $this->cab2])->mapWithKeys(fn ($c) => [$c->mo_no => CabinetChecklist::whereHas('subtask.cabinetTask', fn ($q) => $q->where('cabinet_id', $c->id))
            ->where('is_completed', true)->orderBy('id')->pluck('name')->all()])->all();
    }

    private function lastLog(): string
    {
        return (string) ActivityLog::where('action', 'delivery')->latest('id')->value('description');
    }

    /** @return list<string> the titles of $user's notices of $kind */
    private function notices(User $user, string $kind): array
    {
        return $user->notifications()->get()->filter(fn ($n) => $n->data['kind'] === $kind)->map(fn ($n) => $n->data['title'])->values()->all();
    }

    public function test_pm_sends_a_round_with_its_day_kinds_and_people_and_the_delivery_department_has_it_to_do(): void
    {
        $this->actingAs($this->pm)->post(route('projects.deliveries.store', $this->project), $this->data(['vehicle_types' => []]))->assertSessionHasErrors(['vehicle_types' => 'เลือกประเภทรถอย่างน้อย 1 แบบ']);
        $this->actingAs($this->pm)->post(route('projects.deliveries.store', $this->project), $this->data(['vehicle_types' => ['10 ล้อ']]))
            ->assertSessionHasErrors(['vehicle_types.0' => 'ไม่มีรถประเภทนี้ · เพิ่มได้ที่ ตั้งค่า › รถขนส่ง']);
        $this->actingAs($this->pm)->post(route('projects.deliveries.store', $this->project), $this->data(['delivery_date' => '']))->assertSessionHasErrors(['delivery_date' => 'เลือกวันส่ง']);
        $this->actingAs($this->pm)->post(route('projects.deliveries.store', $this->project), $this->data())->assertSessionHas('success', 'ส่งให้แผนกจัดส่งแล้ว');

        $d = ProjectDelivery::firstOrFail();
        $this->assertSame([1, 'waiting', '20/11/2569 · 09:00 น.', ['6 ล้อเครน', 'กระบะ'], 3, 'รอจัดรถ', $this->pm->id, 0, '6 ล้อเครน + กระบะ · 3 คน'],
            [$d->round, $d->status, $d->when(), $d->vehicle_types, $d->crew_size, $d->stateLabel(), $d->sent_by, $d->vehicles()->count(), $d->request()], 'the vehicles and the people are the delivery department\'s');
        $this->assertSame('ส่งให้แผนกจัดส่ง รอบที่ 1: 20/11/2569 · 09:00 น. · 2 ตู้ (MO-1, MO-2) · 6 ล้อเครน + กระบะ · 3 คน', $this->lastLog());
        $this->assertSame(['งานจัดส่งใหม่ · จัดรถ / คน'], $this->notices($this->clerk, 'delivery_todo'));
        $this->assertSame(0, $this->member->notifications()->count(), 'another department does not hear it');

        $this->actingAs($this->pm)->get(route('projects.show', $this->project))->assertOk()->assertSee('20/11/2569 · 09:00 น.')->assertSee('2 ตู้')->assertDontSee('รอแผนกจัดส่งจัดรถ / คน')->assertSee('ยังไม่ได้จัดรถ / คน')->assertSeeInOrder(['PM ขอ', '6 ล้อเครน', '1 คัน', 'กระบะ', '1 คัน', 'คน', '3 คน', 'แผนกจัดส่งจัดให้']);   // the ask beside nothing put on it yet   // the state is its pill; the cabinets a count
        $this->actingAs($this->clerk)->get(route('deliveries.index'))->assertOk()->assertViewHas('tab', 'waiting')
            ->assertSee('SO-1')->assertSee('PM ขอ')->assertSee('6 ล้อเครน + กระบะ · 3 คน')->assertSee('จัดรถ / คน')->assertSee('ไม่รับงาน')->assertDontSee('เลือกวันส่ง');

        // each cabinet with its name, type, size and how many
        $this->cab1->forceFill(['cabinet_name' => 'MDB-1 ตู้เมน', 'cabinet_type' => 'MDB', 'size' => '80x200x60 ซม.', 'quantity' => 2])->save();
        $page = $this->actingAs($this->clerk)->get(route('deliveries.index'))->assertOk()->assertSee('ห่อตู้ 0/2')
            ->assertSee('MDB-1 ตู้เมน, B');   // the card: the cabinets' names only; the rest of it in the panel
        // ไม่รับงาน names the cabinets (as the card); จัดรถ / คน lists them with type, size and how many, sizes together
        $this->assertSame(1, substr_count($page->getContent(), 'x-text="r.cabinets.map((c) => c.model || c.name).join(\', \')"'));
        $page->assertSee('aria-label="ตู้ในรอบนี้"', false)->assertSee('x-for="g in cabSizes(r.cabinets)"', false)->assertSee("'รถที่เลือกจุ ~' + asgRoom", false);
        $row = collect($page->viewData('rows'))->firstWhere('id', $d->id);
        $this->assertSame(['MO-1', 'MDB-1 ตู้เมน', 'MDB', '80x200x60 ซม.', 2, true], [$row['cabinets'][0]['name'], $row['cabinets'][0]['model'], $row['cabinets'][0]['type'], $row['cabinets'][0]['size'], $row['cabinets'][0]['qty'], $row['packable']]);

        // the panel ticks without reloading: JSON back with what is packed now
        $this->travelTo(Carbon::parse('2026-11-18 14:20'));
        $this->actingAs($this->clerk)->postJson(route('deliveries.pack', $d), ['cabinet_ids' => [$this->cab1->id], 'packed' => 1])->assertOk()
            ->assertJson(['count' => 1, 'total' => 2, 'packed' => [$this->cab1->id => '18/11 14:20']]);
        $this->assertTrue($d->fresh()->isPacked($this->cab1->id));
        $this->actingAs($this->member)->postJson(route('deliveries.pack', $d), ['cabinet_ids' => [$this->cab2->id], 'packed' => 1])->assertStatus(403);
    }

    public function test_the_cabinets_panel_carries_on_to_bill_leave_and_step_back(): void
    {
        $d = $this->send();
        $this->assign($d)->assertSessionHasNoErrors();
        $page = fn () => $this->actingAs($this->clerk)->get(route('deliveries.index', ['tab' => 'scheduled']));
        $page()->assertSee('ห่อตู้ 0/2')->assertDontSee('ห่อให้ครบก่อน');

        // not all packed: refused with its reason
        $this->actingAs($this->clerk)->postJson(route('deliveries.bill', $d))->assertStatus(422)->assertJsonValidationErrors(['delivery' => 'ห่อตู้ให้ครบก่อน (ห่อแล้ว 0/2)']);
        $this->actingAs($this->clerk)->postJson(route('deliveries.pack', $d), ['cabinet_ids' => [$this->cab1->id, $this->cab2->id], 'packed' => 1])->assertOk();
        $page()->assertSee('>แจ้งเปิดบิล<', false);   // the card's one button names what is next in the panel

        // แจ้งเปิดบิล from the panel: the round back as it is now, so the panel goes on to ออกจากโรงงาน
        $row = $this->actingAs($this->clerk)->postJson(route('deliveries.bill', $d))->assertOk()->assertJson(['message' => 'แจ้งเปิดบิลแล้ว'])->json('row');
        $this->assertSame([$d->id, false, 'scheduled', true], [$row['id'], $row['packable'], $row['status'], $row['billed'] !== '']);
        $page()->assertSee('รายการตู้ (2)')->assertSee('ออกจากโรงงาน');

        // ย้อนขั้น: back to before the bill
        $row = $this->actingAs($this->clerk)->postJson(route('deliveries.back', $d))->assertOk()->assertJson(['message' => 'ย้อนสถานะแล้ว'])->json('row');
        $this->assertSame([true, ''], [$row['packable'], $row['billed']]);
        $this->assertNull($d->fresh()->billed_at);

        $this->actingAs($this->clerk)->postJson(route('deliveries.bill', $d))->assertOk();
        $this->actingAs($this->clerk)->postJson(route('deliveries.depart', $d))->assertOk()->assertJson(['message' => 'บันทึกออกจากโรงงานแล้ว']);
        $this->assertSame('departed', $d->fresh()->status);
        $this->actingAs($this->member)->postJson(route('deliveries.back', $d))->assertForbidden();
    }

    public function test_pm_asks_for_several_vehicles_of_one_kind_and_hears_when_fewer_go(): void
    {
        // a kind once per vehicle; sent in any order, kept each kind together
        $d = $this->send(['vehicle_types' => ['6 ล้อเครน', 'กระบะ', '6 ล้อเครน']]);
        $this->assertSame(['6 ล้อเครน', '6 ล้อเครน', 'กระบะ'], $d->vehicle_types);
        $this->assertSame(['6 ล้อเครน' => 2, 'กระบะ' => 1], $d->typeCounts());
        $this->assertSame('6 ล้อเครน 2 คัน + กระบะ · 3 คน', $d->request());
        $this->actingAs($this->pm)->post(route('projects.deliveries.store', $this->project), $this->data(['cabinet_ids' => [], 'send' => '0', 'vehicle_types' => array_fill(0, 21, 'กระบะ')]))
            ->assertSessionHasErrors(['vehicle_types' => 'รถรวมไม่เกิน 20 คัน']);
        $this->actingAs($this->pm)->get(route('projects.deliveries.form', [$this->project, 'delivery' => $d->id]))->assertOk()
            ->assertViewHas('f', fn ($f) => $f['vehicle_types'] === ['6 ล้อเครน', '6 ล้อเครน', 'กระบะ']);

        // one 6 ล้อเครน of the two: allowed, PM hears it, the delivery department sees it
        $this->assign($d, [['vehicle_id' => $this->truck->id, 'crew' => ['วิชัย']], ['vehicle_id' => $this->pickup->id]])->assertSessionHasNoErrors();
        $d->refresh();
        $this->assertSame([true, 'รถ 2/3 คัน'], [$d->shortOfVehicles(), $d->vehiclesShortText()]);
        $this->assertStringContainsString('รถ 2/3 คัน (น้อยกว่าที่ขอ 6 ล้อเครน 2 คัน + กระบะ)', $this->lastLog());
        $this->assertStringContainsString('รถ 2/3 คัน (น้อยกว่าที่ขอ', $this->pm->notifications()->first()->data['body']);
        $this->actingAs($this->clerk)->get(route('deliveries.index', ['round' => $d->id]))->assertSee('PM ขอ <span class="font-semibold text-slate-700">6 ล้อเครน 2 คัน + กระบะ · 3 คน</span>', false)
            ->assertSee('รถ 2/3 คัน · น้อยกว่าที่ขอ');
        // the project page sets PM's ask beside what was put on it - as they are, no verdict
        $this->actingAs($this->pm)->get(route('projects.show', $this->project))
            ->assertSeeInOrder(['PM ขอ', '6 ล้อเครน', '2 คัน', 'แผนกจัดส่งจัดให้', '6 ล้อเครน · 3กข-1234', 'วิชัย'])->assertDontSee('⚠')
            ->assertSeeInOrder(['รถ', 'PM ขอ', '<b class="tabular-nums text-slate-900">3</b>', 'จัดให้', '<b class="tabular-nums text-slate-900">2</b>'], false);

        // the third one put on: no longer short
        $second = Vehicle::create(['name' => 'เครน 2', 'type' => '6 ล้อเครน', 'plate' => '4กข-999', 'is_active' => true]);
        $this->assign($d, [['vehicle_id' => $this->truck->id], ['vehicle_id' => $second->id], ['vehicle_id' => $this->pickup->id]])->assertSessionHasNoErrors();
        $this->assertFalse($d->fresh()->shortOfVehicles());

        // the new-project form keeps the counts on its draft
        $this->actingAs($this->pm)->post(route('projects.store'), ['project_no' => 'PJ-CARS', 'project_name' => 'X', 'customer_name' => 'C', 'priority' => 'normal',
            'delivery_date' => '2026-12-01', 'delivery_method' => 'company', 'delivery_vehicle_types' => ['กระบะ', 'กระบะ']])->assertSessionHasNoErrors();
        $this->assertSame(['กระบะ', 'กระบะ'], Project::where('project_no', 'PJ-CARS')->firstOrFail()->deliveries()->firstOrFail()->vehicle_types);
    }

    public function test_the_tomorrow_tab_has_every_round_still_to_go_tomorrow(): void
    {
        // today is 2026-11-10: a round on the 11th (waiting), one over the 10th-12th (scheduled), one on the 12th, one on the 11th delivered
        $one = $this->send(['delivery_date' => '2026-11-11']);
        $copy = fn (int $round, array $fill) => tap($one->replicate()->forceFill(['round' => $round] + $fill))->saveQuietly();
        $span = $copy(2, ['delivery_date' => '2026-11-10', 'delivery_end_date' => '2026-11-12', 'status' => ProjectDelivery::SCHEDULED]);
        $later = $copy(3, ['delivery_date' => '2026-11-12']);
        $copy(4, ['delivery_date' => '2026-11-11', 'status' => ProjectDelivery::DELIVERED, 'delivered_at' => now()]);

        // by day first (วันนี้, พรุ่งนี้), then the steps in order, ไม่รับงาน last (2026-12-03)
        $this->assertSame(['today', 'tomorrow', 'waiting', 'scheduled', 'departed', 'delivered', 'rejected'], array_keys(DeliveryController::TABS));
        $page = $this->actingAs($this->clerk)->get(route('deliveries.index', ['tab' => 'tomorrow']))->assertOk()->assertSeeInOrder(['ส่งวันนี้', 'ส่งพรุ่งนี้', 'รอจัดรถ', 'จัดรถแล้ว', 'ไม่รับงาน']);
        $ids = collect($page->viewData('rows'))->pluck('id')->sort()->values()->all();
        $this->assertSame([$one->id, $span->id], $ids);
        $this->assertNotContains($later->id, $ids);
    }

    public function test_the_vehicles_panel_saves_without_reloading(): void
    {
        $d = $this->send();
        // the page carries what the panel redraws from: the tabs, the list, the busy vehicles and the names typed before
        $this->actingAs($this->clerk)->get(route('deliveries.index', ['tab' => 'waiting']))->assertOk()
            ->assertSee('id="dl-tabs"', false)->assertSee('id="dl-rows"', false)->assertSee('id="dl-live"', false)->assertSee('บันทึกจัดรถ');

        $this->actingAs($this->clerk)->postJson(route('deliveries.assign', $d), ['vehicles' => [['vehicle_id' => $this->truck->id], ['vehicle_id' => $this->truck->id]]])
            ->assertStatus(422)->assertJsonValidationErrors(['vehicles.1.vehicle_id' => '6 ล้อเครน · 3กข-1234 ใส่ซ้ำ']);
        $this->actingAs($this->clerk)->postJson(route('deliveries.assign', $d), ['vehicles' => [['vehicle_id' => $this->truck->id, 'crew' => ['วิชัย']]]])
            ->assertOk()->assertJson(['message' => 'จัดรถแล้ว']);
        $this->assertSame('scheduled', $d->fresh()->status);
        $this->actingAs($this->member)->postJson(route('deliveries.assign', $d), ['vehicles' => [['vehicle_id' => $this->truck->id]]])->assertForbidden();

        // ไม่รับงาน, the same way: refused with its reason while a vehicle is on it, then on another round
        $this->actingAs($this->clerk)->postJson(route('deliveries.reject', $d), ['reason' => 'รถไม่ว่างวันนั้น'])->assertStatus(422)->assertJsonValidationErrors('delivery');
        $cab3 = Cabinet::forceCreate(['project_id' => $this->project->id, 'mo_no' => 'MO-3', 'cabinet_name' => 'C', 'quantity' => 1, 'status' => 'not_started', 'progress' => 40]);
        $other = $this->send(['cabinet_ids' => [$cab3->id], 'delivery_date' => '2026-11-25']);
        $this->actingAs($this->clerk)->postJson(route('deliveries.reject', $other), [])->assertStatus(422)->assertJsonValidationErrors(['reason' => 'เลือกเหตุผลที่ไม่รับงาน']);
        $this->actingAs($this->clerk)->postJson(route('deliveries.reject', $other), ['reason' => 'รถไม่ว่างวันนั้น', 'note' => 'ว่าง 26/11'])
            ->assertOk()->assertJson(['message' => 'ส่งกลับให้ PM แล้ว']);
        $this->assertSame(['rejected', 'รถไม่ว่างวันนั้น'], [$other->fresh()->status, $other->fresh()->rejected_reason]);
    }

    public function test_the_delivery_department_puts_several_vehicles_and_people_on_it_and_pm_hears_what_differs(): void
    {
        $d = $this->send();
        $this->actingAs($this->member)->post(route('deliveries.assign', $d), ['vehicles' => [['vehicle_id' => $this->truck->id]]])->assertForbidden();
        $this->assign($d, [['vehicle_id' => '']])->assertSessionHasErrors(['vehicles' => 'เลือกรถอย่างน้อย 1 คัน']);
        $this->assign($d, [['vehicle_id' => $this->truck->id], ['vehicle_id' => $this->truck->id]])->assertSessionHasErrors(['vehicles.1.vehicle_id' => '6 ล้อเครน · 3กข-1234 ใส่ซ้ำ']);

        // each vehicle its driver (its usual one unless typed) and the others on it; blank / repeated names dropped
        $this->assign($d, [['vehicle_id' => $this->truck->id, 'crew' => ['วิชัย', '', 'วิชัย', 'สมศักดิ์']], ['vehicle_id' => $this->pickup->id, 'driver_name' => 'ธนา']])
            ->assertSessionHas('success', 'จัดรถแล้ว');
        $d->refresh();
        $this->assertSame(['scheduled', 'จัดรถแล้ว', $this->clerk->id, '20/11/2569 · 09:00 น.'], [$d->status, $d->stateLabel(), $d->scheduled_by, $d->when()], 'PM\'s day stays');
        $this->assertSame(['6 ล้อเครน · 3กข-1234, กระบะขาว · 2กข-555', ['สมศักดิ์', 'วิชัย', 'ธนา'], 'สมศักดิ์, วิชัย, ธนา (3/3 คน)', [], false],
            [$d->transport(), $d->people(), $d->peopleText(), $d->otherTypes(), $d->shortOfPeople()]);
        $this->assertSame('การจัดส่งรอบที่ 1: แผนกจัดส่งจัดรถแล้ว: 6 ล้อเครน · 3กข-1234, กระบะขาว · 2กข-555 · คน สมศักดิ์, วิชัย, ธนา (3/3 คน)', $this->lastLog());
        $this->assertSame(['แผนกจัดส่งจัดรถแล้ว'], $this->notices($this->pm, 'delivery'));
        $this->actingAs($this->pm)->get(route('projects.show', $this->project))->assertSeeInOrder(['แผนกจัดส่งจัดให้', 'สมศักดิ์', 'ธนา', '3 คน'])->assertDontSee('ครบตามที่ PM ขอ');   // each vehicle with its people

        // a kind PM did not ask for and fewer people: allowed, PM hears both
        $this->assign($d, [['vehicle_id' => $this->van->id]]);
        $d->refresh();
        $this->assertSame([['4 ล้อ'], true, 'ประยุทธ (1/3 คน)'], [$d->otherTypes(), $d->shortOfPeople(), $d->peopleText()]);
        $this->assertSame(['แผนกจัดส่งเปลี่ยนรถ / คน'], $this->notices($this->pm->fresh(), 'delivery'), 'the round\'s notice, updated');
        $body = $this->pm->notifications()->first()->data['body'];
        $this->assertStringContainsString('PM ขอ 6 ล้อเครน + กระบะ · ใช้ 4 ล้อ ด้วย', $body);
        $this->assertStringContainsString('คน 1/3 (น้อยกว่าที่ขอ)', $body);
        $this->actingAs($this->clerk)->get(route('deliveries.index', ['round' => $d->id]))->assertViewHas('tab', 'scheduled')->assertSee('ไม่ได้ขอ');
        $this->actingAs($this->clerk)->post(route('deliveries.reject', $d), ['reason' => 'รถไม่ว่างวันนั้น'])
            ->assertSessionHasErrors(['delivery' => 'ไม่รับงานได้เฉพาะรอบที่ยังไม่ได้จัดรถ — รอบนี้จัดรถแล้ว · ติดต่อ PM เพื่อเลื่อนหรือยกเลิก']);
    }

    public function test_the_project_page_card_shows_what_pm_asked_for_beside_what_the_delivery_department_put_on_it(): void
    {
        $first = $this->send(['cabinet_ids' => [$this->cab1->id]]);
        $this->assign($first, [['vehicle_id' => $this->truck->id, 'crew' => ['วิชัย']]])->assertSessionHas('success');
        $second = $this->send(['delivery_date' => '2026-11-25', 'cabinet_ids' => [$this->cab2->id], 'vehicle_types' => ['กระบะ'], 'crew_size' => 2, 'note' => 'เข้าทางประตูหลัง']);

        // the card (2026-12-03): the next round first, two lines a round; what PM asked for and the vehicles / people are in
        // the panel it opens (_delivery), at that round
        $this->actingAs($this->pm)->get(route('projects.show', $this->project))->assertOk()
            ->assertSeeInOrder(['aria-label="การจัดส่ง"', 'ส่งถึง', '0 / 2', 'รอบ 1', 'อีก 10 วัน', 'รอบ 2', 'ลงวันส่งมอบ'], false)
            ->assertSeeInOrder(['id="delivery-round-'.$first->id.'"', 'PM ขอ', 'สมศักดิ์', 'วิชัย', 'บางนา ประตู 2', 'คุณวิทยา'], false)
            ->assertSeeInOrder(['id="delivery-round-'.$second->id.'"', 'เข้าทางประตูหลัง'], false)
            ->assertSee("\$dispatch('pmo-delivery', {$second->id})", false)
            ->assertSee('id="delivery-round-'.$second->id.'"', false);   // the panel opens at that round
    }

    public function test_the_vehicles_and_people_are_corrected_after_it_left_and_from_the_project_page(): void
    {
        $d = $this->send();
        $this->pack($d, [$this->cab1, $this->cab2]);
        $this->assign($d)->assertSessionHasNoErrors();
        $this->actingAs($this->clerk)->post(route('deliveries.bill', $d))->assertSessionHasNoErrors();
        $this->actingAs($this->clerk)->post(route('deliveries.depart', $d))->assertSessionHasNoErrors();
        $scheduledAt = $d->fresh()->scheduled_at;

        // on its way: another person put down - the step stays ออกจากโรงงาน, PM hears it
        $this->actingAs($this->clerk)->get(route('deliveries.index', ['tab' => 'departed']))->assertSee('แก้รถ / คน');
        $this->assign($d, [['vehicle_id' => $this->truck->id, 'crew' => ['ธนา']]])->assertSessionHas('success', 'บันทึกรถ / คนแล้ว');
        $d->refresh();
        $this->assertSame(['departed', ['สมศักดิ์', 'ธนา']], [$d->status, $d->people()]);
        $this->assertEquals($scheduledAt, $d->scheduled_at, 'จัดรถ stays when it was');
        $this->assertStringContainsString('แผนกจัดส่งแก้รถ / คน', $this->lastLog());
        $this->assertSame(['แผนกจัดส่งเปลี่ยนรถ / คน'], $this->notices($this->pm->fresh(), 'delivery'));

        // got there: still correctable, still ส่งถึงแล้ว
        $this->actingAs($this->clerk)->post(route('deliveries.deliver', $d), ['delivered_at' => '2026-11-20 10:40', 'cabinet_ids' => [$this->cab1->id, $this->cab2->id]])->assertSessionHasNoErrors();
        $this->assign($d, [['vehicle_id' => $this->van->id]])->assertSessionHasNoErrors();
        $this->assertSame(['delivered', '4 ล้อ · 1กก-4455'], [$d->fresh()->status, $d->fresh()->transport()]);
        $this->actingAs($this->member)->post(route('deliveries.assign', $d), ['vehicles' => [['vehicle_id' => $this->truck->id]]])->assertForbidden();

        // the project page: whoever may work งานจัดส่ง gets แก้รถ / คน (that page, the round's window open); a department working on it does not
        $edit = route('deliveries.index', ['round' => $d->id, 'edit' => 1]);
        $this->actingAs($this->clerk)->get(route('projects.show', $this->project))->assertSee(e($edit), false);
        CabinetSubtask::forceCreate(['cabinet_task_id' => CabinetTask::where('cabinet_id', $this->cab1->id)->value('id'), 'name' => 'ประกอบ', 'department_id' => $this->member->department_id, 'assignment_status' => 'ACCEPTED', 'status' => 'not_started', 'progress' => 0]);
        $this->actingAs($this->member)->get(route('projects.show', $this->project))->assertOk()->assertSee('1กก-4455')->assertDontSee(e($edit), false);
        $this->actingAs($this->clerk)->get($edit)->assertOk()->assertViewHas('tab', 'delivered')->assertSee('x-init="setTimeout(() => openAssign(', false);
        $this->actingAs($this->clerk)->get(route('deliveries.index', ['round' => $d->id]))->assertDontSee('x-init="setTimeout(() => openAssign(', false);
    }

    public function test_a_delivered_round_takes_its_iv_after_the_project_is_closed(): void
    {
        $d = $this->send();
        $this->pack($d, [$this->cab1, $this->cab2]);
        $this->assign($d)->assertSessionHasNoErrors();
        $this->actingAs($this->clerk)->post(route('deliveries.bill', $d))->assertSessionHasNoErrors();
        $this->actingAs($this->clerk)->post(route('deliveries.depart', $d))->assertSessionHasNoErrors();
        $arrive = fn (array $over = []) => $this->actingAs($this->clerk)->post(route('deliveries.deliver', $d), $over + ['delivered_at' => '2026-11-20 10:40', 'cabinet_ids' => [$this->cab1->id, $this->cab2->id]]);
        $arrive()->assertSessionHasNoErrors();
        $this->actingAs($this->pm)->get(route('projects.show', $this->project))->assertSee('ยังไม่มีเลข IV')->assertSee(e(route('deliveries.index', ['round' => $d->id, 'edit' => 'arrival'])), false);
        $this->project->update(['status' => 'completed']);

        // closed: the IV, the note and the vehicles / people still go on the delivered round
        $arrive(['invoice_no' => 'IV2612-0001', 'issue' => 'ใบ IV มาทีหลัง'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assign($d, [['vehicle_id' => $this->van->id]])->assertSessionHasNoErrors();
        $d->refresh();
        $this->assertSame(['delivered', 'IV2612-0001', 'ใบ IV มาทีหลัง', '4 ล้อ · 1กก-4455'], [$d->status, $d->invoice_no, $d->issue, $d->transport()]);
        $this->assertStringContainsString('IV IV2612-0001', ActivityLog::where('project_id', $this->project->id)->where('description', 'like', '%แก้การส่งถึง%')->latest('id')->value('description'));
        $this->actingAs($this->pm)->get(route('projects.show', $this->project))->assertSee('IV2612-0001');
        $this->actingAs($this->clerk)->get(route('deliveries.index', ['round' => $d->id, 'edit' => 'arrival']))->assertSee('x-init="setTimeout(() => openDeliver(', false);

        // but not the rest: other cabinets, a step back
        $arrive(['cabinet_ids' => [$this->cab1->id]])->assertSessionHasErrors(['delivery' => 'โครงการปิดแล้ว · แก้เลข IV / วันเวลา / หมายเหตุ / ไฟล์ได้ แต่เอาตู้ออกจากรอบไม่ได้']);
        $this->actingAs($this->clerk)->post(route('deliveries.back', $d));
        $this->assertSame(['delivered', 2], [$d->fresh()->status, count($d->fresh()->cabinet_ids)]);
    }

    public function test_the_vehicles_a_day_already_has_are_shown_as_busy(): void
    {
        $this->assign($this->send(['cabinet_ids' => [$this->cab1->id]]));
        $this->send(['cabinet_ids' => [$this->cab2->id]]);
        $this->actingAs($this->clerk)->get(route('deliveries.index'))->assertViewHas('busy', fn ($b) => $b[$this->truck->id]['2026-11-20'][0]['label'] === 'SO-1 รอบ 1');
    }

    public function test_sent_back_with_a_reason_pm_picks_another_day_and_sends_it_again(): void
    {
        $d = $this->send();
        $this->actingAs($this->clerk)->post(route('deliveries.reject', $d), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($this->clerk)->post(route('deliveries.reject', $d), ['reason' => 'อื่น ๆ'])->assertSessionHasErrors(['reason' => 'พิมพ์รายละเอียดของเหตุผล']);
        $this->actingAs($this->clerk)->post(route('deliveries.reject', $d), ['reason' => 'รถไม่ว่างวันนั้น', 'note' => 'ว่างอีกที 24/11'])->assertSessionHas('success');

        $d->refresh();
        $this->assertSame(['rejected', 'รถไม่ว่างวันนั้น', $this->clerk->id], [$d->status, $d->rejected_reason, $d->rejected_by]);
        $this->assertSame('การจัดส่งรอบที่ 1: แผนกจัดส่งไม่รับงาน — เหตุผล: รถไม่ว่างวันนั้น · ว่างอีกที 24/11', $this->lastLog());
        $this->assertSame(['แผนกจัดส่งไม่รับงาน · เลือกวันใหม่'], $this->notices($this->pm, 'delivery_rejected'));
        $this->assign($d)->assertSessionHasErrors(['delivery' => 'รอบนี้ส่งกลับให้ PM แล้ว · รอ PM ส่งมาอีกครั้ง']);
        $this->actingAs($this->pm)->get(route('projects.show', $this->project))->assertSee('แผนกจัดส่งไม่รับงาน · รถไม่ว่างวันนั้น · ว่างอีกที 24/11')->assertSee('เลือกวันใหม่แล้วส่ง');

        $this->actingAs($this->pm)->put(route('project-deliveries.update', $d), $this->data(['delivery_date' => '2026-11-24']))->assertSessionHas('success', 'ส่งให้แผนกจัดส่งอีกครั้งแล้ว');
        $d->refresh();
        $this->assertSame(['waiting', null, '24/11/2569 · 09:00 น.'], [$d->status, $d->rejected_reason, $d->when()]);
        $this->assertSame('การจัดส่งรอบที่ 1: ส่งให้จัดส่งอีกครั้ง · 24/11/2569 · 09:00 น. · 2 ตู้ (MO-1, MO-2) · 6 ล้อเครน + กระบะ · 3 คน', $this->lastLog());
        $this->assertSame(['งานจัดส่งใหม่ · จัดรถ / คน', 'PM ส่งรอบส่งให้อีกครั้ง · จัดรถ / คน'], $this->notices($this->clerk->fresh(), 'delivery_todo'));
    }

    public function test_only_pm_moves_the_day_logged_like_fat_and_the_vehicles_stay(): void
    {
        $d = $this->send();
        $this->assign($d);

        $this->actingAs($this->pm)->put(route('project-deliveries.update', $d), $this->data(['delivery_date' => '2026-11-23']))->assertSessionHasNoErrors();
        $d->refresh();
        $this->assertSame(['scheduled', '23/11/2569 · 09:00 น.', 1], [$d->status, $d->when(), $d->vehicles()->count()], 'the vehicles stay on it');
        $this->assertSame('การจัดส่งรอบที่ 1: เลื่อนวันส่งจาก 20/11/2569 · 09:00 น. เป็น 23/11/2569 · 09:00 น.', $this->lastLog());
        $this->assertContains('PM เลื่อนวันส่งจาก 20/11/2569 · 09:00 น. · ตรวจว่ารถ / คนยังว่าง', $this->notices($this->clerk, 'delivery_todo'));

        // another way of sending takes the vehicles off: to be put on again
        $this->actingAs($this->pm)->put(route('project-deliveries.update', $d), $this->data(['delivery_date' => '2026-11-23', 'method' => 'external', 'carrier' => 'ไทยขนส่ง']))->assertSessionHasNoErrors();
        $d->refresh();
        $this->assertSame(['waiting', 0, null], [$d->status, $d->vehicles()->count(), $d->vehicle_types]);
        $this->assertContains('PM เปลี่ยนวิธีส่ง · จัดรถ / คนใหม่', $this->notices($this->clerk->fresh(), 'delivery_todo'));
        $this->assign($d, [['label' => '70-1234', 'driver_name' => 'คนขับไทยขนส่ง']])->assertSessionHasNoErrors();
        $this->assertSame('ขนส่งภายนอก · ไทยขนส่ง · 70-1234', $d->fresh()->transport());
    }

    public function test_a_moved_delivery_day_is_kept_per_round_with_its_reason(): void
    {
        // a draft's day is not a set day yet: moving it keeps nothing
        $this->actingAs($this->pm)->post(route('projects.deliveries.store', $this->project), $this->data(['send' => '0']))->assertSessionHasNoErrors();
        $draft = $this->project->deliveries()->first();
        $this->actingAs($this->pm)->put(route('project-deliveries.update', $draft), $this->data(['delivery_date' => '2026-11-21', 'send' => '0']))->assertSessionHasNoErrors();
        $this->assertSame(0, EventDateChange::count());
        $draft->delete();

        $d = $this->send();
        $this->assign($d);
        $this->actingAs($this->pm)->put(route('project-deliveries.update', $d), $this->data(['delivery_date' => '2026-11-23', 'move_note' => 'ลูกค้ายังไม่พร้อมรับ']))->assertSessionHasNoErrors();
        $this->actingAs($this->pm)->put(route('project-deliveries.update', $d), $this->data(['delivery_date' => '2026-11-23', 'delivery_time' => '13:00']))->assertSessionHasNoErrors();

        $this->assertSame('การจัดส่งรอบที่ 1: เลื่อนวันส่งจาก 20/11/2569 · 09:00 น. เป็น 23/11/2569 · 09:00 น. — ลูกค้ายังไม่พร้อมรับ',
            ActivityLog::where('action', 'delivery')->orderBy('id')->get()->pluck('description')->first(fn ($l) => str_contains($l, 'ลูกค้ายังไม่พร้อมรับ')));
        $this->assertSame([['delivery', $d->id, 'postpone', '20/11/2569 · 09:00 น.', '23/11/2569 · 09:00 น.'], ['delivery', $d->id, 'postpone', '23/11/2569 · 09:00 น.', '23/11/2569 · 13:00 น.']],
            EventDateChange::orderBy('id')->get()->map(fn ($c) => [$c->event, $c->event_id, $c->kind, $c->fromText(), $c->toText()])->all());
        $this->assertSame(2, DeliveryWindow::form($this->project, $d->fresh())['moves']);
        $this->actingAs($this->pm)->get(route('projects.show', $this->project))->assertOk()
            ->assertSee('เลื่อน 2 ครั้ง')->assertSeeInOrder(['ประวัติการเลื่อนวัน (2)', 'ครั้งที่ 2', 'ครั้งที่ 1', '+3 วัน', 'ลูกค้ายังไม่พร้อมรับ']);
    }

    public function test_packing_billing_leaving_and_arriving_tick_the_checklist_and_step_back_unticks(): void
    {
        $d = $this->send();
        $this->actingAs($this->clerk)->post(route('deliveries.bill', $d))->assertSessionHasErrors(['delivery' => 'ห่อตู้ให้ครบก่อน (ห่อแล้ว 0/2)']);

        // packing waits for the cabinet, not for the vehicles
        $this->pack($d, [$this->cab1])->assertSessionHas('success', 'บันทึกห่อตู้แล้ว');
        $d->refresh();
        $this->assertSame([true, false, 1, ['n' => 0, 'text' => 'ห่อ 1/2']], [$d->isPacked($this->cab1->id), $d->isPacked($this->cab2->id), $d->packedCount(), $d->step()]);
        $this->assertSame(['MO-1' => ['ห่อตู้เสร็จสิ้น'], 'MO-2' => []], $this->ticked());
        $this->assertSame('การจัดส่งรอบที่ 1: ห่อตู้เสร็จสิ้น MO-1 (ห่อแล้ว 1/2)', $this->lastLog());
        $this->assertSame(['ห่อตู้แล้ว 1/2'], $this->notices($this->pm, 'delivery'));

        // a hand may not tick the round's items any more (the other items stay the department's)
        $item = CabinetChecklist::where('name', 'แจ้งเปิดบิล')->whereHas('subtask.cabinetTask', fn ($q) => $q->where('cabinet_id', $this->cab1->id))->firstOrFail();
        $this->actingAs($this->clerk)->patchJson(route('checklists.toggle', $item), ['is_completed' => true])->assertStatus(423)
            ->assertJson(['message' => '"แจ้งเปิดบิล" ติ๊กจากหน้า "งานจัดส่ง" (รอบที่ 1) · Checklist นี้ดูได้อย่างเดียว']);

        $this->pack($d, [$this->cab2]);
        $this->assertSame(['ห่อตู้ครบแล้ว · รอแจ้งเปิดบิล'], $this->notices($this->pm->fresh(), 'delivery'), 'one notice for the round, replaced');
        $this->actingAs($this->clerk)->post(route('deliveries.depart', $d))->assertSessionHasErrors(['delivery' => 'รอบนี้ยังไม่ได้จัดรถ']);

        // แจ้งเปิดบิล: the billing department hears it (Settings > รถขนส่ง)
        $acc = Department::create(['name' => 'บัญชี', 'code' => 'AC', 'is_active' => true]);
        $clerkAcc = User::forceCreate(['name' => 'บัญชี', 'email' => 'dl-ac', 'password' => 'secret-pass', 'role' => 'member', 'department_id' => $acc->id, 'is_active' => true]);
        $this->actingAs($this->clerk)->put(route('settings.vehicles.billing'), ['department_id' => $acc->id])->assertRedirect()->assertSessionHas('success');
        $this->actingAs($this->clerk)->post(route('deliveries.bill', $d))->assertSessionHas('success', 'แจ้งเปิดบิลแล้ว');
        $this->assertSame(['แจ้งเปิดบิล'], $this->notices($clerkAcc, 'delivery_todo'));
        $this->assertSame(route('notifications.index'), $clerkAcc->notifications()->first()->data['url'], 'billing has no work in the project: the notice list');
        $this->assertSame(['MO-1' => ['ห่อตู้เสร็จสิ้น', 'แจ้งเปิดบิล'], 'MO-2' => ['ห่อตู้เสร็จสิ้น', 'แจ้งเปิดบิล']], $this->ticked());
        $this->pack($d, [$this->cab1], false)->assertSessionHasErrors(['delivery' => 'แจ้งเปิดบิลแล้ว · ย้อนขั้นก่อนถึงจะเอาการห่อออกได้']);
        $this->actingAs($this->pm)->put(route('project-deliveries.update', $d), $this->data(['cabinet_ids' => [$this->cab1->id]]))
            ->assertSessionHasErrors(['cabinet_ids' => 'รอบนี้แจ้งเปิดบิลแล้ว เปลี่ยนตู้ไม่ได้ · ให้แผนกจัดส่งย้อนขั้นก่อน']);

        $this->assign($d);
        $this->actingAs($this->clerk)->post(route('deliveries.depart', $d))->assertSessionHas('success');
        $this->assertSame(['MO-1' => ['ห่อตู้เสร็จสิ้น', 'แจ้งเปิดบิล', 'ดำเนินการส่งมอบ'], 'MO-2' => ['ห่อตู้เสร็จสิ้น', 'แจ้งเปิดบิล', 'ดำเนินการส่งมอบ']], $this->ticked());
        // one field for the day and the time; a broken one is refused
        $this->actingAs($this->clerk)->post(route('deliveries.deliver', $d), ['delivered_at' => '20/11/2569', 'cabinet_ids' => [$this->cab1->id]])
            ->assertSessionHasErrors(['delivered_at' => 'วันที่ / เวลาส่งถึงไม่ถูกต้อง']);
        $this->actingAs($this->clerk)->post(route('deliveries.deliver', $d), ['delivered_at' => '2026-11-20 10:40', 'invoice_no' => ' IV2611-0012 ',
            'issue' => 'รอยขีดข่วน', 'cabinet_ids' => [$this->cab1->id]])->assertSessionHasNoErrors();   // no receiver / delivery note number asked
        $d->refresh();
        $this->assertSame(['2026-11-20 10:40', 'IV2611-0012'], [$d->delivered_at->format('Y-m-d H:i'), $d->invoice_no], 'the day and time, and the IV number');
        $this->assertStringContainsString('10:40 น. · ', $this->lastLog());
        $this->assertStringContainsString('IV IV2611-0012', $this->lastLog());
        $this->assertSame(['delivered', [$this->cab1->id], ['n' => 4, 'text' => 'ส่งถึงแล้ว']], [$d->status, $d->cabinet_ids, $d->step()]);
        $this->assertSame([null, null], [$d->receiver, $d->doc_no]);
        $this->assertStringNotContainsString('ผู้รับ', $this->lastLog());
        $this->assertSame(['MO-1' => ['ห่อตู้เสร็จสิ้น', 'แจ้งเปิดบิล', 'ดำเนินการส่งมอบ', 'ส่งมอบ เสร็จสิ้น'], 'MO-2' => ['ห่อตู้เสร็จสิ้น', 'แจ้งเปิดบิล']], $this->ticked(),
            'what did not arrive is back at the factory');
        $this->assertSame([], $this->notices($this->pm, 'delivery_rejected'), 'หมายเหตุ is news, not a ต้องทำ');
        $this->assertContains('ส่งถึงแล้ว', $this->notices($this->pm, 'delivery'));
        $this->assertSame(1, (int) CabinetSubtask::whereHas('cabinetTask', fn ($q) => $q->where('cabinet_id', $this->cab1->id)->where('sequence', 15))->value('progress') / 100, 'progress follows the ticks');

        // ย้อนขั้น one step at a time, unticking with it
        $this->actingAs($this->clerk)->post(route('deliveries.back', $d))->assertSessionHasNoErrors();
        $this->assertSame(['departed', ['ห่อตู้เสร็จสิ้น', 'แจ้งเปิดบิล', 'ดำเนินการส่งมอบ']], [$d->fresh()->status, $this->ticked()['MO-1']]);
        $this->actingAs($this->clerk)->post(route('deliveries.back', $d));
        $this->assertSame(['scheduled', ['ห่อตู้เสร็จสิ้น', 'แจ้งเปิดบิล']], [$d->fresh()->status, $this->ticked()['MO-1']]);
        $this->actingAs($this->clerk)->post(route('deliveries.back', $d));
        $this->assertSame([null, ['ห่อตู้เสร็จสิ้น'], 'การจัดส่งรอบที่ 1: ย้อนขั้น แจ้งเปิดบิลแล้ว → ห่อครบ · รอแจ้งเปิดบิล'], [$d->fresh()->billed_at, $this->ticked()['MO-1'], $this->lastLog()]);
        $this->actingAs($this->clerk)->post(route('deliveries.back', $d))->assertSessionHasErrors(['delivery' => 'ไม่มีขั้นให้ย้อน']);

        // a cancelled round takes its ticks with it, and the items are a hand's again
        $this->actingAs($this->pm)->delete(route('project-deliveries.destroy', $d))->assertSessionHasNoErrors();
        $this->assertSame(['MO-1' => [], 'MO-2' => ['ห่อตู้เสร็จสิ้น', 'แจ้งเปิดบิล']], $this->ticked());
    }

    public function test_arriving_takes_files_kept_as_a_project_comment_for_the_round(): void
    {
        $d = $this->send();
        $this->pack($d, [$this->cab1, $this->cab2]);
        $this->assign($d);
        $this->actingAs($this->clerk)->post(route('deliveries.bill', $d))->assertSessionHasNoErrors();
        $this->actingAs($this->clerk)->post(route('deliveries.depart', $d))->assertSessionHasNoErrors();
        $arrive = fn (array $files) => $this->actingAs($this->clerk)->post(route('deliveries.deliver', $d), ['delivered_at' => '2026-11-20 00:00',
            'cabinet_ids' => [$this->cab1->id, $this->cab2->id], 'files' => $files]);
        $uploads = public_path('uploads/comment-attachments');
        $before = is_dir($uploads) ? scandir($uploads) : [];

        try {
            $arrive([UploadedFile::fake()->create('x.exe', 5)])->assertSessionHasErrors('files.0');
            $arrive(array_fill(0, 6, UploadedFile::fake()->image('a.jpg')))->assertSessionHasErrors(['files' => 'แนบได้ครั้งละไม่เกิน 5 ไฟล์']);
            $this->assertSame(['departed', 0], [$d->fresh()->status, CommentAttachment::count()], 'a refused save keeps nothing');

            $arrive([UploadedFile::fake()->create('DO-0412 เซ็นรับ.pdf', 30, 'application/pdf'), UploadedFile::fake()->image('หน้างาน.jpg')])
                ->assertSessionHasNoErrors()->assertSessionHas('success', 'บันทึกส่งถึงแล้ว');
            $note = ActivityLog::where('action', 'note')->sole();
            $this->assertSame([Project::class, $this->project->id, $this->clerk->id, ['delivery_id' => $d->id], 'ไฟล์การจัดส่งรอบที่ 1 · ส่งถึงแล้ว 20/11/2569'],
                [$note->loggable_type, $note->loggable_id, $note->user_id, $note->changes, $note->description], 'a comment of the project, so its Comment tab has it');
            $this->assertStringEndsWith('· แนบไฟล์ 2 ไฟล์', $this->lastLog());
            $said = fn () => $this->pm->fresh()->notifications()->get()->map(fn ($n) => $n->data['title'].' → '.$n->data['url'])->all();
            $this->assertContains('ส่งถึงแล้ว · แนบไฟล์ 2 ไฟล์ → '.route('projects.show', $this->project).'#delivery', $said(), 'PM is told there are files; the notice opens the panel');
            $this->pm->unreadNotifications->markAsRead();

            // แก้การส่งถึง adds; what was there stays
            $arrive([UploadedFile::fake()->image('เพิ่ม.png')])->assertSessionHasNoErrors();
            $this->assertSame(['DO-0412 เซ็นรับ.pdf', 'หน้างาน.jpg', 'เพิ่ม.png'], ProjectDelivery::filesOf([$d->id])->get($d->id)->pluck('original_name')->all());
            $this->assertTrue(ProjectDelivery::filesOf([$d->id + 1])->isEmpty());
            $this->assertContains('ส่งถึงแล้ว · แนบไฟล์เพิ่ม 1 ไฟล์ → '.route('projects.show', $this->project).'#delivery', $said(), 'files added later are told too');

            // the project page, as งานจัดส่ง: the photos as pictures, the PDF as its kind; photos and the PDF open over the page
            $html = $this->actingAs($this->pm)->get(route('projects.show', $this->project))->assertOk()->assertSee('aria-label="ไฟล์ตอนส่งถึง 3 ไฟล์"', false)->getContent();
            $this->assertSame([3, 2, 1], [substr_count($html, "\$dispatch('pmo-file'"), preg_match_all('/<img src="[^"]+\.(jpg|png)" alt="" loading="lazy"/', $html), substr_count($html, '\u0022kind\u0022:\u0022pdf\u0022')]);
            $this->assertStringContainsString('เปิดแท็บใหม่ / ดาวน์โหลด', $html, 'the viewer is on the page');

            foreach ([route('deliveries.index', ['tab' => 'delivered']), route('projects.show', $this->project), route('projects.show', ['project' => $this->project, 'tab' => 'comment'])] as $url) {
                $this->actingAs($this->pm)->get($url)->assertOk()->assertSee('DO-0412 เซ็นรับ.pdf')->assertSee('เพิ่ม.png');
            }
        } finally {
            foreach (array_diff(is_dir($uploads) ? scandir($uploads) : [], $before) as $f) {
                @unlink($uploads.'/'.$f);   // the uploader writes to public/: leave the folder as it was
            }
        }
    }

    public function test_the_driver_may_report_ส่งถึงแล้ว_without_a_photo(): void
    {
        $d = $this->send();
        $this->pack($d, [$this->cab1, $this->cab2]);
        $this->assign($d);
        $this->actingAs($this->clerk)->post(route('deliveries.bill', $d))->assertSessionHasNoErrors();
        $this->actingAs($this->clerk)->post(route('deliveries.depart', $d))->assertSessionHasNoErrors();
        $link = DriverLinkController::urlFor($d, $this->clerk);
        auth()->logout();

        $this->get($link)->assertOk()->assertSee('ถ่ายรูปตอนส่งถึง')->assertSee('(ถ้ามี)');
        $this->post($link, ['issue' => 'ไม่มีสัญญาณ ถ่ายรูปไม่ได้'])->assertRedirect()->assertSessionHasNoErrors();
        $d->refresh();
        $this->assertSame(['delivered', 'ไม่มีสัญญาณ ถ่ายรูปไม่ได้'], [$d->status, $d->issue]);
        $this->assertNotNull($d->review_at, 'still รอตรวจ: the delivery department looks at it first');
        $this->assertContains('คนขับแจ้งส่งถึง · ไม่มีรูป · รอตรวจ', $this->clerk->fresh()->notifications()->get()->map(fn ($n) => $n->data['title'])->all());
    }

    public function test_the_driver_sends_the_photos_and_ส่งถึงแล้ว_through_a_link_with_no_login(): void
    {
        $d = $this->send();
        $this->pack($d, [$this->cab1, $this->cab2]);
        $this->assign($d);
        $this->actingAs($this->clerk)->post(route('deliveries.bill', $d))->assertSessionHasNoErrors();
        $link = DriverLinkController::urlFor($d, $this->clerk);
        $path = parse_url($link, PHP_URL_PATH).'?'.parse_url($link, PHP_URL_QUERY);
        // ข้อความส่งงาน: the crew's LINE message from the round, its link at the end (it works once the round has left)
        $row = collect($this->actingAs($this->clerk)->get(route('deliveries.index', ['tab' => 'scheduled']))->viewData('rows'))->firstWhere('id', $d->id);
        $this->project->forceFill(['payment_terms' => 'Cr.60'])->saveQuietly();
        $brief = DeliveryBrief::text($d->fresh(['project', 'vehicles.vehicle']), Cabinet::whereIn('id', $d->cabinet_ids)->get()->keyBy('id'), $row['driverUrl']);
        foreach (['ทำการส่งตู้', "\nA = 1 SET", '💰 เงื่อนไขการชำระ : Cr.60', '🚚 รถ : ', 'โทรหาลูกค้าก่อนออกจากบริษัททุกครั้ง', $row['driverUrl']] as $part) {
            $this->assertStringContainsString($part, $brief);
        }
        $this->assertStringEndsWith($row['driverUrl'], $row['brief']);
        auth()->logout();
        $this->get($path)->assertOk()->assertSee('รอบนี้ยังไม่ได้ออกจากโรงงาน');

        $this->actingAs($this->clerk)->post(route('deliveries.depart', $d))->assertSessionHasNoErrors();
        $this->assertNotNull(collect($this->actingAs($this->clerk)->get(route('deliveries.index', ['tab' => 'departed']))->viewData('rows'))->firstWhere('id', $d->id)['driverUrl']);
        auth()->logout();
        $this->get($path)->assertOk()->assertSee('ถ่ายรูปตอนส่งถึง')->assertDontSee('คุณทดสอบ');
        $this->get(str_replace('by='.$this->clerk->id, 'by='.$this->pm->id, $path))->assertForbidden();   // signed: who shared it cannot be changed
        $other = ProjectDelivery::forceCreate(['project_id' => $this->project->id, 'round' => 9, 'delivery_date' => '2026-11-25', 'status' => 'departed',
            'cabinet_ids' => [], 'method' => 'company', 'created_by' => $this->pm->id]);   // another round: its number in this link opens nothing
        $this->get(str_replace('/drive/'.$d->id, '/drive/'.$other->id, $path))->assertForbidden();

        $uploads = public_path('uploads/comment-attachments');
        $before = is_dir($uploads) ? scandir($uploads) : [];
        try {
            $this->post($path, ['issue' => 'ฝนตก', 'files' => [UploadedFile::fake()->image('ใบส่งของ.jpg'), UploadedFile::fake()->image('ตู้.jpg')]])
                ->assertRedirect()->assertSessionHasNoErrors();
            $d->refresh();
            $this->assertSame(['delivered', [$this->cab1->id, $this->cab2->id], 'ฝนตก'], [$d->status, $d->cabinet_ids, $d->issue], 'every cabinet of the round, now');
            $this->assertStringEndsWith('· แนบไฟล์ 2 ไฟล์ · ผ่านลิงก์คนขับ · รอแผนกจัดส่งตรวจ', $this->lastLog());
            $this->assertSame(2, ProjectDelivery::filesOf([$d->id])->get($d->id)->count());
            $this->assertNotNull($d->review_at, 'รอตรวจ');
            $this->assertContains('คนขับแจ้งส่งถึง · 2 รูป · รอตรวจ', $this->clerk->fresh()->notifications()->get()->map(fn ($n) => $n->data['title'])->all(), 'the one who shared it hears it');
            $pmTold = fn () => $this->pm->fresh()->notifications()->get()->filter(fn ($n) => str_starts_with($n->data['title'], 'ส่งถึงแล้ว'))->count();
            $this->assertSame(0, $pmTold(), 'PM is not told until it is checked');
            $this->assertSame([$d->id], collect($this->actingAs($this->clerk)->get(route('deliveries.index', ['tab' => 'delivered']))->assertSee('ตรวจแล้ว · แจ้ง PM')->viewData('rows'))->where('review', '!=', '')->pluck('id')->all());

            // ตรวจแล้ว · แจ้ง PM: PM hears it now (with the files and the หมายเหตุ, as news); once only
            $this->actingAs($this->member)->post(route('deliveries.review', $d))->assertForbidden();
            $this->actingAs($this->clerk)->post(route('deliveries.review', $d))->assertSessionHasNoErrors();
            $this->assertNull($d->fresh()->review_at);
            $this->assertContains('ส่งถึงแล้ว · แนบไฟล์ 2 ไฟล์', $this->notices($this->pm, 'delivery'));
            $this->assertSame([], $this->notices($this->pm, 'delivery_rejected'));
            $this->assertSame('การจัดส่งรอบที่ 1: แผนกจัดส่งตรวจข้อมูลจากคนขับแล้ว', $this->lastLog());
            $this->actingAs($this->clerk)->post(route('deliveries.review', $d))->assertSessionHasErrors(['delivery' => 'รอบนี้ไม่มีอะไรรอตรวจ']);
            auth()->logout();
            $this->get($path)->assertOk()->assertSee('ได้รับแล้ว ขอบคุณครับ')->assertDontSee('ถ่ายรูปตอนส่งถึง');
            $this->post($path, ['files' => [UploadedFile::fake()->image('อีก.jpg')]])->assertRedirect();
            $this->assertSame(2, ProjectDelivery::filesOf([$d->id])->get($d->id)->count(), 'arrived: the link takes nothing more');
        } finally {
            foreach (array_diff(is_dir($uploads) ? scandir($uploads) : [], $before) as $f) {
                @unlink($uploads.'/'.$f);
            }
        }

        $this->clerk->forceFill(['is_active' => false])->save();
        $this->get($path)->assertOk()->assertSee('ลิงก์นี้ใช้ไม่ได้แล้ว');
    }

    public function test_the_delivery_department_corrects_what_the_driver_sent_and_that_tells_pm(): void
    {
        $d = $this->send();
        $this->pack($d, [$this->cab1, $this->cab2]);
        $this->assign($d);
        $this->actingAs($this->clerk)->post(route('deliveries.bill', $d));
        $this->actingAs($this->clerk)->post(route('deliveries.depart', $d));
        // the driver's report, as the link saves it (no files here)
        app(DeliveryFlow::class)->deliver($d, ['delivered_date' => '2026-11-20', 'cabinet_ids' => [$this->cab1->id, $this->cab2->id]], $this->clerk, [], 'ผ่านลิงก์คนขับ', review: true);
        $this->assertNotNull($d->fresh()->review_at);
        $arrived = fn () => array_values(array_filter($this->notices($this->pm, 'delivery'), fn ($t) => str_starts_with($t, 'ส่งถึงแล้ว')));
        $this->assertSame([], $arrived());

        // one cabinet did not go: แก้ข้อมูลส่งถึง = checked, PM hears it as an arrival (not a correction)
        $this->actingAs($this->clerk)->post(route('deliveries.deliver', $d), ['delivered_at' => '2026-11-20 00:00', 'cabinet_ids' => [$this->cab1->id]])->assertSessionHasNoErrors();
        $this->assertNull($d->fresh()->review_at);
        $this->assertStringEndsWith('· ไม่ได้ส่ง MO-2 · ตรวจแล้ว', $this->lastLog());
        $this->assertSame(['ส่งถึงแล้ว'], $arrived());

        // ย้อนขั้น from a report still waiting takes the wait with it
        app(DeliveryFlow::class)->deliver($d, ['delivered_date' => '2026-11-20', 'cabinet_ids' => [$this->cab1->id]], $this->clerk, [], 'ผ่านลิงก์คนขับ', review: true);
        $this->actingAs($this->clerk)->post(route('deliveries.back', $d))->assertSessionHasNoErrors();
        $this->assertSame(['departed', null], [$d->fresh()->status, $d->fresh()->review_at]);
    }

    public function test_a_round_takes_a_gps_link_from_pm_or_the_delivery_department(): void
    {
        // PM: what LINE shares ("📍 … link") keeps the link; anything not Google Maps is refused
        $this->actingAs($this->pm)->post(route('projects.deliveries.store', $this->project), $this->data(['map_url' => 'https://evil.example/maps']))
            ->assertSessionHasErrors('map_url');
        $d = $this->send(['map_url' => '📍 Playland https://maps.app.goo.gl/VBipkwn8ytpzy']);
        $this->assertSame('https://maps.app.goo.gl/VBipkwn8ytpzy', $d->map_url);
        $this->assertSame($d->map_url, $d->navUrl());

        // the delivery department changes it with the vehicles (coordinates become a link); left out = kept
        $this->actingAs($this->clerk)->post(route('deliveries.assign', $d), ['vehicles' => [['vehicle_id' => $this->truck->id]], 'map_url' => '19.91, 99.84'])->assertSessionHasNoErrors();
        $this->assertSame('https://www.google.com/maps/search/?api=1&query=19.91,99.84', $d->fresh()->map_url);
        $this->assign($d)->assertSessionHasNoErrors();
        $this->assertSame('https://www.google.com/maps/search/?api=1&query=19.91,99.84', $d->fresh()->map_url);
        $this->actingAs($this->clerk)->post(route('deliveries.assign', $d), ['vehicles' => [['vehicle_id' => $this->truck->id]], 'map_url' => 'ถนนสุขุมวิท'])->assertSessionHasErrors('map_url');

        // it is in the crew's message and on the driver's page; with none, the page searches the site's words
        $row = collect($this->actingAs($this->clerk)->get(route('deliveries.index', ['tab' => 'scheduled']))->viewData('rows'))->firstWhere('id', $d->id);
        $this->assertStringContainsString('🌏 โลเคชั่น : https://www.google.com/maps/search/?api=1&query=19.91,99.84', $row['brief']);
        auth()->logout();
        $path = parse_url($row['driverUrl'], PHP_URL_PATH).'?'.parse_url($row['driverUrl'], PHP_URL_QUERY);
        $this->get($path)->assertSee('นำทางไปหน้างาน');
        $d->forceFill(['map_url' => null])->saveQuietly();
        $this->get($path)->assertSee('ค้นหาสถานที่ในแผนที่')->assertSee('query='.rawurlencode('บางนา ประตู 2'), false);
    }

    public function test_files_the_server_cannot_keep_save_nothing(): void
    {
        $d = $this->send();
        $this->pack($d, [$this->cab1, $this->cab2]);
        $this->assign($d);
        $this->actingAs($this->clerk)->post(route('deliveries.bill', $d));
        $this->actingAs($this->clerk)->post(route('deliveries.depart', $d))->assertSessionHasNoErrors();
        $this->mock(CommentAttachmentUploader::class, fn ($m) => $m->shouldReceive('ready')->andReturn(false)->shouldNotReceive('store'));
        $logs = ActivityLog::count();

        $this->actingAs($this->clerk)->post(route('deliveries.deliver', $d), ['delivered_at' => '2026-11-20 00:00', 'cabinet_ids' => [$this->cab1->id],
            'files' => [UploadedFile::fake()->image('a.jpg')]])->assertSessionHasErrors('files');
        $this->assertSame(['departed', $logs], [$d->fresh()->status, ActivityLog::count()], 'no history line, no empty comment: the log cannot roll back on MyISAM');
    }

    public function test_a_round_is_late_after_its_day(): void
    {
        $d = $this->send(['delivery_date' => '2026-11-16', 'delivery_time' => '']);
        $this->assertSame(['16/11/2569', null], [$d->when(), $d->delivery_end_date]);
        $this->assertFalse($d->isOverdue(Carbon::parse('2026-11-16')));
        $this->assertTrue($d->isOverdue(Carbon::parse('2026-11-17')), 'past its day and not there yet');
    }

    public function test_a_round_may_go_over_several_days_of_pm(): void
    {
        $this->actingAs($this->pm)->post(route('projects.deliveries.store', $this->project), $this->data(['delivery_end_date' => '2026-11-19']))
            ->assertSessionHasErrors(['delivery_end_date' => 'วันสุดท้ายที่ส่งต้องไม่ก่อนวันแรก']);
        $d = $this->send(['cabinet_ids' => [$this->cab1->id], 'delivery_end_date' => '2026-11-22']);
        $this->assertSame(['20–22/11/2569 · 09:00 น.', ['2026-11-20', '2026-11-21', '2026-11-22']], [$d->when(), $d->days()]);
        $this->assertFalse($d->isOverdue(Carbon::parse('2026-11-22')));
        $this->assertTrue($d->isOverdue(Carbon::parse('2026-11-23')));
        $this->assertSame('ส่งให้แผนกจัดส่ง รอบที่ 1: 20–22/11/2569 · 09:00 น. · 1 ตู้ (MO-1) · 6 ล้อเครน + กระบะ · 3 คน', $this->lastLog());
        $task = collect(app(PlanningBoard::class)->tasks($this->pm))->firstWhere('id', 'p'.$this->project->id);
        $this->assertSame(['2026-11-20', '2026-11-22'], [$task['deliveries'][0]['date'], $task['deliveries'][0]['end']]);

        // the truck on it is busy every one of its days; a one-day round the same week is not on them
        $this->assign($d);
        $other = $this->send(['cabinet_ids' => [$this->cab2->id], 'delivery_date' => '2026-11-21']);
        $this->actingAs($this->clerk)->get(route('deliveries.index'))->assertViewHas('busy', fn ($b) => array_keys($b[$this->truck->id]) === ['2026-11-20', '2026-11-21', '2026-11-22']);

        // moved: from - to in the log; the same days again (an end equal to the start = one day) is no move
        $this->actingAs($this->pm)->put(route('project-deliveries.update', $d), $this->data(['cabinet_ids' => [$this->cab1->id], 'delivery_date' => '2026-11-24', 'delivery_end_date' => '2026-11-25']))->assertSessionHasNoErrors();
        $this->assertSame('การจัดส่งรอบที่ 1: เลื่อนวันส่งจาก 20–22/11/2569 · 09:00 น. เป็น 24–25/11/2569 · 09:00 น.', $this->lastLog());
        $this->actingAs($this->pm)->put(route('project-deliveries.update', $other), $this->data(['cabinet_ids' => [$this->cab2->id], 'delivery_date' => '2026-11-21', 'delivery_end_date' => '2026-11-21']))->assertSessionHasNoErrors();
        $this->assertNull($other->fresh()->delivery_end_date);
        $this->assertSame('การจัดส่งรอบที่ 2: แก้รายละเอียด', $this->lastLog());
        $this->actingAs($this->pm)->get(route('projects.deliveries.form', [$this->project, 'delivery' => $d->id]))
            ->assertViewHas('f', fn ($f) => $f['delivery_date'] === '2026-11-24' && $f['delivery_end_date'] === '2026-11-25' && $f['was'] === '2026-11-24|2026-11-25');
    }

    public function test_who_may_do_what_and_a_closed_project_refuses(): void
    {
        $this->actingAs($this->member)->post(route('projects.deliveries.store', $this->project), $this->data())->assertForbidden();
        $this->actingAs($this->member)->get(route('projects.deliveries.form', $this->project))->assertForbidden();
        $this->actingAs($this->clerk)->post(route('projects.deliveries.store', $this->project), $this->data())->assertForbidden();
        $this->actingAs($this->member)->get(route('deliveries.index'))->assertForbidden();
        $this->actingAs($this->member)->get(route('dashboard'))->assertDontSee(route('deliveries.index'));
        $this->actingAs($this->clerk)->get(route('deliveries.index'))->assertOk()->assertSee('ไม่มีรอบที่รอจัดรถ');

        $this->project->update(['status' => 'completed']);
        $this->actingAs($this->pm)->post(route('projects.deliveries.store', $this->project), $this->data());
        $this->assertSame(0, ProjectDelivery::count());
    }

    public function test_planning_carries_the_day_the_steps_and_opens_the_window_that_saves_as_json(): void
    {
        $this->actingAs($this->pm)->get(route('projects.deliveries.form', $this->project))->assertOk()->assertSee('id="project-delivery"', false)->assertSee('MO-2')
            ->assertViewHas('f', fn ($f) => $f['title'] === 'นัดส่งรอบที่ 1' && $f['verb'] === 'POST' && $f['method'] === 'company' && $f['vehicle_types'] === []);
        $this->actingAs($this->pm)->postJson(route('projects.deliveries.store', $this->project), $this->data(['cabinet_ids' => []]))->assertStatus(422)->assertJsonValidationErrors('cabinet_ids');
        $this->actingAs($this->pm)->postJson(route('projects.deliveries.store', $this->project), $this->data())->assertOk()->assertExactJson(['message' => 'ส่งให้แผนกจัดส่งแล้ว']);
        $d = ProjectDelivery::firstOrFail();
        $this->actingAs($this->pm)->get(route('projects.deliveries.form', $this->project))
            ->assertViewHas('cabinets', fn ($c) => $c[0]['where'] === 'อยู่ในรอบที่ 1' && $c[1]['progress'] === 40)
            ->assertViewHas('types', ['4 ล้อ', '6 ล้อเครน', 'กระบะ']);
        $this->actingAs($this->pm)->get(route('projects.deliveries.form', [$this->project, 'delivery' => $d->id]))
            ->assertViewHas('f', fn ($f) => $f['id'] === $d->id && $f['verb'] === 'PUT' && $f['delivery_date'] === '2026-11-20' && $f['vehicle_types'] === ['6 ล้อเครน', 'กระบะ'] && $f['picked'] === '');
        $other = Project::forceCreate(['project_no' => 'SO-2', 'project_name' => 'X', 'customer_name' => 'C', 'status' => 'in_progress', 'priority' => 'normal']);
        $this->actingAs($this->pm)->get(route('projects.deliveries.form', [$other, 'delivery' => $d->id]))->assertNotFound();

        $json = fn (User $u) => collect(app(PlanningBoard::class)->tasks($u))->firstWhere('id', 'p'.$this->project->id)['deliveries'] ?? [];
        $this->assertSame([['id' => $d->id, 'round' => 1, 'date' => '2026-11-20', 'end' => '2026-11-20', 'time' => '09:00', 'status' => 'waiting', 'wait' => true, 'why' => '',
            'cabs' => ['c'.$this->cab1->id, 'c'.$this->cab2->id], 'method' => 'company', 'own' => false, 'packed' => [], 'step' => 0, 'stepText' => 'ห่อ 0/2', 'billed' => false,
            'car' => '6 ล้อเครน + กระบะ', 'carFull' => '6 ล้อเครน + กระบะ', 'driver' => '', 'crew' => 3, 'people' => '', 'dep' => null, 'at' => null, 'pending' => false]], $json($this->pm), 'no vehicle yet: the kinds PM asked for');
        $this->actingAs($this->clerk)->postJson(route('deliveries.assign', $d), ['vehicles' => [['vehicle_id' => $this->truck->id], ['vehicle_id' => $this->pickup->id]]])
            ->assertOk()->assertExactJson(['message' => 'จัดรถแล้ว']);
        $this->pack($d, [$this->cab2]);
        $this->assertSame(['scheduled', false, ['c'.$this->cab2->id], 'ห่อ 1/2', '6 ล้อเครน + กระบะขาว', 'สมศักดิ์, อนันต์ (2/3 คน)'],
            array_values(array_intersect_key($json($this->pm)[0], array_flip(['status', 'wait', 'car', 'packed', 'stepText', 'people']))));

        $this->actingAs($this->pm)->deleteJson(route('project-deliveries.destroy', $d))->assertOk()->assertExactJson(['message' => 'ยกเลิกรอบส่งแล้ว']);
        $this->assertSame(0, ProjectDelivery::count());
        $this->assertContains('PM ยกเลิกรอบส่ง', $this->notices($this->clerk, 'delivery'));
    }

    public function test_planning_shows_the_delivery_department_its_rounds_of_projects_with_no_sub_task_of_its_own_as_งานขนส่ง(): void
    {
        $other = Project::forceCreate(['project_no' => 'SO-2', 'project_name' => 'X', 'customer_name' => 'C', 'status' => 'in_progress', 'priority' => 'normal', 'due_date' => '2026-12-20']);
        $round = ProjectDelivery::forceCreate(['project_id' => $other->id, 'round' => 1, 'delivery_date' => '2026-11-25', 'status' => 'draft', 'cabinet_ids' => [], 'method' => 'company', 'created_by' => $this->pm->id]);
        $tasks = fn (User $u) => collect(app(PlanningBoard::class)->tasks($u))->keyBy('id');

        $this->assertFalse($tasks($this->clerk)->has('p'.$other->id), "PM's draft is not theirs yet");
        $round->forceFill(['status' => 'waiting'])->save();
        $row = $tasks($this->clerk)->get('p'.$other->id);
        $this->assertTrue($row['ship']);
        $this->assertSame([[$round->id, '2026-11-25', 'waiting']], array_map(fn ($d) => [$d['id'], $d['date'], $d['status']], $row['deliveries']));
        $this->assertSame([], $row['subtasks']);
        $this->assertArrayNotHasKey('ship', $tasks($this->clerk)->get('p'.$this->project->id), 'a project with its Sub Tasks stays Sub Task work');
        $this->assertTrue($tasks($this->clerk)->has('p'.$this->project->id));

        $this->assertFalse($tasks($this->member)->has('p'.$other->id), 'another department: not its work');
        $this->assertArrayNotHasKey('ship', $tasks($this->pm)->get('p'.$other->id), 'PMO sees every project as before');
        $this->assertSame([], app(PlanningBoard::class)->tasks($this->clerk, [$this->project->id + 999]));
        $this->assertTrue(collect(app(PlanningBoard::class)->tasks($this->clerk, [$other->id]))->first()['ship'], 'a sync answer for that project keeps it');

        $other->forceFill(['status' => 'completed'])->saveQuietly();
        $this->assertFalse($tasks($this->clerk)->has('p'.$other->id), 'closed projects are left out');
    }

    public function test_planning_opens_งานจัดส่ง_for_one_project_in_the_รอบส่ง_window(): void
    {
        $other = Project::forceCreate(['project_no' => 'SO-2', 'project_name' => 'X', 'customer_name' => 'C', 'status' => 'in_progress', 'priority' => 'normal', 'due_date' => '2026-12-20']);
        $theirs = ProjectDelivery::forceCreate(['project_id' => $other->id, 'round' => 1, 'delivery_date' => '2026-11-25', 'status' => 'waiting', 'cabinet_ids' => [], 'method' => 'company', 'created_by' => $this->pm->id]);
        ProjectDelivery::forceCreate(['project_id' => $other->id, 'round' => 2, 'delivery_date' => '2026-11-26', 'status' => 'draft', 'cabinet_ids' => [], 'method' => 'company', 'created_by' => $this->pm->id]);
        $old = ProjectDelivery::forceCreate(['project_id' => $other->id, 'round' => 3, 'delivery_date' => '2026-01-05', 'status' => 'delivered', 'delivered_at' => '2026-01-05', 'cabinet_ids' => [], 'method' => 'company', 'created_by' => $this->pm->id]);
        $this->send();   // a round of the other project

        $page = $this->actingAs($this->clerk)->get(route('deliveries.index', ['embed' => 1, 'project' => $other->id, 'round' => $theirs->id]))->assertOk()
            ->assertViewHas('tab', 'all')->assertDontSee('id="dl-tabs"', false)->assertDontSee('app-sidebar', false);
        $this->assertSame([$theirs->id, $old->id], collect($page->viewData('rows'))->pluck('id')->all(), 'its sent rounds in order, the long delivered one too, not the draft or other projects');
        $this->actingAs($this->clerk)->get(route('deliveries.index'))->assertSee('app-sidebar', false)->assertSee('id="dl-tabs"', false);

        $config = fn (User $u) => $this->actingAs($u)->get(route('planning.board'))->viewData('config');
        $this->assertStringContainsString('embed=1', $config($this->clerk)['shipUrl']);
        $this->assertNull($config($this->pm)['shipUrl'], 'PM keeps its own การจัดส่ง window');
        $this->assertNull($config($this->member)['shipUrl']);
    }

    public function test_the_delivery_department_keeps_the_vehicles_and_the_reasons(): void
    {
        $this->actingAs($this->member)->get(route('settings.vehicles.index'))->assertForbidden();
        $this->actingAs($this->clerk)->get(route('settings.vehicles.index'))->assertOk()->assertSee('6 ล้อเครน')->assertSee('รถไม่ว่างวันนั้น')->assertSee('แจ้งเปิดบิล');
        $this->actingAs($this->clerk)->post(route('settings.vehicles.store'), ['name' => 'กระบะดำ', 'type' => ' กระบะ ', 'plate' => '1กข-9999', 'capacity' => 1])->assertSessionHasNoErrors();
        $spare = Vehicle::where('name', 'กระบะดำ')->firstOrFail();
        $this->assertSame(['4 ล้อ', '6 ล้อเครน', 'กระบะ'], Vehicle::types(), 'PM asks for the kinds of the vehicles in use');
        $this->actingAs($this->clerk)->delete(route('settings.vehicles.destroy', $spare));
        $this->assertNull(Vehicle::find($spare->id));

        $this->assign($this->send());
        $this->actingAs($this->admin)->delete(route('settings.vehicles.destroy', $this->truck));
        $this->assertFalse($this->truck->fresh()->is_active);
        $this->assertSame('6 ล้อเครน · 3กข-1234', ProjectDelivery::first()->transport(), 'its rounds still say which vehicle went');

        $this->actingAs($this->clerk)->put(route('settings.vehicles.reasons'), ['reasons' => " คิวรถเต็ม \nอื่น ๆ\n\nลูกค้ายังไม่พร้อมรับ\nคิวรถเต็ม"])->assertSessionHasNoErrors();
        $this->assertSame(['คิวรถเต็ม', 'ลูกค้ายังไม่พร้อมรับ'], ProjectDelivery::rejectReasons());
        $this->actingAs($this->clerk)->get(route('deliveries.index'))->assertViewHas('reasons', ['คิวรถเต็ม', 'ลูกค้ายังไม่พร้อมรับ']);
        $this->actingAs($this->clerk)->put(route('settings.vehicles.reasons'), ['reasons' => '']);
        $this->assertSame(ProjectDelivery::REJECT_REASONS, ProjectDelivery::rejectReasons());
    }

    public function test_pm_keeps_a_draft_for_every_cabinet_that_only_pm_sees_and_sends_it_when_the_cabinets_are_checked(): void
    {
        $this->actingAs($this->pm)->post(route('projects.deliveries.store', $this->project), $this->data(['send' => '0', 'cabinet_ids' => [], 'vehicle_types' => []]))
            ->assertSessionHas('success', 'บันทึกร่างการจัดส่งแล้ว');
        $d = ProjectDelivery::firstOrFail();
        $this->assertSame(['draft', [], null, 'ร่าง', 'ทุกตู้'], [$d->status, $d->cabinet_ids, $d->sent_by, $d->stateLabel(), $d->cabinetsText()]);
        $this->assertSame('ร่างการจัดส่ง รอบที่ 1: 20/11/2569 · 09:00 น. · ทุกตู้ · - · 3 คน', $this->lastLog());
        $this->assertSame(0, $this->clerk->notifications()->count(), 'a draft is PM\'s own');
        $this->actingAs($this->clerk)->get(route('deliveries.index'))->assertSee('ไม่มีรอบที่รอจัดรถ')->assertDontSee('SO-1');
        $this->actingAs($this->pm)->get(route('projects.show', $this->project))->assertSee('ยังไม่ได้ส่งให้แผนกจัดส่ง')->assertSee('ตรวจแล้วส่งให้แผนกจัดส่ง');
        $planning = fn (User $u) => collect(app(PlanningBoard::class)->tasks($u))->firstWhere('id', 'p'.$this->project->id)['deliveries'] ?? [];
        $this->assertTrue($planning($this->pm)[0]['wait']);
        $this->assertSame([], $planning($this->clerk), 'Planning hides PM\'s drafts from the others');

        $this->actingAs($this->pm)->get(route('projects.deliveries.form', [$this->project, 'delivery' => $d->id]))
            ->assertViewHas('f', fn ($f) => $f['draft'] && $f['all'] && $f['cabinet_ids'] === [$this->cab1->id, $this->cab2->id] && $f['title'] === 'ร่างการจัดส่งรอบที่ 1');
        $this->actingAs($this->pm)->put(route('project-deliveries.update', $d), $this->data(['send' => '1', 'cabinet_ids' => [], 'vehicle_types' => []]))
            ->assertSessionHasErrors(['cabinet_ids', 'vehicle_types']);
        $this->actingAs($this->pm)->put(route('project-deliveries.update', $d), $this->data(['send' => '1']))->assertSessionHas('success', 'ส่งให้แผนกจัดส่งแล้ว');
        $d->refresh();
        $this->assertSame(['waiting', $this->pm->id, 2], [$d->status, $d->sent_by, count($d->cabinet_ids)]);
        $this->assertSame(['งานจัดส่งใหม่ · จัดรถ / คน'], $this->notices($this->clerk, 'delivery_todo'));
    }

    public function test_the_new_project_page_books_the_fat_day_and_a_draft_delivery(): void
    {
        $this->actingAs($this->pm)->get(route('projects.create'))->assertOk()->assertSee('วัน FAT')->assertSee('การจัดส่ง')->assertSee('วันส่ง')->assertSee('ขนส่งภายนอก')->assertSee('6 ล้อเครน')->assertSee('กระบะ');
        $base = ['project_no' => 'SO-9', 'project_name' => 'ใหม่', 'customer_name' => 'ลูกค้า', 'priority' => 'normal'];
        $this->actingAs($this->pm)->post(route('projects.store'), $base + ['delivery_site' => 'บางนา'])->assertSessionHasErrors(['delivery_date' => 'ใส่วันส่งก่อน']);
        $this->assertNull(Project::where('project_no', 'SO-9')->first(), 'nothing saved without the day');
        $this->actingAs($this->pm)->post(route('projects.store'), $base + ['fat_time' => '13:30'])->assertSessionHasErrors(['fat_date' => 'ใส่วัน FAT ก่อน']);

        $this->actingAs($this->pm)->post(route('projects.store'), $base + ['fat_date' => '2026-12-01', 'fat_end_date' => '2026-12-02', 'fat_time' => '13:30', 'fat_status' => 'scheduled', 'fat_note' => 'ลูกค้า 3 คน',
            'delivery_method' => 'company', 'delivery_date' => '2026-12-10', 'delivery_end_date' => '2026-12-11', 'delivery_time' => '08:30', 'delivery_vehicle_types' => ['6 ล้อเครน', 'กระบะ'], 'delivery_crew_size' => '4',
            'delivery_carrier' => 'ไม่ใช้', 'delivery_site' => 'บางนา ประตู 2', 'delivery_contact_name' => 'คุณวิทยา', 'delivery_contact_phone' => '0812345678', 'delivery_note' => 'ต้องใช้เครน'])->assertSessionHasNoErrors();
        $p = Project::where('project_no', 'SO-9')->firstOrFail();
        $fat = $p->fats()->firstOrFail();
        $this->assertSame([1, '2026-12-01', '2026-12-02', '13:30', null, 'scheduled', 'ลูกค้า 3 คน'],
            [$fat->round, $fat->fat_date->format('Y-m-d'), $fat->fat_end_date->format('Y-m-d'), $fat->fat_time, $fat->cabinet_ids, $fat->status, $fat->note]);
        $d = $p->deliveries()->firstOrFail();
        $this->assertSame(['draft', 1, '10–11/12/2569 · 08:30 น.', [], 'company', ['6 ล้อเครน', 'กระบะ'], 4, null, 'บางนา ประตู 2', 'คุณวิทยา', '0812345678', 'ต้องใช้เครน'],
            [$d->status, $d->round, $d->when(), $d->cabinet_ids, $d->method, $d->vehicle_types, $d->crew_size,
                $d->carrier, $d->site, $d->contact_name, $d->contact_phone, $d->note]);
        $this->assertSame(0, $this->clerk->notifications()->count());
        $cab = Cabinet::forceCreate(['project_id' => $p->id, 'mo_no' => 'MO-9', 'cabinet_name' => 'A', 'quantity' => 1, 'status' => 'not_started', 'progress' => 0]);
        $this->actingAs($this->pm)->get(route('projects.deliveries.form', [$p, 'delivery' => $d->id]))
            ->assertViewHas('f', fn ($f) => $f['draft'] && $f['site'] === 'บางนา ประตู 2' && $f['crew_size'] === '4' && $f['cabinet_ids'] === [$cab->id]);

        // an outside carrier: no kinds of vehicle, its carrier and crew size kept
        $this->actingAs($this->pm)->post(route('projects.store'), ['project_no' => 'SO-11'] + $base + ['delivery_method' => 'external', 'delivery_date' => '2026-12-10',
            'delivery_vehicle_types' => ['6 ล้อเครน'], 'delivery_carrier' => 'ไทยขนส่ง', 'delivery_crew_size' => '2'])->assertSessionHasNoErrors();
        $d = Project::where('project_no', 'SO-11')->firstOrFail()->deliveries()->firstOrFail();
        $this->assertSame(['external', null, 'ไทยขนส่ง', 2, 'draft'], [$d->method, $d->vehicle_types, $d->carrier, $d->crew_size, $d->status]);

        $this->actingAs($this->pm)->post(route('projects.store'), ['project_no' => 'SO-10'] + $base)->assertSessionHasNoErrors();
        $p = Project::where('project_no', 'SO-10')->firstOrFail();
        $this->assertSame([0, 0], [$p->fats()->count(), $p->deliveries()->count()]);
    }
}
