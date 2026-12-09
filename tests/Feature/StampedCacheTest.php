<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use App\Support\StampedCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StampedCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_heavy_build_is_kept_while_nothing_changed_and_built_again_once_something_did(): void
    {
        $user = User::forceCreate(['name' => 'PM', 'email' => 'sc-pm', 'password' => 'secret-pass', 'role' => 'project_manager', 'is_active' => true]);
        $builds = 0;
        $build = function () use (&$builds) {
            return ++$builds;
        };

        $this->assertSame(1, StampedCache::remember('t', $user, ['a'], $build));
        $this->assertSame(1, StampedCache::remember('t', $user, ['a'], $build), 'nothing changed: kept');
        $this->assertSame(2, StampedCache::remember('t', $user, ['b'], $build), 'asked for something else: its own entry');

        Project::forceCreate(['project_no' => 'SO-SC', 'project_name' => 'X', 'customer_name' => 'C', 'status' => 'in_progress', 'priority' => 'normal']);
        $this->assertSame(3, StampedCache::remember('t', $user, ['a'], $build), 'a project saved: built again');
        $this->assertSame(3, StampedCache::remember('t', $user, ['a'], $build));

        $other = User::forceCreate(['name' => 'B', 'email' => 'sc-b', 'password' => 'secret-pass', 'role' => 'project_manager', 'is_active' => true]);
        $this->assertSame(4, StampedCache::remember('t', $other, ['a'], $build), 'never someone else\'s');
    }

    public function test_the_project_summary_shows_a_tick_on_the_next_poll(): void
    {
        $admin = User::forceCreate(['name' => 'A', 'email' => 'sc-admin', 'password' => 'secret-pass', 'role' => 'admin', 'is_active' => true]);
        $url = route('reports.projects.data');
        $first = $this->actingAs($admin)->getJson($url)->assertOk()->json('departments');

        Project::forceCreate(['project_no' => 'SO-NEW', 'project_name' => 'ใหม่', 'customer_name' => 'C', 'status' => 'in_progress', 'priority' => 'normal']);
        $second = $this->actingAs($admin)->getJson($url)->assertOk()->json();
        $this->assertContains('SO-NEW', array_column($second['departments'], 'projectNo'), 'the change is there at once, not after the entry runs out');
        $this->assertNotContains('SO-NEW', array_column($first, 'projectNo'));
        $this->assertSame([], $second['newWork'], 'สรุปงานรายโครงการ has no "มีงานเข้า"');
    }
}
