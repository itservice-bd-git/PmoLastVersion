<?php

namespace App\Http\Controllers;

use App\Models\Cabinet;
use App\Services\CabinetParts;
use App\Services\WorkScope;
use Illuminate\Http\Request;

/** The cabinet page's "อุปกรณ์" tab read again (after a tick, or when the page's lists moved). */
class CabinetPartsController extends Controller
{
    public function show(Request $request, Cabinet $cabinet, CabinetParts $parts)
    {
        $cabinet->load(['tasks.subtasks.checklists.completedBy:id,name', 'tasks.subtasks.department:id,name']);
        WorkScope::trimCabinet($cabinet, $request->user());

        return response()->json($parts->build($cabinet, $request->user()));
    }
}
