<?php

namespace App\Services;

use App\Models\Cabinet;
use App\Models\CabinetChecklist;
use App\Models\CabinetSubtask;
use App\Models\User;
use App\Support\PartLine;
use Illuminate\Support\Collection;

/**
 * The cabinet page's "อุปกรณ์" tab: the cabinet's parts, one row each, with a column for every Sub Task that works through
 * them (ตรวจเช็คสินค้า → รับสินค้า → ติดตั้ง / QC). A part is one item and the copies the paired Sub Tasks hold of it
 * (SharedChecklist: cabinet_checklists.source_checklist_id), so a row is an item followed back to its first source, and each
 * cell is that Sub Task's own copy - ticked through the usual checklist toggle. A "[CODE] …" item with no copies is a part too
 * (a row with one column). Reads the cabinet as the page loaded it (WorkScope trimmed): only the columns this person sees.
 */
class CabinetParts
{
    /** @return array{columns: list<array>, rows: list<array>, body: list<array>} */
    public function build(Cabinet $cabinet, User $user): array
    {
        $subtasks = $cabinet->tasks->sortBy('sequence')->flatMap(fn ($t) => $t->subtasks->sortBy('sequence'))->values();
        $items = $subtasks->flatMap(fn (CabinetSubtask $s) => $s->checklists)->keyBy('id');
        if ($items->isEmpty()) {
            return ['columns' => [], 'rows' => [], 'body' => []];
        }

        // every item of the cabinet and what it was copied from, the hidden Sub Tasks' too: a copy's source may be out of sight
        $sourceOf = CabinetChecklist::whereIn('cabinet_subtask_id', CabinetSubtask::whereHas('cabinetTask', fn ($q) => $q->where('cabinet_id', $cabinet->id))->select('id'))
            ->pluck('source_checklist_id', 'id')->all();
        $root = function (int $id) use ($sourceOf): array {
            $depth = 0;
            while (($up = $sourceOf[$id] ?? null) && array_key_exists($up, $sourceOf) && $depth < 10) {
                [$id, $depth] = [$up, $depth + 1];
            }

            return [$id, $depth];
        };

        $groups = [];   // root id => [subtask id => item]
        $depthOf = [];  // subtask id => how far its items are from their source (the column order)
        foreach ($items as $item) {
            [$r, $d] = $root($item->id);
            $groups[$r][$item->cabinet_subtask_id] ??= $item;
            $depthOf[$item->cabinet_subtask_id] = min($depthOf[$item->cabinet_subtask_id] ?? 99, $d);
        }
        // a "[CODE] …" item with no copies is a part too - unless it is the cabinet's box / base / gutter (W x H x D): those are
        // listed apart (body), as they sit in ตรวจสอบแบบผลิต, not with the parts
        $line = fn (array $cells, int $r) => PartLine::parse(($items[$r] ?? collect($cells)->first())->name);
        $body = collect($groups)->filter(fn ($cells, $r) => count($cells) === 1 && ($p = $line($cells, $r)) && PartLine::looksLikeBody($p['code'], $p['name']));
        $parts = collect($groups)->diffKeys($body)->filter(fn ($cells, $r) => count($cells) > 1 || $line($cells, $r) !== null);
        if ($parts->isEmpty()) {
            return ['columns' => [], 'rows' => [], 'body' => []];
        }

        $used = $parts->flatMap(fn ($cells) => array_keys($cells))->unique();
        $order = $subtasks->pluck('id')->flip();
        $columns = $subtasks->whereIn('id', $used)->sortBy(fn ($s) => [$depthOf[$s->id] ?? 99, $order[$s->id]])->values();

        // its statuses (Settings > สีสถานะ Checklist: สินค้าสต๊อก / สั่งซื้อในประเทศ …): on any copy of it, or on its source
        $ids = $parts->flatMap(fn ($cells, $r) => [$r, ...collect($cells)->pluck('id')->all()])->unique()->values();
        $tagsOf = app(ChecklistStatuses::class)->idsFor($ids);

        $rows = $parts->map(function (array $cells, int $r) use ($items, $columns, $tagsOf) {
            $head = $items[$r] ?? $cells[$columns->first(fn ($c) => isset($cells[$c->id]))->id];
            $part = PartLine::parse($head->name);

            return [
                'key' => $r,
                'code' => $part['code'] ?? null,
                'name' => $part['name'] ?? $head->name,
                'qty' => $part ? PartLine::qtyText($part['qty']) : '',
                'seq' => [(int) $head->sequence, $r],
                'tags' => collect([$r, ...collect($cells)->pluck('id')->all()])->flatMap(fn ($id) => $tagsOf[$id] ?? [])->unique()->values()->all(),
                'cells' => $columns->map(fn (CabinetSubtask $s) => isset($cells[$s->id]) ? [
                    'id' => $cells[$s->id]->id,
                    'done' => (bool) $cells[$s->id]->is_completed,
                    'by' => $cells[$s->id]->is_completed ? $cells[$s->id]->completedBy?->name : null,
                    'at' => $cells[$s->id]->is_completed ? $cells[$s->id]->completed_at?->format('d/m/Y H:i') : null,
                ] : null)->all(),
            ];
        })->sortBy('seq')->values();

        return [
            'columns' => $columns->map(function (CabinetSubtask $s, int $i) use ($rows, $user) {
                $cells = $rows->pluck('cells.'.$i)->filter();

                return ['id' => $s->id, 'name' => $s->name, 'department' => $s->department?->name,
                    'can' => $s->canTickBy($user), 'done' => $cells->where('done', true)->count(), 'total' => $cells->count()];
            })->all(),
            'rows' => $rows->map(fn ($r) => collect($r)->except('seq')->all())->all(),
            'body' => $body->map(function (array $cells) use ($subtasks) {
                $item = collect($cells)->first();
                $p = PartLine::parse($item->name);

                return ['id' => $item->id, 'code' => $p['code'], 'name' => $p['name'], 'qty' => PartLine::qtyText($p['qty']),
                    'subtask' => $subtasks->firstWhere('id', $item->cabinet_subtask_id)?->name, 'done' => (bool) $item->is_completed];
            })->values()->all(),
        ];
    }
}
