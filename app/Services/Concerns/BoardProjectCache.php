<?php

namespace App\Services\Concerns;

use App\Models\Project;
use App\Models\ProjectDelivery;
use App\Models\User;
use App\Services\DeliveryFlow;
use App\Services\DepartmentDashboard;
use App\Support\ProjectCopies;
use Carbon\Carbon;

/**
 * PlanningBoard: the board without items (what the page loads and polls) put together from each project's copy kept per
 * user (App\Support\ProjectCopies), so a change to one project rebuilds that one project, not the hundred around it
 * (2026-12: building the whole board took 3-4 s on the shared host, and every open tab rebuilt it after each tick anywhere).
 */
trait BoardProjectCache
{
    /** build() without items: each project from its kept copy, the changed / missing ones built (only those) and kept. */
    private function cachedTasks(User $user, Carbon $today, int|string|null $board): array
    {
        $copies = app(ProjectCopies::class)->remember('planning:'.$user->id.':'.($board ?? 'main'), $this->visibleProjectIds($user, $board), $today->toDateString(),
            fn (array $missing) => collect($this->tasks($user, $missing, $today, $board, false))->keyBy(fn ($t) => (int) substr($t['id'], 1))->all());
        ksort($copies);

        return array_values($copies);
    }

    /**
     * The projects tasks() would send this user (same three rules: dispatched work of the departments in view, PMO's open
     * projects without any yet / the ones they are in charge of, แผนกจัดส่ง's rounds) - ids only, no building.
     *
     * @return list<int>
     */
    private function visibleProjectIds(User $user, int|string|null $board): array
    {
        $scope = DepartmentDashboard::scopeFor($user);
        $onBoard = fn ($q) => $q->when($board !== 'any', fn ($q) => $board === null ? $q->whereNull('board_id') : $q->where('board_id', $board));

        $active = $scope === [] ? collect() : Project::query()
            ->whereHas('cabinets.tasks.subtasks', fn ($s) => $s->whereNotNull('department_id')->whereIn('assignment_status', self::ACTIVE)
                ->when($scope !== null, fn ($q) => $q->whereIn('department_id', $scope)))
            ->tap($onBoard)->pluck('id');
        $builder = $user->canDispatchWork();
        $empty = Project::query()->whereNotIn('status', Project::LOCKED_STATUSES)->whereNotIn('id', $active)
            ->when(! $builder, fn ($q) => $q->whereHas('assignees', fn ($a) => $a->whereKey($user->id)))
            ->tap($onBoard)->pluck('id');
        $ship = $builder || ! DeliveryFlow::canDeliver($user) ? collect() : Project::query()
            ->whereNotIn('status', Project::LOCKED_STATUSES)->whereNotIn('id', $active->merge($empty))
            ->whereHas('deliveries', fn ($d) => $d->where('status', '!=', ProjectDelivery::DRAFT)->where('pm_run', false))
            ->tap($onBoard)->pluck('id');

        return $active->merge($empty)->merge($ship)->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
    }
}
