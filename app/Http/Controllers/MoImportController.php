<?php

namespace App\Http\Controllers;

use App\Exceptions\PlanningRejected;
use App\Models\Project;
use App\Services\MoImport;
use App\Support\MoFile;
use Illuminate\Http\Request;

/** "สร้างตู้จาก MO" (Admin / PM): drop Odoo's MO export, see what it would do, then make the cabinets / change their lists. */
class MoImportController extends Controller
{
    public function show(Project $project)
    {
        return view('projects.mo-import', ['project' => $project]);
    }

    public function preview(Request $request, Project $project, MoImport $import)
    {
        $request->validate([
            'file' => ['nullable', 'file', 'max:10240'],
            'text' => ['nullable', 'string', 'max:500000'],
        ], ['file.max' => 'ไฟล์ใหญ่เกิน 10 MB']);

        try {
            $mos = $request->hasFile('file')
                ? MoFile::fromXlsx($request->file('file')->getRealPath())
                : MoFile::fromText((string) $request->input('text'));

            return response()->json($import->plan($project, $mos));
        } catch (PlanningRejected $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function apply(Request $request, Project $project, MoImport $import)
    {
        $data = $request->validate([
            'mos' => ['required', 'array', 'max:200'],
            'mos.*.mo' => ['required', 'string', 'max:100'],
            'mos.*.state' => ['required', 'in:new,update'],
            'mos.*.cabinetId' => ['nullable', 'integer'],
            'mos.*.count' => ['nullable', 'integer', 'min:1', 'max:'.MoImport::MAX_UNITS],
            'mos.*.name' => ['nullable', 'string', 'max:255'],
            'mos.*.templateId' => ['nullable', 'integer'],
            'mos.*.dueDate' => ['nullable', 'date'],
            'mos.*.partsSubtask' => ['nullable', 'integer'],
            'mos.*.bodySubtask' => ['nullable', 'integer'],
            'mos.*.lines' => ['array'],
            'mos.*.lines.*.code' => ['required', 'string', 'max:120'],
            'mos.*.lines.*.wasCode' => ['nullable', 'string', 'max:120'],
            'mos.*.lines.*.wasName' => ['nullable', 'string', 'max:300'],
            'mos.*.lines.*.name' => ['required', 'string', 'max:200'],
            'mos.*.lines.*.qty' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'mos.*.lines.*.kind' => ['required', 'in:part,body'],
            'mos.*.lines.*.action' => ['required', 'in:add,update,delete,keep'],
        ], [
            'mos.*.lines.*.code.required' => 'ทุกรายการต้องมีรหัส',
            'mos.*.lines.*.name.required' => 'ทุกรายการต้องมีรายละเอียด',
            'mos.*.count.max' => 'สร้างได้ครั้งละไม่เกิน '.MoImport::MAX_UNITS.' ตู้',
        ]);

        try {
            return response()->json($import->apply($project, $request->user(), $data['mos']));
        } catch (PlanningRejected $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
