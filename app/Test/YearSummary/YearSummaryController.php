<?php

namespace App\Test\YearSummary;

use App\Http\Controllers\Controller;
use App\Models\Cabinet;
use App\Models\Project;
use Illuminate\Http\Request;

/** สรุปรายปี (ทดลอง): /test/year-summary?year=2026 - the year's projects by the month they are due (YearSummary). */
class YearSummaryController extends Controller
{
    public function index(Request $request, YearSummary $summary)
    {
        $year = (int) $request->query('year', today()->year);
        $year = $year >= 2000 && $year <= 2100 ? $year : today()->year;

        $data = $summary->build($request->user(), $year, today()) + [
            'detailUrl' => route('test.year-summary.project', ['project' => '__ID__']),
            'cabinetUrl' => route('test.year-summary.cabinet', ['cabinet' => '__ID__']),
        ];

        // another year asked from the page itself (JSON): it redraws in place, no reload
        return $request->wantsJson() ? response()->json($data) : view('test-year::index', ['data' => $data]);
    }

    /** one project for the card the modal opens (JSON); a project the viewer can't see: 404 */
    public function project(Request $request, Project $project, YearSummary $summary)
    {
        abort_unless(Project::visibleTo($request->user())->whereKey($project->id)->exists(), 404);

        return response()->json($summary->detail($request->user(), $project, today()));
    }

    /** one cabinet down to its subtasks (JSON); a cabinet of a project the viewer can't see: 404 */
    public function cabinet(Request $request, Cabinet $cabinet, YearSummary $summary)
    {
        abort_unless(Project::visibleTo($request->user())->whereKey($cabinet->project_id)->exists(), 404);

        return response()->json($summary->cabinet($cabinet, today()));
    }
}
