<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** The project page's ความคิดเห็น tab counts the comments others wrote since this person last opened it (CommentReads). */
class ProjectCommentReadsTest extends TestCase
{
    use RefreshDatabase;

    private function badge($response): int
    {
        preg_match('/x-data="\{ unread: (\d+) \}"/', $response->getContent(), $m);

        return (int) ($m[1] ?? -1);
    }

    public function test_the_tab_counts_others_new_comments_until_it_is_opened(): void
    {
        Carbon::setTestNow('2026-12-10 09:00');
        $a = User::forceCreate(['name' => 'A', 'email' => 'a@x', 'password' => 'secret-pass', 'role' => 'admin', 'is_active' => true]);
        $b = User::forceCreate(['name' => 'B', 'email' => 'b@x', 'password' => 'secret-pass', 'role' => 'admin', 'is_active' => true]);
        $project = Project::forceCreate(['project_no' => 'SO-C', 'project_name' => 'ตู้', 'customer_name' => 'ลูกค้า', 'status' => 'in_progress', 'priority' => 'normal']);

        $this->assertSame(0, $this->badge($this->actingAs($b)->get(route('projects.show', $project))->assertOk()));

        $this->actingAs($a)->post(route('projects.notes.store', $project), ['note' => 'ลูกค้าขอเลื่อนส่ง'])->assertSessionHasNoErrors();
        $this->actingAs($a)->post(route('projects.notes.store', $project), ['note' => 'แนบ PO แล้ว'])->assertSessionHasNoErrors();

        $this->assertSame(0, $this->badge($this->actingAs($a)->get(route('projects.show', $project))), 'one\'s own comments are not new');
        $this->assertSame(2, $this->badge($this->actingAs($b)->get(route('projects.show', $project))));

        // opening the tab reads them
        $this->actingAs($b)->post(route('projects.comments.seen', $project))->assertNoContent();
        $this->assertSame(0, $this->badge($this->actingAs($b)->get(route('projects.show', $project))));

        // a newer one counts again; landing on the tab from a link reads it straight away
        Carbon::setTestNow('2026-12-10 10:00');
        $this->actingAs($a)->post(route('projects.notes.store', $project), ['note' => 'นัดใหม่ 15 ธ.ค.']);
        $this->assertSame(1, $this->badge($this->actingAs($b)->get(route('projects.show', $project))));
        $this->assertSame(0, $this->badge($this->actingAs($b)->get(route('projects.show', [$project, 'tab' => 'comment']))));
        $this->assertSame(0, $this->badge($this->actingAs($b)->get(route('projects.show', $project))));
    }
}
