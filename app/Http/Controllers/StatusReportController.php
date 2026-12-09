<?php

namespace App\Http\Controllers;

use App\Services\NotificationService;
use App\Services\StatusReport;
use App\Support\StampedCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StatusReportController extends Controller
{
    /** JSON for the status-report / urgent-alert popup (see components/status-report.blade.php). */
    public function show(Request $request, StatusReport $report)
    {
        // asked on every page load (0.6 s on the shared host): kept while nothing changed (StampedCache) - and while the
        // person's notices stay as they were (an urgent one may come from a queued job, which the stamp does not see)
        $user = $request->user();
        $notices = DB::table('notifications')->where('notifiable_type', $user->getMorphClass())->where('notifiable_id', $user->id)
            ->selectRaw('COUNT(*) AS n, SUM(CASE WHEN read_at IS NULL THEN 1 ELSE 0 END) AS unread, MAX(updated_at) AS u')->first();

        return response()->json(StampedCache::remember('status-report', $user, [today()->toDateString(), (array) $notices], fn () => $report->build($user)));
    }

    /**
     * "รับทราบ" on the urgent alerts - marks the given notices read. Only ever touches the
     * signed-in user's own notifications (an id that is not theirs is silently ignored).
     */
    public function acknowledge(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:50'],
            'ids.*' => ['string'],
        ]);

        // the same "รับทราบ" as the bell's: an alert / a tag tells its sender (NotificationService::acknowledge)
        $count = app(NotificationService::class)->acknowledge($request->user(), $request->user()->unreadNotifications()->whereIn('id', $data['ids'])->get());

        return response()->json(['acknowledged' => $count]);
    }
}
