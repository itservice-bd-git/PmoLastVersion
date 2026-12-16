<?php

namespace App\Services;

use App\Exceptions\PlanningRejected;
use App\Models\Cabinet;
use App\Models\CabinetChecklist;
use App\Models\CabinetSubtask;
use App\Models\CabinetTemplate;
use App\Models\Project;
use App\Models\User;
use App\Support\PartLine;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "สร้างตู้จาก MO" (a project's page, Admin / PM): Odoo's MO export (App\Support\MoFile) made into the project's cabinets and
 * their parts lists. An MO is one cabinet or several (#1, #2 … - cabinets.unit_no, "จำนวนตู้"), each with its own Tasks and
 * ticks. A new MO's cabinets are made from a cabinet template; an MO there already (found by its number, in whichever project)
 * has its list compared with the file, and every one of its cabinets gets the change.
 *
 * The page may change the lines before they go in (code, name, quantity, kind; take one out; add one): what it sends back is
 * the list as it should be, per cabinet, and each cabinet's own items are matched to it by code.
 *
 * The parts go to the Sub Task the parts list starts from (the source of the pairs, e.g. ตรวจเช็คสินค้า) and reach the Sub
 * Tasks comparing with it through SharedChecklist, as an item typed there would; the cabinet's box / base / gutter lines
 * (PartLine::looksLikeBody) go to the one that checks the build (ตรวจสอบแบบผลิต). Every change goes through ChecklistEditor,
 * so the usual checks, the Activity Log and the progress follow.
 */
class MoImport
{
    public const MAX_UNITS = 50;

    public function __construct(private ChecklistEditor $editor, private CabinetTemplateService $templates) {}

    /** What the file would do, MO by MO, for the page to show (and let one change) before anything is written. */
    public function plan(Project $project, array $mos): array
    {
        $templates = CabinetTemplate::with('taskTemplates.subtaskTemplates')->orderBy('name')->get();

        return [
            'templates' => $templates->map(fn (CabinetTemplate $t) => ['id' => $t->id, 'name' => $t->name, 'default' => (bool) $t->is_default]
                + $this->templateTargets($t))->values()->all(),
            'mos' => collect($mos)->map(fn (array $m) => $this->planOne($project, $m))->all(),
        ];
    }

    private function planOne(Project $project, array $m): array
    {
        $units = $this->cabinetsOf($m['mo'], $project->id);
        $lines = collect($m['lines'])->values()->map(fn ($l) => $l + ['kind' => PartLine::looksLikeBody($l['code'], $l['name']) ? 'body' : 'part']);
        $base = ['mo' => $m['mo'], 'product' => $m['product']];

        if ($units->isEmpty()) {
            return $base + ['state' => 'new', 'name' => $m['product'] ?: $m['mo'],
                'lines' => $lines->map(fn ($l) => $this->line($l, 'add'))->all()];
        }

        $first = $units->first();
        $subtasks = $this->subtasksOf($first);
        [$parts, $body] = $this->targets($first, $subtasks);

        return $base + [
            'state' => 'update',
            'project' => $first->project_id === $project->id ? null : $first->project?->project_no,   // found by its MO, whichever project
            // or the page makes new cabinets for it in this project instead ("สร้างตู้ใหม่"): the lines as for a new one
            'name' => $m['product'] ?: $m['mo'],
            'fresh' => $lines->map(fn ($l) => $this->line($l, 'add'))->all(),
            'cabinets' => $units->map(fn (Cabinet $c) => ['id' => $c->id, 'name' => $c->cabinet_name, 'mo' => $c->mo_label, 'unit' => $c->unit_no,
                'url' => route('cabinets.show', $c)])->values()->all(),
            'subtasks' => $subtasks->map(fn ($s) => ['id' => $s->id, 'label' => $this->label($s)])->values()->all(),
            'partsSubtask' => $parts?->id, 'bodySubtask' => $body?->id,
            'lines' => $this->compare($lines, $parts, $body),
        ];
    }

    /**
     * File lines against the (first) cabinet's own items in the two target Sub Tasks, matched by code in order: "add" (none),
     * "match" (one, as it is now - the page says whether it changes, once it knows the quantity per cabinet), "gone" (in the
     * cabinet, not in the file). A code that changed but kept its name ("CS1C-100/5A" for "SC1C-100/5A") is the same part.
     */
    private function compare(Collection $lines, ?CabinetSubtask $parts, ?CabinetSubtask $body): array
    {
        $out = [];
        foreach (['part' => $parts, 'body' => $body ?? $parts] as $kind => $target) {
            $mine = $lines->where('kind', $kind);
            if (! $target) {
                array_push($out, ...$mine->map(fn ($l) => $this->line($l, 'add'))->all());

                continue;
            }
            $queue = $this->ownItems($target, $kind);
            foreach ($mine as $l) {
                $item = ($queue[$l['code']] ?? collect())->shift();
                $out[] = $this->line($l, $item ? 'match' : 'add', $item);
            }
            $left = $queue->flatten(1);
            foreach ($left as $k => $item) {
                $p = PartLine::parse($item->name);
                $at = collect($out)->search(fn ($o) => $o['status'] === 'add' && $o['kind'] === $kind && $o['name'] === $p['name']);
                if ($at !== false) {
                    $out[$at] = $this->line($out[$at], 'match', $item);
                    $left->forget($k);
                }
            }
            // an item written without its code (older lists: the box "LOAD PANEL SIZE:… 24.00"): the same part, by name
            $old = $this->oldItems($target, $kind);
            foreach ($out as $at => $o) {
                if ($o['status'] === 'add' && $o['kind'] === $kind && ($item = ($old[PartLine::key($o['name'])] ?? collect())->shift())) {
                    $out[$at] = $this->line($o, 'match', $item);
                }
            }
            $locked = $this->ticked($left->pluck('id'));
            foreach ($left as $item) {
                $p = PartLine::parse($item->name);
                $out[] = ['code' => $p['code'], 'name' => $p['name'], 'qty' => $p['qty'], 'kind' => $kind, 'status' => 'gone',
                    'have' => $p, 'wasCode' => $p['code'], 'locked' => isset($locked[$item->id])];
            }
        }

        return $out;
    }

    private function line(array $l, string $status, ?CabinetChecklist $item = null): array
    {
        $have = $item ? (PartLine::parse($item->name) ?? PartLine::plain($item->name)) : null;

        return ['code' => $l['code'], 'name' => $l['name'], 'qty' => $l['qty'], 'kind' => $l['kind'], 'status' => $status,
            'have' => $have, 'wasCode' => ($have['code'] ?? '') ?: null, 'wasName' => $have && $have['code'] === '' ? PartLine::key($have['name']) : null, 'locked' => false];
    }

    /**
     * A target Sub Task's own items of this kind written without a code ("LOAD PANEL SIZE:500Wx1500Hx200D … 24.00"), by name -
     * for a line of the file to take one over (it then gets its code) rather than sit beside it. A step of the work ("ตัด-พับ",
     * "พ่นสี") is not one: a body line must look like a box, a part not.
     *
     * @return Collection<string, Collection<int, CabinetChecklist>>
     */
    private function oldItems(CabinetSubtask $target, string $kind): Collection
    {
        return CabinetChecklist::where('cabinet_subtask_id', $target->id)->whereNull('source_checklist_id')->where('name', 'not like', '[%')
            ->orderBy('sequence')->orderBy('id')->get()
            ->filter(fn ($i) => ($p = PartLine::plain($i->name)) && $p['qty'] !== null && ($kind === 'body') === PartLine::looksLikeBody('', $p['name']))
            ->groupBy(fn ($i) => PartLine::key(PartLine::plain($i->name)['name']))->map->values();
    }

    /** A target Sub Task's own "[CODE]" items of this kind (not copies), by code, in list order. @return Collection<string, Collection<int, CabinetChecklist>> */
    private function ownItems(CabinetSubtask $target, string $kind): Collection
    {
        return CabinetChecklist::where('cabinet_subtask_id', $target->id)->whereNull('source_checklist_id')->orderBy('sequence')->orderBy('id')->get()
            ->filter(fn ($i) => ($p = PartLine::parse($i->name)) && ($kind === 'body') === PartLine::looksLikeBody($p['code'], $p['name']))
            ->groupBy(fn ($i) => PartLine::parse($i->name)['code'])->map->values();
    }

    /** Items ticked themselves or in a copy (two steps down): deleting them at the source is refused (SharedChecklist). @return array<int, true> */
    private function ticked(Collection $ids): array
    {
        if ($ids->isEmpty()) {
            return [];
        }
        $copies = CabinetChecklist::whereIn('source_checklist_id', $ids)->get(['id', 'source_checklist_id', 'is_completed']);
        $copies2 = CabinetChecklist::whereIn('source_checklist_id', $copies->pluck('id'))->get(['id', 'source_checklist_id', 'is_completed']);
        $up = $copies->pluck('source_checklist_id', 'id');
        $done = CabinetChecklist::whereKey($ids)->where('is_completed', true)->pluck('id')->flip()->map(fn () => true)->all();
        foreach ($copies->where('is_completed', true) as $c) {
            $done[$c->source_checklist_id] = true;
        }
        foreach ($copies2->where('is_completed', true) as $c) {
            $done[$up[$c->source_checklist_id]] = true;
        }

        return $done;
    }

    // ======================================================================= writing

    /**
     * Apply what the page sends back: per MO, make its cabinets (state new, "count" of them) or change the lists of the ones
     * it has (state update). Each line is the list as it should be in each cabinet: its quantity per cabinet, "wasCode" the
     * code it had (a line whose code was changed), action add / update / delete / keep.
     *
     * @param  list<array>  $mos
     * @return array{made: int, added: int, updated: int, deleted: int, warnings: list<string>, cabinets: list<array>}
     */
    public function apply(Project $project, User $user, array $mos): array
    {
        $sum = ['made' => 0, 'added' => 0, 'updated' => 0, 'deleted' => 0, 'warnings' => [], 'cabinets' => []];

        foreach ($mos as $m) {
            $lines = collect($m['lines'] ?? [])->map(fn ($l) => $l + ['wasCode' => null, 'wasName' => null, 'qty' => null]);
            if (($m['state'] ?? null) === 'new') {
                ProjectLock::assertOpen($project->id);
                $units = $this->make($project, $m);
                $sum['made'] += $units->count();
                $chosen = [null, null];
            } else {
                $units = $this->cabinetsOf($m['mo'], $project->id);
                if ($units->isEmpty() || $units->first()->id !== (int) ($m['cabinetId'] ?? 0)) {
                    throw new PlanningRejected('ไม่พบตู้ของ '.$m['mo']);
                }
                $firstSubs = $this->subtasksOf($units->first());
                $chosen = [$firstSubs->firstWhere('id', (int) ($m['partsSubtask'] ?? 0)), $firstSubs->firstWhere('id', (int) ($m['bodySubtask'] ?? 0))];
                $chosen = array_map(fn ($s) => $s ? $this->label($s) : null, $chosen);
            }

            foreach ($units as $cabinet) {
                $this->applyTo($cabinet, $user, $lines, $chosen, $sum);
                $sum['cabinets'][] = ['mo' => $cabinet->mo_label, 'name' => $cabinet->cabinet_name, 'url' => route('cabinets.show', $cabinet)];
            }
        }

        return $sum;
    }

    /** One cabinet: its targets (the ones picked on the page, found by name; else its own), then its items to the list. */
    private function applyTo(Cabinet $cabinet, User $user, Collection $lines, array $chosen, array &$sum): void
    {
        $who = $cabinet->mo_label;
        $subtasks = $this->subtasksOf($cabinet);
        [$parts, $body] = $this->targets($cabinet, $subtasks);
        $parts = ($chosen[0] ? $subtasks->first(fn ($s) => $this->label($s) === $chosen[0]) : null) ?? $parts;
        $body = ($chosen[1] ? $subtasks->first(fn ($s) => $this->label($s) === $chosen[1]) : null) ?? $body ?? $parts;
        if (! $parts) {
            $sum['warnings'][] = $who.': ไม่พบ Sub Task ที่จะใส่รายการอุปกรณ์ — เลือกแม่แบบที่มีการจับคู่ หรือเลือก Sub Task เอง';

            return;
        }

        foreach (['part' => $parts, 'body' => $body] as $kind => $target) {
            $run = function (array $op) use ($target, $user, &$sum, $who) {
                try {
                    $this->editor->apply('subtask', $target, $user, $op);

                    return true;
                } catch (PlanningRejected $e) {
                    $sum['warnings'][] = $who.': '.$e->getMessage();

                    return false;
                }
            };
            $queue = $this->ownItems($target, $kind);
            $old = $this->oldItems($target, $kind);
            $take = fn (?string $code) => $code !== null && $code !== '' && isset($queue[$code]) ? $queue[$code]->shift() : null;
            $takeOld = fn (?string $key) => $key !== null && $key !== '' && isset($old[$key]) ? $old[$key]->shift() : null;
            [$add, $update, $delete] = [[], [], []];
            foreach ($lines->where('kind', $kind) as $l) {
                $code = trim((string) $l['code']);
                $was = trim((string) ($l['wasCode'] ?? '')) ?: $code;
                $wasName = ($l['wasName'] ?? null) ?: PartLine::key((string) $l['name']);
                $name = PartLine::format($code, (string) $l['name'], is_numeric($l['qty']) ? (float) $l['qty'] : null);
                switch ($l['action']) {
                    case 'keep':
                        $take($was) ?? (($l['wasName'] ?? null) ? $takeOld($wasName) : null);
                        break;
                    case 'delete':
                        if ($item = $take($was)) {
                            $delete[] = $item->id;
                        }
                        break;
                    default:   // add / update: the cabinet's item with that code (or that name, written without one) takes the line, else a new one
                        $item = $take($was) ?? $take($code) ?? $takeOld($wasName);
                        if (! $item) {
                            $add[] = ['name' => $name];
                        } elseif ($item->name !== $name) {
                            $update[] = ['type' => 'update', 'id' => $item->id, 'name' => $name];
                        }
                }
            }
            foreach (array_chunk($add, ChecklistEditor::MAX_ITEMS) as $chunk) {
                if ($run(['type' => 'add', 'items' => $chunk])) {
                    $sum['added'] += count($chunk);
                }
            }
            foreach ($update as $op) {
                if ($run($op)) {
                    $sum['updated']++;
                }
            }
            if ($delete && $run(['type' => 'delete', 'ids' => $delete])) {
                $sum['deleted'] += count($delete);
            }
        }
    }

    /**
     * New cabinets for an MO in this project, as "เพิ่มตู้" makes one (CabinetController::store): its Tasks from the template
     * chosen; several ("จำนวนตู้") share the MO number, each its place in it (#1, #2 …). When the project has cabinets of
     * that MO already, the new ones follow them (#3, #4 …; a lone one there becomes #1).
     *
     * @return Collection<int, Cabinet>
     */
    private function make(Project $project, array $m): Collection
    {
        $name = mb_substr(trim((string) ($m['name'] ?? '')) ?: $m['mo'], 0, 255);
        $count = max(1, min(self::MAX_UNITS, (int) ($m['count'] ?? 1)));
        $with = 'taskTemplates.subtaskTemplates.checklistTemplates';
        $template = CabinetTemplate::with($with)->find((int) ($m['templateId'] ?? 0)) ?? CabinetTemplate::with($with)->where('is_default', true)->first();

        return DB::transaction(function () use ($project, $m, $name, $template, $count) {
            $mo = mb_substr($m['mo'], 0, 100);
            $made = collect();
            $seq = (int) $project->cabinets()->max('sequence');
            foreach (Cabinet::unitNumbers($project->id, $mo, $count) as $unit) {
                $cabinet = $project->cabinets()->create([
                    'mo_no' => $mo,
                    'unit_no' => $unit,
                    'cabinet_name' => $name,
                    'due_date' => ($m['dueDate'] ?? null) ?: null,
                    'sequence' => ++$seq,
                ]);
                if ($template) {
                    $this->templates->applyToCabinet($cabinet, $template);
                }
                $made->push($cabinet);
            }

            return $made;
        });
    }

    // ======================================================================= where things go

    /**
     * The cabinets of an MO, in whichever project: by its number, or its number and a note after it ("WH/MO/05272 LOCAL (…)").
     * This project's first, then the exact number; the ones sharing that cabinet's project and number, by their place in it.
     *
     * @return Collection<int, Cabinet>
     */
    private function cabinetsOf(string $mo, int $projectId): Collection
    {
        $all = Cabinet::with('project:id,project_no')
            ->where(fn ($q) => $q->where('mo_no', $mo)->orWhere('mo_no', 'like', addcslashes($mo, '%_\\').' %'))->get();
        $best = $all->sortBy(fn ($c) => [$c->project_id === $projectId ? 0 : 1, $c->mo_no === $mo ? 0 : 1, $c->unit_no ?? 0, $c->id])->first();

        return $best ? $all->where('project_id', $best->project_id)->where('mo_no', $best->mo_no)->sortBy(fn ($c) => [$c->unit_no ?? 0, $c->id])->values() : collect();
    }

    private function label(CabinetSubtask $s): string
    {
        return $s->cabinetTask->name.' › '.$s->name;
    }

    private function subtasksOf(Cabinet $cabinet): Collection
    {
        return CabinetSubtask::whereHas('cabinetTask', fn ($q) => $q->where('cabinet_id', $cabinet->id))
            ->with(['cabinetTask:id,cabinet_id,name,sequence', 'pairSources:id', 'pairReceivers:id'])->get()
            ->sortBy(fn ($s) => [$s->cabinetTask->sequence, $s->sequence])->values();
    }

    /**
     * Where the parts and the body lines go: the Sub Task the cabinet's parts already start from (the one holding most
     * "[CODE]" items that others copy), else the first of the pairs (a source that copies from none, with the most comparing
     * with it); the body: where such lines already are, else ตรวจสอบแบบผลิต.
     *
     * @return array{0: ?CabinetSubtask, 1: ?CabinetSubtask}
     */
    private function targets(Cabinet $cabinet, Collection $subtasks): array
    {
        $roots = CabinetChecklist::whereIn('cabinet_subtask_id', $subtasks->pluck('id'))->whereNull('source_checklist_id')
            ->where('name', 'like', '[%')->get(['id', 'cabinet_subtask_id', 'name']);
        $copied = CabinetChecklist::whereIn('source_checklist_id', $roots->pluck('id'))->pluck('source_checklist_id')->flip();
        $byParts = $roots->filter(fn ($i) => isset($copied[$i->id]))->countBy('cabinet_subtask_id')->sortDesc();
        $parts = $byParts->isNotEmpty() ? $subtasks->firstWhere('id', $byParts->keys()->first()) : $this->firstOfPairs($subtasks);

        $byBody = $roots->filter(fn ($i) => ($p = PartLine::parse($i->name)) && PartLine::looksLikeBody($p['code'], $p['name']))->countBy('cabinet_subtask_id')->sortDesc();
        $body = $byBody->isNotEmpty() ? $subtasks->firstWhere('id', $byBody->keys()->first())
            : $subtasks->first(fn ($s) => str_starts_with($s->name, 'ตรวจสอบแบบผลิต'));

        return [$parts, $body];
    }

    private function firstOfPairs(Collection $subtasks): ?CabinetSubtask
    {
        $reach = function ($s, array $seen = []) use (&$reach, $subtasks): int {
            $seen[$s->id] = true;
            $n = 0;
            foreach ($s->pairReceivers as $r) {
                if (! isset($seen[$r->id]) && ($rs = $subtasks->firstWhere('id', $r->id))) {
                    $n += 1 + $reach($rs, $seen);
                }
            }

            return $n;
        };

        return $subtasks->filter(fn ($s) => $s->pairSources->isEmpty() && $s->pairReceivers->isNotEmpty())
            ->sortByDesc(fn ($s) => $reach($s))->first()
            ?? $subtasks->first(fn ($s) => str_starts_with($s->name, 'ตรวจเช็คสินค้า'));
    }

    /** The same rule on a template (for the page to say where a new cabinet's lines go). */
    private function templateTargets(CabinetTemplate $t): array
    {
        $subs = $t->taskTemplates->sortBy('sequence')->flatMap(fn ($tt) => $tt->subtaskTemplates->sortBy('sequence')->map(fn ($s) => $s->setRelation('taskTemplate', $tt)))->values();
        $pairs = DB::table('cabinet_subtask_template_pairs')->whereIn('cabinet_subtask_template_id', $subs->pluck('id'))->get();
        $sources = $pairs->pluck('source_subtask_template_id')->unique();
        $receivers = $pairs->pluck('cabinet_subtask_template_id')->unique();
        $count = $pairs->countBy('source_subtask_template_id');
        $parts = $subs->filter(fn ($s) => $sources->contains($s->id) && ! $receivers->contains($s->id))->sortByDesc(fn ($s) => $count[$s->id] ?? 0)->first()
            ?? $subs->first(fn ($s) => str_starts_with($s->name, 'ตรวจเช็คสินค้า'));
        $body = $subs->first(fn ($s) => str_starts_with($s->name, 'ตรวจสอบแบบผลิต'));

        return ['parts' => $parts ? $parts->taskTemplate->name.' › '.$parts->name : null, 'body' => $body ? $body->taskTemplate->name.' › '.$body->name : null];
    }
}
