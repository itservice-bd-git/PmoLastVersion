<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;

/**
 * People following a project for its news (project_followers): the people of its ทีม, chosen on the project form, and
 * anyone who can see it and pressed "ติดตามโครงการ". They hear what its people in charge hear (NotificationService::watchers): work
 * accepted / started / done / sent back, comments, the whole project done, and the project being made. Following gives no
 * sight of a project: a follower who cannot see it hears nothing of it.
 */
class ProjectFollowers
{
    public const SALES = 'sales';

    public const SELF = 'self';

    public function __construct(private NotificationService $notifications) {}

    /**
     * These people follow it as its sales (the ones left out, if they followed only as its sales, stop). Newly added
     * people hear it. (setTeam gives it the team's people.)
     *
     * @param  list<int>  $userIds
     */
    public function setSales(Project $project, array $userIds, User $actor): void
    {
        $people = User::whereIn('id', $userIds)->where('is_active', true)->orderBy('name')->get();
        $current = $project->followers()->get();
        $project->followers()->detach($current->where('pivot.source', self::SALES)->pluck('id')->diff($people->pluck('id'))->all());
        $new = $people->reject(fn ($u) => $current->contains('id', $u->id));
        $project->followers()->attach($new->mapWithKeys(fn ($u) => [$u->id => ['source' => self::SALES]])->all());
        // already following by themselves: now also its sales
        $project->followers()->newPivotStatement()->where('project_id', $project->id)->whereIn('user_id', $people->pluck('id'))->update(['source' => self::SALES]);

        $this->notifications->followerAdded($project, $actor, $new);
    }

    /**
     * The project form's ทีม: the team's active people follow it as its sales (whoever followed only as its sales and is
     * not in the team now stops; no team: nobody follows as its sales). Newly added people hear it.
     */
    public function setTeam(Project $project, User $actor): void
    {
        $ids = $project->team_id ? User::where('team_id', $project->team_id)->where('is_active', true)->pluck('id')->all() : [];
        $this->setSales($project, $ids, $actor);
    }

    /** "ติดตามโครงการ" / "เลิกติดตาม" (anyone who can see the project). @return bool following now */
    public function toggle(Project $project, User $user): bool
    {
        if ($project->followers()->whereKey($user->id)->exists()) {
            $project->followers()->detach($user->id);

            return false;
        }
        $project->followers()->attach($user->id, ['source' => self::SELF]);

        return true;
    }
}
