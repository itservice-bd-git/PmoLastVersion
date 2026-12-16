<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Project;
use App\Models\User;
use App\Services\PlanningBoard;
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

    public function test_an_entry_outlives_the_polls_two_minute_clock_and_runs_out_after_its_ttl(): void
    {
        $user = User::forceCreate(['name' => 'PM', 'email' => 'sc-ttl', 'password' => 'secret-pass', 'role' => 'project_manager', 'is_active' => true]);
        $builds = 0;
        $build = function () use (&$builds) {
            return ++$builds;
        };

        $this->travelTo(today()->setTime(10, 1, 59));   // a second before the poll's even-minute clock moves
        $this->assertSame(1, StampedCache::remember('t', $user, ['a'], $build));
        $this->travel(PlanningBoard::STAMP_MAX_AGE * 2)->seconds();
        $this->assertSame(1, StampedCache::remember('t', $user, ['a'], $build), 'nothing changed: still kept past the 2-minute clock');

        $this->travel(StampedCache::TTL)->seconds();
        $this->assertSame(2, StampedCache::remember('t', $user, ['a'], $build), 'the safety net: built again once the entry runs out');
    }

    public function test_the_planning_poll_still_rebuilds_every_two_minutes(): void
    {
        $user = User::forceCreate(['name' => 'PM', 'email' => 'sc-poll', 'password' => 'secret-pass', 'role' => 'project_manager', 'is_active' => true]);
        $board = app(PlanningBoard::class);

        $this->travelTo(today()->setTime(10, 0, 0));
        $stamp = $board->stamp($user, null);
        $this->assertSame($stamp, $board->stamp($user, null));
        $this->travel(PlanningBoard::STAMP_MAX_AGE)->seconds();
        $this->assertNotSame($stamp, $board->stamp($user, null));
    }

    public function test_a_copy_for_everyone_is_built_once_for_all_who_ask_the_same(): void
    {
        $a = User::forceCreate(['name' => 'A', 'email' => 'sc-all-a', 'password' => 'secret-pass', 'role' => 'project_manager', 'is_active' => true]);
        $b = User::forceCreate(['name' => 'B', 'email' => 'sc-all-b', 'password' => 'secret-pass', 'role' => 'admin', 'is_active' => true]);
        $builds = 0;
        $build = function () use (&$builds) {
            return ++$builds;
        };

        $this->assertSame(1, StampedCache::remember('t', $a, ['x'], $build, forEveryone: true));
        $this->assertSame(1, StampedCache::remember('t', $b, ['x'], $build, forEveryone: true), 'someone else asking the same: the one copy');
        $this->assertSame(2, StampedCache::remember('t', $b, ['y'], $build, forEveryone: true), 'asked for something else: its own copy');
        $this->assertSame(3, StampedCache::remember('t', $b, ['x'], $build), 'a personal copy stays apart from the shared one');

        Project::forceCreate(['project_no' => 'SO-ALL', 'project_name' => 'X', 'customer_name' => 'C', 'status' => 'in_progress', 'priority' => 'normal']);
        $this->assertSame(4, StampedCache::remember('t', $a, ['x'], $build, forEveryone: true), 'a change: built again, once');
        $this->assertSame(4, StampedCache::remember('t', $b, ['x'], $build, forEveryone: true));
    }

    public function test_the_shared_project_summary_never_shows_a_department_member_more_than_their_departments(): void
    {
        $mine = Department::create(['name' => 'Mine', 'code' => 'MIN', 'is_active' => true]);
        $admin = User::forceCreate(['name' => 'A', 'email' => 'sc-scope-a', 'password' => 'secret-pass', 'role' => 'admin', 'is_active' => true]);
        $member = User::forceCreate(['name' => 'M', 'email' => 'sc-scope-m', 'password' => 'secret-pass', 'role' => 'member', 'department_id' => $mine->id, 'is_active' => true]);
        Project::forceCreate(['project_no' => 'SO-NOTMINE', 'project_name' => 'X', 'customer_name' => 'C', 'status' => 'in_progress', 'priority' => 'normal']);
        $url = route('reports.projects.data');

        // the admin's copy is made first; the member asks the same page right after
        $this->assertContains('SO-NOTMINE', array_column($this->actingAs($admin)->getJson($url)->assertOk()->json('departments'), 'projectNo'));
        $this->assertNotContains('SO-NOTMINE', array_column($this->actingAs($member)->getJson($url)->assertOk()->json('departments'), 'projectNo'),
            'a project with no work of their department: not on their page, not the admin\'s copy');
    }

    public function test_each_pm_keeps_their_own_count_on_a_shared_dashboard(): void
    {
        $pm1 = User::forceCreate(['name' => 'P1', 'email' => 'sc-pm1', 'password' => 'secret-pass', 'role' => 'project_manager', 'is_active' => true]);
        $pm2 = User::forceCreate(['name' => 'P2', 'email' => 'sc-pm2', 'password' => 'secret-pass', 'role' => 'project_manager', 'is_active' => true]);
        Project::forceCreate(['project_no' => 'SO-P1', 'project_name' => 'X', 'customer_name' => 'C', 'status' => 'in_progress', 'priority' => 'normal', 'project_manager_id' => $pm1->id]);

        $this->assertSame(1, $this->actingAs($pm1)->get(route('dashboard'))->assertOk()->viewData('pm')['myProjects']);
        $this->assertSame(0, $this->actingAs($pm2)->get(route('dashboard'))->assertOk()->viewData('pm')['myProjects'], 'the shared board, their own count');
    }

    public function test_a_copy_within_its_grace_is_shown_although_the_data_changed(): void
    {
        $user = User::forceCreate(['name' => 'PM', 'email' => 'sc-grace', 'password' => 'secret-pass', 'role' => 'project_manager', 'is_active' => true]);
        $builds = 0;
        $build = function () use (&$builds) {
            return ++$builds;
        };
        $this->travelTo(today()->setTime(10, 0, 0));
        $this->assertSame(1, StampedCache::remember('t', $user, ['a'], $build, grace: 60));

        Project::forceCreate(['project_no' => 'SO-G', 'project_name' => 'X', 'customer_name' => 'C', 'status' => 'in_progress', 'priority' => 'normal']);
        $this->travel(59)->seconds();
        $this->assertSame(1, StampedCache::remember('t', $user, ['a'], $build, grace: 60), 'a change within the minute: the copy still');
        $this->assertSame(2, StampedCache::remember('t', $user, ['b'], $build), 'without a grace: never older than the data');
        $this->travel(1)->seconds();
        $this->assertSame(3, StampedCache::remember('t', $user, ['a'], $build, grace: 60), 'the minute is up: built again');
        $this->travel(30)->seconds();
        $this->assertSame(3, StampedCache::remember('t', $user, ['a'], $build, grace: 60), 'nothing changed since: kept');
    }

    public function test_the_project_summary_shows_a_tick_within_a_minute(): void
    {
        $admin = User::forceCreate(['name' => 'A', 'email' => 'sc-admin', 'password' => 'secret-pass', 'role' => 'admin', 'is_active' => true]);
        $url = route('reports.projects.data');
        $first = $this->actingAs($admin)->getJson($url)->assertOk()->json('departments');

        Project::forceCreate(['project_no' => 'SO-NEW', 'project_name' => 'ใหม่', 'customer_name' => 'C', 'status' => 'in_progress', 'priority' => 'normal']);
        $this->travel(StampedCache::REPORT_GRACE)->seconds();
        $second = $this->actingAs($admin)->getJson($url)->assertOk()->json();
        $this->assertContains('SO-NEW', array_column($second['departments'], 'projectNo'), 'the change is there within the minute, not after the entry runs out');
        $this->assertNotContains('SO-NEW', array_column($first, 'projectNo'));
        $this->assertSame([], $second['newWork'], 'สรุปงานรายโครงการ has no "มีงานเข้า"');
    }
}
