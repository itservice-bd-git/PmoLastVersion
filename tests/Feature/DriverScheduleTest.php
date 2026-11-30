<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Department;
use App\Models\Project;
use App\Models\ProjectDelivery;
use App\Models\ProjectDeliveryVehicle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** ตารางงานคนขับ (DriverScheduleController): a page of the app with its own menu, for who has page.driver_schedule - the month's
 * rounds that have vehicles on them. */
class DriverScheduleTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 18)->setTime(9, 0));   // Wednesday 18 November 2569
        $pm = User::forceCreate(['name' => 'PM', 'email' => 'pm-ds', 'password' => 'secret-pass', 'role' => 'project_manager', 'is_active' => true]);
        $this->admin = User::forceCreate(['name' => 'Admin', 'email' => 'admin-ds', 'password' => 'secret-pass', 'role' => 'admin', 'is_active' => true]);
        $this->project = Project::forceCreate(['project_no' => 'SO-D', 'project_name' => 'ตู้ไฟโรงงาน', 'customer_name' => 'C', 'status' => 'in_progress', 'priority' => 'normal',
            'start_date' => '2026-10-01', 'due_date' => '2026-12-20', 'project_manager_id' => $pm->id]);
    }

    private function round(int $n, string $status, string $day, ?string $until = null, array $driver = []): ProjectDelivery
    {
        $d = ProjectDelivery::forceCreate(['project_id' => $this->project->id, 'round' => $n, 'delivery_date' => $day, 'delivery_end_date' => $until, 'delivery_time' => '08:30',
            'status' => $status, 'method' => ProjectDelivery::COMPANY, 'site' => 'นิคมอมตะ', 'contact_name' => 'คุณเอ', 'contact_phone' => '081-234-5678', 'cabinet_ids' => []]);
        if ($driver) {
            ProjectDeliveryVehicle::forceCreate(['project_delivery_id' => $d->id, 'label' => '6 ล้อ', 'driver_name' => $driver[0], 'crew' => array_slice($driver, 1), 'sequence' => 0]);
        }

        return $d;
    }

    public function test_the_drivers_see_only_the_rounds_with_vehicles_on_them_by_day(): void
    {
        $booked = $this->round(1, ProjectDelivery::SCHEDULED, '2026-11-20', '2026-11-21', ['สมชาย', 'วิชัย']);   // Friday and Saturday
        $gone = $this->round(2, ProjectDelivery::DEPARTED, '2026-11-18', null, ['อนันต์']);
        $there = $this->round(3, ProjectDelivery::DELIVERED, '2026-11-10', null, ['สมชาย']);
        $this->round(4, ProjectDelivery::WAITING, '2026-11-19');                   // no vehicle yet: not here
        $this->round(5, ProjectDelivery::DRAFT, '2026-11-19');                     // PM's draft: not here
        $this->round(6, ProjectDelivery::REJECTED, '2026-11-19');                  // refused: not here
        $put = $this->round(7, ProjectDelivery::SCHEDULED, '2026-11-19', null, ['สมชาย']);
        $put->forceFill(['date_pending_at' => now()])->save();                     // put off: not here

        $this->get(route('driver.schedule'))->assertRedirect(route('login'));   // a page of the app: logged in
        $page = $this->actingAs($this->admin)->get(route('driver.schedule'))->assertOk()->assertViewIs('driver.schedule')
            ->assertSee('ตารางงานคนขับ')->assertSee('พฤศจิกายน 2569')->assertSee('app-sidebar', false);

        $this->assertEqualsCanonicalizing([$booked->id, $gone->id, $there->id], array_keys($page->viewData('jobs')));
        $on = fn (string $date) => collect($page->viewData('days'))->firstWhere('date', $date)['jobs'];
        $this->assertSame([[$booked->id], [$booked->id], [$gone->id], [$there->id], []], [$on('2026-11-20'), $on('2026-11-21'), $on('2026-11-18'), $on('2026-11-10'), $on('2026-11-19')],
            'a round over two days is on both');
        $this->assertSame('2026-10-26', $page->viewData('days')[0]['date'], 'whole weeks: from Monday 26 October');
        $this->assertSame('2026-11-18', $page->viewData('open'), 'it opens on today');
        $this->assertSame(['วิชัย', 'สมชาย', 'อนันต์'], $page->viewData('people'));
        $job = $page->viewData('jobs')[$booked->id];
        $this->assertSame(['08:30 น.', 'นิคมอมตะ', '0812345678', [['name' => '6 ล้อ', 'driver' => 'สมชาย', 'crew' => ['วิชัย']]]], [$job['time'], $job['site'], $job['phone'], $job['vehicles']]);

        // another month, and a name to start on
        $next = $this->actingAs($this->admin)->get(route('driver.schedule', ['m' => '2026-12', 'driver' => 'สมชาย']))->assertOk();
        $this->assertSame(['ธันวาคม 2569', [], 'สมชาย'], [$next->viewData('title'), $next->viewData('jobs'), $next->viewData('driver')]);
    }

    public function test_who_may_open_it_and_a_driver_opens_on_their_own_work(): void
    {
        $this->round(1, ProjectDelivery::SCHEDULED, '2026-11-20', null, ['สมชาย']);
        $drivers = Department::create(['name' => 'คนขับรถ', 'code' => 'DRV', 'is_active' => true]);
        $ship = Department::create(['name' => 'จัดส่ง', 'code' => 'SHP', 'is_active' => true]);
        $other = Department::create(['name' => 'Busbar', 'code' => 'BB', 'is_active' => true]);
        $user = fn (string $name, Department $d) => User::forceCreate(['name' => $name, 'email' => $name.'-ds', 'password' => 'secret-pass', 'role' => 'member', 'department_id' => $d->id, 'is_active' => true]);
        $driver = $user('สมชาย', $drivers);
        $clerk = $user('clerk', $ship);
        $worker = $user('worker', $other);
        // Settings > สิทธิ์การใช้งาน: the drivers' department ticked; จัดส่ง runs the deliveries (and so has it); Busbar neither
        AppSetting::put('department_permissions', [(string) $drivers->id => ['page.driver_schedule' => true], (string) $ship->id => ['edit.delivery' => true]]);

        $this->actingAs($driver)->get(route('driver.schedule'))->assertOk()->assertViewHas('driver', 'สมชาย');   // their own work first
        $this->actingAs($driver)->get(route('dashboard'))->assertSee(route('driver.schedule'), false);            // in the menu
        $this->actingAs($clerk)->get(route('driver.schedule'))->assertOk();
        $this->actingAs($worker)->get(route('driver.schedule'))->assertForbidden();
        $this->actingAs($worker)->get(route('dashboard'))->assertDontSee(route('driver.schedule'), false);
    }
}
