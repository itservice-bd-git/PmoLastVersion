<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use App\Support\PartLine;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "สรุปอุปกรณ์" (reports/parts): the cabinets' parts (a "[CODE] name qty" item that other Sub Tasks copy - SharedChecklist),
 * added up by code across the projects one may see: how many are used, in how many cabinets, and how many are not yet ticked
 * at each step (ตรวจเช็คสินค้า / รับสินค้า / ติดตั้ง / QC …). One code opens to its cabinets.
 */
class PartsReport
{
    /**
     * @param  array{project?: ?int, q?: ?string, step?: ?string, open?: bool, code?: ?string}  $f
     */
    public function build(User $user, array $f): array
    {
        $projects = Project::visibleTo($user)
            ->when($f['open'] ?? true, fn ($q) => $q->whereNotIn('status', Project::LOCKED_STATUSES))
            ->orderBy('project_no')->get(['id', 'project_no', 'project_name']);
        $ids = $projects->pluck('id')->when($f['project'] ?? null, fn ($c, $p) => $c->intersect([(int) $p]));

        $lines = $this->lines($ids);
        $steps = $this->steps($lines);

        if ($q = trim((string) ($f['q'] ?? ''))) {
            $needle = mb_strtolower($q);
            $lines = $lines->filter(fn ($l) => str_contains(mb_strtolower($l['code'].' '.$l['name']), $needle));
        }
        if (($step = $f['step'] ?? null) && in_array($step, $steps, true)) {
            $lines = $lines->filter(fn ($l) => array_key_exists($step, $l['steps']) && ! $l['steps'][$step]);
        }

        $codes = $lines->groupBy('code')->map(function (Collection $ls, $code) use ($steps) {
            return [
                'code' => (string) $code,
                'name' => $ls->countBy('name')->sortDesc()->keys()->first(),
                'qty' => PartLine::qtyText($ls->sum(fn ($l) => $l['qty'] ?? 1)),
                'cabinets' => $ls->pluck('cabinet_id')->unique()->count(),
                'projects' => $ls->pluck('project_id')->unique()->count(),
                'open' => collect($steps)->mapWithKeys(fn ($s) => [$s => $ls->filter(fn ($l) => array_key_exists($s, $l['steps']) && ! $l['steps'][$s])->count()])->all(),
                'lines' => $ls->count(),
            ];
        })->sortByDesc('cabinets')->values();

        $code = $f['code'] ?? null;
        $detail = $code === null ? null : $lines->where('code', $code)->sortBy(['project_no', 'mo_no'])->values()
            ->map(fn ($l) => [
                'project' => $l['project_no'], 'mo' => $l['mo_no'].($l['unit_no'] ? ' #'.$l['unit_no'] : ''), 'cabinet' => $l['cabinet_name'], 'name' => $l['name'],
                'qty' => PartLine::qtyText($l['qty']), 'steps' => $l['steps'],
                'url' => route('cabinets.show', ['cabinet' => $l['cabinet_id'], 'tab' => 'parts']),
            ])->all();

        return [
            'projects' => $projects,
            'steps' => array_map(fn ($s) => ['name' => $s, 'open' => $lines->filter(fn ($l) => array_key_exists($s, $l['steps']) && ! $l['steps'][$s])->count()], $steps),
            'codes' => $codes->all(),
            'total' => ['codes' => $codes->count(), 'lines' => $lines->count(), 'cabinets' => $lines->pluck('cabinet_id')->unique()->count()],
            'detail' => $detail,
        ];
    }

    /**
     * Every part of these projects' cabinets: its source item and, per Sub Task holding it (the source's and its copies' -
     * two steps down), whether it is ticked there. Body lines (the cabinet's box) are left out.
     *
     * @return Collection<int, array>
     */
    private function lines(Collection $projectIds): Collection
    {
        if ($projectIds->isEmpty()) {
            return collect();
        }
        $base = fn () => DB::table('cabinet_checklists as i')
            ->join('cabinet_subtasks as s', 's.id', '=', 'i.cabinet_subtask_id')
            ->join('cabinet_tasks as t', 't.id', '=', 's.cabinet_task_id')
            ->join('cabinets as c', 'c.id', '=', 't.cabinet_id')
            ->whereNull('i.deleted_at')->whereNull('s.deleted_at')->whereNull('t.deleted_at')->whereNull('c.deleted_at')
            ->whereIn('c.project_id', $projectIds);

        $roots = $base()->join('projects as p', 'p.id', '=', 'c.project_id')
            ->whereNull('i.source_checklist_id')->where('i.name', 'like', '[%')
            ->whereExists(fn ($q) => $q->from('cabinet_checklists as x')->whereColumn('x.source_checklist_id', 'i.id')->whereNull('x.deleted_at'))
            ->orderBy('p.project_no')->orderBy('c.sequence')->orderBy('i.sequence')
            ->get(['i.id', 'i.name', 'i.is_completed', 's.name as step', 'c.id as cabinet_id', 'c.mo_no', 'c.unit_no', 'c.cabinet_name', 'p.id as project_id', 'p.project_no']);
        if ($roots->isEmpty()) {
            return collect();
        }
        $copies = collect();
        foreach ($roots->pluck('id')->chunk(1000) as $chunk) {
            $copies = $copies->concat($base()->whereIn('i.source_checklist_id', $chunk)->get(['i.id', 'i.source_checklist_id', 'i.is_completed', 's.name as step']));
        }
        $copies2 = collect();
        foreach ($copies->pluck('id')->chunk(1000) as $chunk) {
            $copies2 = $copies2->concat($base()->whereIn('i.source_checklist_id', $chunk)->get(['i.id', 'i.source_checklist_id', 'i.is_completed', 's.name as step']));
        }
        $rootOf = $copies->pluck('source_checklist_id', 'id');
        $byRoot = $copies->map(fn ($c) => ['root' => $c->source_checklist_id] + (array) $c)
            ->concat($copies2->map(fn ($c) => ['root' => $rootOf[$c->source_checklist_id]] + (array) $c))->groupBy('root');

        return $roots->map(function ($r) use ($byRoot) {
            $p = PartLine::parse($r->name);
            if (! $p || PartLine::looksLikeBody($p['code'], $p['name'])) {
                return null;
            }
            $steps = [$r->step => (bool) $r->is_completed];
            foreach ($byRoot[$r->id] ?? [] as $c) {
                $steps[$c['step']] = ($steps[$c['step']] ?? true) && (bool) $c['is_completed'];
            }

            return $p + (array) $r + ['steps' => $steps];
        })->filter()->values();
    }

    /** The steps, the source's first, then in the order the lists pass them on; a step few parts go through is left out. @return list<string> */
    private function steps(Collection $lines): array
    {
        $rank = [];
        $count = [];
        foreach ($lines as $l) {
            foreach (array_keys($l['steps']) as $i => $s) {
                $rank[$s][] = $i;
                $count[$s] = ($count[$s] ?? 0) + 1;
            }
        }
        $min = max(1, (int) floor($lines->count() * 0.05));

        return collect($count)->filter(fn ($n) => $n >= $min)->keys()
            ->sortBy(fn ($s) => [array_sum($rank[$s]) / count($rank[$s]), -$count[$s]])->values()->all();
    }
}
