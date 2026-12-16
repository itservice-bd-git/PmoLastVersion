<?php

namespace App\Http\Controllers;

use App\Services\PartsReport;
use Illuminate\Http\Request;

/** "สรุปอุปกรณ์" (reports/parts): the cabinets' parts added up by code, and what is not yet ticked at each step. */
class PartsReportController extends Controller
{
    public function index(Request $request, PartsReport $report)
    {
        $f = [
            'project' => $request->integer('project') ?: null,
            'q' => mb_substr(trim((string) $request->query('q', '')), 0, 100),
            'step' => $request->query('step') ?: null,
            'open' => ! $request->boolean('all'),
            'code' => $request->query('code') !== null ? (string) $request->query('code') : null,
        ];

        return view('reports.parts', ['f' => $f, 'r' => $report->build($request->user(), $f)]);
    }
}
