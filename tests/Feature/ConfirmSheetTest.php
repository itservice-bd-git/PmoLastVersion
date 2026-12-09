<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** "Are you sure?" is the app's own sheet (components/confirm-sheet, 2026-12-04), never the browser's confirm(). */
class ConfirmSheetTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_page_or_script_asks_through_the_browser(): void
    {
        $found = collect(File::allFiles(resource_path('views')))->merge(File::allFiles(resource_path('js')))
            ->filter(fn ($f) => preg_match('/(?<![\w.])(window\.)?confirm\(/', $f->getContents()))
            ->map(fn ($f) => $f->getRelativePathname())->values()->all();

        $this->assertSame([], $found, 'use data-confirm or window.pmoConfirm()');
    }

    public function test_the_sheet_is_on_every_page_and_deleting_a_project_asks_for_its_number(): void
    {
        $admin = User::forceCreate(['name' => 'A', 'email' => 'a@x', 'password' => 'secret-pass', 'role' => 'admin', 'is_active' => true]);
        $project = Project::forceCreate(['project_no' => 'SO-77', 'project_name' => 'ตู้', 'customer_name' => 'ลูกค้า', 'status' => 'in_progress', 'priority' => 'normal']);

        $this->actingAs($admin)->get(route('projects.show', $project))->assertOk()
            ->assertSee('x-on:pmo-confirm.window', false)
            ->assertSee('data-confirm="ลบโครงการ SO-77?"', false)
            ->assertSee('data-confirm-ok="ลบโครงการ" data-confirm-type="SO-77"', false)
            ->assertDontSee('onsubmit="return confirm', false);
    }

    public function test_the_saved_message_is_a_capsule_under_the_top_bar(): void
    {
        $admin = User::forceCreate(['name' => 'A', 'email' => 'a@x', 'password' => 'secret-pass', 'role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin)->withSession(['success' => 'บันทึกวันส่งมอบแล้ว'])->get(route('dashboard'))->assertOk()
            ->assertSeeInOrder(['id="app-toast-container"', 'app-toast-success', 'role="status"', 'บันทึกวันส่งมอบแล้ว'], false);
        $this->withSession(['error' => 'บันทึกไม่สำเร็จ'])->get(route('dashboard'))
            ->assertSeeInOrder(['app-toast-error', 'role="alert"', 'บันทึกไม่สำเร็จ'], false);
    }
}
