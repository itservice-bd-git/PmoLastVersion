<?php

namespace Tests\Feature;

use App\Models\Cabinet;
use App\Models\CabinetTask;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/** The UI review of 2026-12-02 (UI UX Pro Max): Thai words, one meaning per colour, a finished Task folded, cards on a tablet. */
class UiConsistencyTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::forceCreate(['name' => 'A', 'email' => 'ui-admin', 'password' => 'secret-pass', 'role' => 'admin', 'is_active' => true]);
        $this->project = Project::forceCreate(['project_no' => 'SO-UI', 'project_name' => 'ตู้ MDB', 'customer_name' => 'ลูกค้า ก', 'status' => 'in_progress', 'priority' => 'normal', 'due_date' => today()->addDays(10)]);
    }

    public function test_statuses_and_roles_are_in_thai(): void
    {
        $this->assertStringContainsString('กำลังดำเนินการ', Blade::render('<x-project-status status="in_progress" />'));
        $this->assertStringNotContainsString('In Progress', Blade::render('<x-project-status status="in_progress" />'));
        $this->assertSame(['ผู้ดูแลระบบ', 'สมาชิก'], [User::roleLabels()['admin'], User::roleLabels()['member']]);
    }

    public function test_a_bar_at_100_is_green_and_one_on_its_way_is_not(): void
    {
        $this->assertStringContainsString('is-done', Blade::render('<x-progress-bar :value="100" />'));
        $this->assertStringNotContainsString('is-done', Blade::render('<x-progress-bar :value="60" />'));
    }

    public function test_a_finished_task_starts_folded_on_the_cabinet_page(): void
    {
        $cabinet = Cabinet::forceCreate(['project_id' => $this->project->id, 'mo_no' => 'MO-UI', 'cabinet_name' => 'A', 'quantity' => 1, 'status' => 'in_progress', 'progress' => 50]);
        $done = CabinetTask::forceCreate(['cabinet_id' => $cabinet->id, 'name' => 'งานที่เสร็จแล้ว', 'status' => 'completed', 'progress' => 100, 'sequence' => 1]);
        $going = CabinetTask::forceCreate(['cabinet_id' => $cabinet->id, 'name' => 'งานที่ยังทำอยู่', 'status' => 'in_progress', 'progress' => 40, 'sequence' => 2]);

        $html = $this->actingAs($this->admin)->get(route('cabinets.show', $cabinet))->assertOk()->getContent();
        $after = fn (CabinetTask $task) => substr($html, strpos($html, 'id="task-card-'.$task->id.'"'), 400);
        $this->assertDoesNotMatchRegularExpression('/<details\s+open/', $after($done), 'all done: folded');
        $this->assertMatchesRegularExpression('/<details\s+open/', $after($going), 'still going: open');
    }

    public function test_the_cabinet_page_heads_with_its_name_and_keeps_delete_in_the_menu(): void
    {
        $cabinet = Cabinet::forceCreate(['project_id' => $this->project->id, 'mo_no' => 'MO-HEAD', 'cabinet_name' => 'MDB-01 อาคาร A', 'quantity' => 1, 'status' => 'in_progress', 'progress' => 50]);
        $html = $this->actingAs($this->admin)->get(route('cabinets.show', $cabinet))->assertOk()
            ->assertSee('<h1 class="break-words text-xl font-semibold text-ae-navy">MDB-01 อาคาร A</h1>', false)
            ->assertSeeInOrder(['MDB-01 อาคาร A', 'MO-HEAD', 'แก้ไขตู้', 'aria-label="เมนูเพิ่มเติม"', 'ลบตู้'], false)
            ->getContent();
        $this->assertStringNotContainsString('btn btn-danger-outline btn-sm text-red-600">ลบ<', $html);
    }

    public function test_a_person_is_deleted_from_their_own_page_not_from_every_row_of_the_list(): void
    {
        $person = User::forceCreate(['name' => 'พนักงานทดลอง', 'email' => 'ui-temp', 'password' => 'secret-pass', 'role' => 'member', 'is_active' => true]);
        $this->actingAs($this->admin)->get(route('settings.users.index'))->assertOk()
            ->assertDontSee('action="'.route('settings.users.destroy', $person).'"', false)->assertSee(route('settings.users.edit', $person), false);
        $this->actingAs($this->admin)->get(route('settings.users.edit', $person))->assertOk()
            ->assertSee('action="'.route('settings.users.destroy', $person).'"', false)->assertSee('ลบผู้ใช้งานนี้');
        $this->actingAs($this->admin)->get(route('settings.users.edit', $this->admin))->assertOk()
            ->assertDontSee('ลบผู้ใช้งานนี้');   // never one's own account

        $this->actingAs($this->admin)->delete(route('settings.users.destroy', $person))->assertRedirect(route('settings.users.index'));
        $this->assertNull(User::find($person->id));
    }

    public function test_a_project_made_in_full_past_its_day_waits_to_be_closed_in_grey_not_red(): void
    {
        $made = Project::forceCreate(['project_no' => 'SO-MADE', 'project_name' => 'ตู้ครบ', 'customer_name' => 'ข', 'status' => 'in_progress', 'priority' => 'normal', 'due_date' => today()->subDays(5)]);
        Cabinet::forceCreate(['project_id' => $made->id, 'mo_no' => 'MO-M', 'cabinet_name' => 'A', 'quantity' => 1, 'status' => 'completed', 'progress' => 100]);
        $late = Project::forceCreate(['project_no' => 'SO-LATE', 'project_name' => 'ยังผลิต', 'customer_name' => 'ค', 'status' => 'in_progress', 'priority' => 'normal', 'due_date' => today()->subDays(3)]);
        Cabinet::forceCreate(['project_id' => $late->id, 'mo_no' => 'MO-L', 'cabinet_name' => 'B', 'quantity' => 1, 'status' => 'in_progress', 'progress' => 40]);

        $this->actingAs($this->admin)->get(route('projects.index'))->assertOk()
            ->assertSee('ผลิตครบ · รอปิดโครงการ')->assertDontSee('เลยกำหนด 5 วัน')->assertSee('เลยกำหนด 3 วัน');
    }

    public function test_the_project_head_says_no_pace_with_following_top_right(): void
    {
        $this->project->forceFill(['start_date' => today()->subDays(90), 'due_date' => today()->addDays(10)])->save();
        Cabinet::forceCreate(['project_id' => $this->project->id, 'mo_no' => 'MO-P', 'cabinet_name' => 'A', 'quantity' => 1, 'status' => 'in_progress', 'progress' => 20]);
        $this->project->followers()->attach($this->admin->id);

        $html = $this->actingAs($this->admin)->get(route('projects.show', $this->project))->assertOk()
            ->assertDontSee('ความเสี่ยง : ')->assertDontSee('ช้ากว่าเวลา')->assertDontSee('ทันตามเวลา')   // no pace against the time used
            ->assertDontSee('ประเภทงาน : ')                                             // job type: in the info card only
            ->assertSee('title="ผู้ติดตาม: A · กดเพื่อเลิกติดตาม"', false)->assertSee('1 คน')
            ->getContent();
        $head = substr($html, strpos($html, 'aria-label="หัวโครงการ"'), strpos($html, 'role="tablist"') - strpos($html, 'aria-label="หัวโครงการ"'));
        $this->assertStringNotContainsString('แก้ Checklist ทั้งโครงการ', $head, 'kept by the cabinet table only');
        $this->assertStringContainsString('แก้ Checklist ทั้งโครงการ', $html);
        $this->assertStringContainsString("r.progress >= 100 ? 'bg-emerald-600' : 'bg-blue-600'", $html, 'a cabinet on its way is blue');
    }

    public function test_nothing_to_follow_up_is_one_green_word(): void
    {
        $this->project->forceFill(['due_date' => today()->addDays(60)])->save();
        $this->actingAs($this->admin)->get(route('projects.show', $this->project))->assertOk()
            ->assertSee('ไม่มีเรื่องค้าง')->assertDontSee('ไม่มี: ');
    }

    public function test_the_menu_puts_the_overviews_first_and_leaves_the_trash_to_settings(): void
    {
        $html = $this->actingAs($this->admin)->get(route('projects.index'))->assertOk()->getContent();
        $menu = substr($html, strpos($html, '<nav class="sidebar-scroll flex-1 overflow-y-auto py-3">'), 12000);
        $this->assertMatchesRegularExpression('/ภาพรวม.*แดชบอร์ด.*สรุปงานรายโครงการ.*สรุปงานรายแผนก.*งานของฉัน.*ข้อมูล.*ระบบ.*ตั้งค่า/s', $menu);
        $this->assertStringNotContainsString('href="'.route('trash.index').'"', $menu);
        $this->actingAs($this->admin)->get(route('reports.today'))->assertOk()->assertSee('สรุปงานรายแผนก');
    }

    public function test_the_settings_menu_says_what_the_alike_names_do(): void
    {
        $this->actingAs($this->admin)->get(route('settings.rules.edit'))->assertOk()
            ->assertSeeInOrder(['กฎสถานะ', 'ตั้งสถานะบน Planning เองเมื่อติ๊กถึงเงื่อนไข', 'กฎการทำงาน', 'เมื่อไหร่งานเสร็จ / ปิดโครงการได้'])
            ->assertSeeInOrder(['บอร์ด Planning', 'บอร์ด', 'แท็ก'])
            ->assertSeeInOrder(['งานจัดส่ง', 'รถขนส่ง', 'อื่น ๆ', 'ถังขยะ']);
    }

    public function test_the_cabinet_page_comments_are_headed_in_thai_and_edit_is_a_pencil(): void
    {
        $cabinet = Cabinet::forceCreate(['project_id' => $this->project->id, 'mo_no' => 'MO-PEN', 'cabinet_name' => 'A', 'quantity' => 1, 'status' => 'in_progress', 'progress' => 0]);
        $task = \App\Models\CabinetTask::forceCreate(['cabinet_id' => $cabinet->id, 'name' => 'ประกอบ', 'status' => 'in_progress', 'progress' => 0, 'sequence' => 1]);
        $html = $this->actingAs($this->admin)->get(route('cabinets.show', $cabinet))->assertOk()
            ->assertSee('aria-label="แก้ไข Task ประกอบ"', false)->assertDontSee('hover:underline shrink-0">แก้ไข</button>', false)
            ->getContent();
        $this->assertStringNotContainsString('>Comment<', $html);
        $this->assertStringContainsString('ความคิดเห็น', $html);
    }

    public function test_the_cabinet_list_has_cards_below_lg_and_filters_at_once(): void
    {
        Cabinet::forceCreate(['project_id' => $this->project->id, 'mo_no' => 'MO-CARD', 'cabinet_name' => 'MDB-01', 'quantity' => 1, 'status' => 'in_progress', 'progress' => 60, 'due_date' => today()->addDays(5)]);
        $this->actingAs($this->admin)->get(route('cabinets.index'))->assertOk()
            ->assertSee('class="grid gap-3 sm:grid-cols-2 lg:hidden"', false)
            ->assertSeeInOrder(['lg:hidden', 'MO-CARD', 'MDB-01', 'SO-UI', '60%', 'เหลือ 5 วัน'], false)
            ->assertSee('onchange="this.form.requestSubmit()"', false)->assertSee('1 ตู้');
    }

    public function test_the_project_form_is_in_headed_groups(): void
    {
        $this->actingAs($this->admin)->get(route('projects.create'))->assertOk()
            ->assertSeeInOrder(['ข้อมูลโครงการ', 'name="project_no"', 'ทีมและบอร์ด', 'project_manager_id', 'กำหนดการและสถานะ', 'name="priority"', 'สัญญาและการเงิน', 'name="payment_terms"', 'name="warranty"'], false);
    }

    public function test_the_per_project_table_names_its_two_counts_under_one_heading_each(): void
    {
        $this->actingAs($this->admin)->get(route('reports.projects'))->assertOk()
            ->assertSeeInOrder(['scope="colgroup"', 'งานเข้า', 'scope="colgroup"', 'เสร็จ', 'รอรับ', 'กำลังทำ', '>งาน</th>', '>ตู้</th>', '>งาน</th>', '>ตู้</th>'], false);
    }

    public function test_the_project_list_has_a_card_per_project_for_a_tablet(): void
    {
        $this->actingAs($this->admin)->get(route('projects.index'))->assertOk()
            ->assertSee('class="grid gap-3 p-3 sm:grid-cols-2 lg:hidden"', false)
            ->assertSee('class="hidden overflow-x-auto lg:block', false)
            ->assertSeeInOrder(['lg:hidden', 'SO-UI', 'ตู้ MDB', 'ลูกค้า ก', 'กำลังดำเนินการ', 'เหลือ 10 วัน']);
    }
}
