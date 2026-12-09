<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The number on a project's ความคิดเห็น tab: comments other people wrote since this person last opened the tab
 * (project_comment_reads). Someone who never opened it counts from the day the count began, not from the project's first
 * comment - so an old project does not greet everyone with every comment it ever had.
 */
class CommentReads
{
    public const COUNTING_FROM = '2026-12-03 00:00:00';

    public function unread(Project $project, User $user): int
    {
        $seen = DB::table('project_comment_reads')->where('project_id', $project->id)->where('user_id', $user->id)->value('seen_at');

        return ActivityLog::where('loggable_type', Project::class)->where('loggable_id', $project->id)->where('action', 'note')
            ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $user->id))
            ->where('created_at', '>', $seen ?? self::COUNTING_FROM)
            ->count();
    }

    /** The tab was opened: nothing is new for this person any more. */
    public function seen(Project $project, User $user): void
    {
        DB::table('project_comment_reads')->upsert(
            [['project_id' => $project->id, 'user_id' => $user->id, 'seen_at' => Carbon::now()]],
            ['project_id', 'user_id'], ['seen_at'],
        );
    }
}
