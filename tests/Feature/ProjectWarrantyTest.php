<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** การรับประกัน: its conditions / details typed in the project form (new and edit), shown on the project page. */
class ProjectWarrantyTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_form_takes_the_warranty_and_the_project_page_shows_it(): void
    {
        $admin = User::forceCreate(['name' => 'A', 'email' => 'a@x', 'password' => 'secret-pass', 'role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->get(route('projects.create'))->assertOk()->assertSee('name="warranty"', false)->assertSee('การรับประกัน');

        $text = "รับประกัน 1 ปีนับจากวันส่งมอบ\nไม่ครอบคลุมความเสียหายจากการใช้งานผิดวิธี";
        $this->post(route('projects.store'), ['project_no' => 'SO-W', 'project_name' => 'ตู้ MDB', 'customer_name' => 'ลูกค้า', 'status' => 'in_progress', 'priority' => 'normal', 'warranty' => $text])
            ->assertSessionHasNoErrors();
        $project = Project::where('project_no', 'SO-W')->firstOrFail();
        $this->assertSame($text, $project->warranty);

        $this->get(route('projects.show', $project))->assertOk()->assertSee('การรับประกัน')->assertSee('รับประกัน 1 ปีนับจากวันส่งมอบ');

        $this->get(route('projects.edit', $project))->assertOk()->assertSee('ไม่ครอบคลุมความเสียหายจากการใช้งานผิดวิธี');
        $this->put(route('projects.update', $project), ['warranty' => ''] + $project->only(['project_no', 'project_name', 'customer_name', 'status', 'priority']));
        $this->assertNull($project->fresh()->warranty);
    }
}
