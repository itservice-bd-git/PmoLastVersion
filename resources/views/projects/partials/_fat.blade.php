{{-- วัน FAT (the customer's acceptance test at the factory): the latest round, its earlier rounds, and for Admin / PM the
     form that sets it (ProjectFatController). The same round shows on Planning's calendar and timeline (PlanningBoard). --}}
@php
    // $fats, $canFat, $fatCabinets, $fatForms, $fatMoves: App\Services\ProjectPage::fat
    // FAT may go in rounds of a few cabinets each (as the delivery): every round is listed, the newest first
    $fat = \App\Models\ProjectFat::current($fats);   // the round still to come, else the latest: what the head and the buttons go by
    $cabName = fn ($c) => $c->mo_no ?: $c->cabinet_name;
    $cabNames = $fatCabinets->mapWithKeys(fn ($c) => [$c->id => $cabName($c)]);
    $colour = fn (?\App\Models\ProjectFat $f) => \App\Support\EventStatuses::color('fat', $f ? $f->stateKey($project) : 'scheduled');   // Settings > สถานะงาน
    $form = fn ($key) => isset($fatForms[$key]) ? $fatForms[$key] + ['key' => (string) $key] : null;   // 'new', a round's id, 'again{id}'
    $old = session()->getOldInput();
    $allMoves = $fatMoves->flatten(1)->sortByDesc('id')->values();
    $total = $fatCabinets->count();
    $passed = $fats->where('status', 'passed');
    $passedCount = $passed->contains(fn ($f) => ! $f->cabinet_ids) ? $total : $passed->flatMap(fn ($f) => array_map('intval', $f->cabinet_ids ?? []))->unique()->count();
    $taken = \App\Models\ProjectFat::taken($fats);
    $free = isset($taken['*']) ? 0 : $fatCabinets->reject(fn ($c) => isset($taken[$c->id]))->count();   // in no active round yet
    // a failed round still to book again: some of its cabinets are in no active round (once booked again, its "นัดใหม่" goes)
    $redo = fn ($f) => $f->status === 'failed' && ! isset($taken['*'])
        && ($f->cabinet_ids ? collect($f->cabinet_ids)->contains(fn ($id) => ! isset($taken[(int) $id])) : $taken === []);
    $redoing = $fats->contains($redo);   // then that round's "นัดใหม่" is the way on, the head's button steps back
    // ผล FAT on its own (QC, edit.fat_result): a round from its first day; Admin / PM set it in the round's window
    $canResultOf = fn ($f) => ($canFatResult ?? false) && ! $canFat && ! $f->date_pending_at && ! $f->fat_date->isAfter(today());
    $resultFirst = $fats->filter($canResultOf)->sortBy(fn ($f) => ($f->status === 'scheduled' ? '0' : '1').$f->fat_date->format('Ymd'))->first();
@endphp
{{-- A panel over the page when asked (หัวโครงการ › "รายละเอียด", สถานะโครงการ › FAT: the pmo-fat event, 'show'); 'edit' opens the
     form of the round still to come, or of a new one; 'result' the result window of the round waiting for one. The windows stay in the page. --}}
<section aria-label="วัน FAT" id="fat"
         x-data="{ due: @js($project->due_date?->format('Y-m-d')), f: null, shown: location.hash === '#fat',
                   open(v) { this.f = JSON.parse(JSON.stringify(v)); this.$dispatch('open-modal', 'project-fat'); } }"
         @pmo-fat.window="if ($event.detail === 'new') { @if ($canFat) open(@js($form('new'))) @endif } else if ($event.detail === 'edit') { @if ($canFat) open(@js($form($fat && $fat->status === 'scheduled' ? $fat->id : 'new'))) @endif } else if (typeof $event.detail === 'number') { shown = true; $nextTick(() => document.getElementById('fat-round-' + $event.detail)?.scrollIntoView({ block: 'start' })) } else if ($event.detail === 'result') { @if ($resultFirst) $dispatch('open-modal', 'project-fat-result-{{ $resultFirst->id }}') @endif } else { shown = true }"
         @if ($errors->getBag('fatResult')->any() && isset($old['_fat'])) x-init="$nextTick(() => { shown = true; $dispatch('open-modal', 'project-fat-result-{{ (int) $old['_fat'] }}') })" @endif
         @if ($errors->hasAny(['fat_date', 'fat_end_date', 'fat_time', 'status', 'cabinet_ids', 'note']) && $old)
             x-init="f = { ...@js($form($old['_form'] ?? 'new') ?? $form('new')), ...@js(\Illuminate\Support\Arr::only($old, ['fat_date', 'fat_end_date', 'fat_time', 'status', 'scope', 'note'])), cabinet_ids: (@js($old['cabinet_ids'] ?? [])).map(Number) }; $nextTick(() => $dispatch('open-modal', 'project-fat'))"
         @endif>
  {{-- a panel from the right, over the page (its forms' windows open above it) --}}
  {{-- Snappy: the backdrop fades and the panel slides (transform only); focus moves without scrolling the page; the scrollbar's
       width is kept while the page is locked, so nothing behind jumps; Esc closes a form open above it first, not both --}}
  <div x-show="shown" x-cloak role="dialog" aria-modal="true" aria-label="วัน FAT"
       x-transition:leave="transition-[visibility] duration-150"
       class="fixed inset-0 z-40 flex justify-end"
       x-effect="document.body.classList.toggle('overflow-hidden', shown)"
       @keydown.escape.window="if (! document.body.classList.contains('overflow-y-hidden')) shown = false">
    <div x-show="shown" @click="shown = false" aria-hidden="true" class="absolute inset-0 bg-slate-900/40"
         x-transition:enter="transition-opacity duration-150 ease-out" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
         x-transition:leave="transition-opacity duration-150 ease-in" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"></div>
    <div x-show="shown" x-transition:enter="transition-transform duration-200 ease-[cubic-bezier(.16,1,.3,1)]" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
         x-transition:leave="transition-transform duration-150 ease-in" x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full"
         x-init="$watch('shown', (v) => v && $nextTick(() => $refs.closeFat.focus({ preventScroll: true })))"
         class="relative flex h-full w-full max-w-2xl flex-col bg-white shadow-[-12px_0_32px_-12px_rgba(11,31,58,.25)] will-change-transform">
      <button type="button" x-ref="closeFat" @click="shown = false" aria-label="ปิด"
              class="absolute right-3 top-3 z-10 flex h-10 w-10 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-800">
          <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
      </button>
      <div class="flex-1 overflow-y-auto p-5 pr-14 sm:p-6 sm:pr-16">
    {{-- the head: how many cabinets passed, what is not booked yet; the one way to add a round --}}
    <div class="space-y-2.5">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
            <span class="st-tag inline-flex h-6 items-center rounded px-2 text-xs font-extrabold tracking-wide" style="--c: {{ $colour($fat) }}">FAT</span>
            <h3 class="text-base font-semibold text-ae-navy">วัน FAT</h3>
            @if ($canFat)
                <button type="button" @click="open(@js($form('new')))" class="btn ml-auto {{ $fats->isEmpty() ? 'btn-secondary border-dashed' : ($redoing ? 'btn-secondary' : 'btn-primary') }}">{{ $fats->isEmpty() ? '+ ลงวัน FAT' : '+ นัด FAT รอบใหม่' }}</button>
            @elseif ($resultFirst)
                <button type="button" @click="$dispatch('open-modal', 'project-fat-result-{{ $resultFirst->id }}')" class="btn btn-primary ml-auto h-9 min-h-0">บันทึกผล FAT</button>
            @endif
        </div>
        @if ($fats->isNotEmpty())
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                <span class="text-base font-bold tabular-nums text-slate-900">ผ่านแล้ว {{ $passedCount }} / {{ $total }} ตู้</span>
                @if ($total)
                    <span class="block h-2 w-40 overflow-hidden rounded-full bg-slate-200" aria-hidden="true"><span class="block h-full rounded-full bg-emerald-600" style="width: {{ (int) round($passedCount / $total * 100) }}%"></span></span>
                @endif
                @if ($free && $taken)<span class="text-sm font-semibold text-amber-800">ยังไม่ได้นัด {{ $free }} ตู้</span>@endif
            </div>
        @else
            <p class="text-sm text-slate-600">ยังไม่ได้นัด</p>
        @endif
    </div>

    @if ($fats->isNotEmpty())
        <div class="mt-4 divide-y divide-slate-100 border-t border-slate-200">
            @foreach ($fats->sortByDesc('round') as $f)
                @php
                    $moves = $fatMoves->get($f->id, collect())->whereNotNull('n')->count();
                    $days = $f->date_pending_at ? null : $f->daysTo();
                    $cabIds = array_map('intval', $f->cabinet_ids ?? []);
                @endphp
                <article id="fat-round-{{ $f->id }}" class="scroll-mt-4 grid grid-cols-1 gap-x-4 gap-y-2.5 py-4 sm:grid-cols-[minmax(0,1fr)_auto]" aria-label="FAT รอบที่ {{ $f->round }}">
                    <div class="min-w-0 space-y-2 text-sm text-slate-700">
                        <p class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <span class="text-sm font-bold text-slate-800">รอบที่ {{ $f->round }}</span>
                            <span class="font-bold tabular-nums {{ $f->date_pending_at ? 'text-indigo-700' : 'text-slate-900' }} {{ $f->status === 'failed' ? 'line-through' : '' }}">{{ $f->date_pending_at ? 'รอกำหนดส่ง' : $f->when() }}</span>
                            <span class="badge st-pill" style="--c: {{ $colour($f) }}">{{ $f->statusLabel() }}</span>
                            @if ($f->date_pending_at)<span class="badge bg-indigo-100 text-indigo-800">{{ \App\Models\Project::PENDING_LABEL }}</span>@endif
                            @if ($days !== null)
                                <span class="text-sm {{ $days < 0 ? 'font-semibold text-red-700' : 'text-slate-600' }}">{{ $days > 0 ? 'อีก '.$days.' วัน' : ($days === 0 ? ($f->days() > 1 && $f->fat_date->lt(today()) ? 'กำลัง FAT' : 'วันนี้') : 'เลย '.abs($days).' วัน · ยังไม่บันทึกผล') }}</span>
                            @endif
                            @if ($moves)<span class="badge bg-orange-100 text-orange-800">เลื่อน {{ $moves }} ครั้ง</span>@endif
                        </p>
                        @if (! $cabIds)
                            <p class="text-xs font-semibold text-slate-700">ทุกตู้ ({{ $total }})</p>
                        @else
                            <details class="group">
                                <summary class="inline-flex min-h-[2.25rem] cursor-pointer list-none items-center gap-1.5 rounded-lg text-xs [&::-webkit-details-marker]:hidden">
                                    <span class="font-semibold text-slate-800">{{ count($cabIds) }} ตู้</span>
                                    <span class="font-semibold text-blue-700 group-open:hidden">ดูรายชื่อ</span><span class="hidden font-semibold text-blue-700 group-open:inline">ซ่อนรายชื่อ</span>
                                    <svg class="h-3.5 w-3.5 text-blue-700 transition-transform group-open:rotate-90" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6"/></svg>
                                </summary>
                                <p class="mt-1.5 flex flex-wrap gap-1">
                                    @foreach ($cabIds as $cid)
                                        <span class="rounded-md border px-1.5 text-xs font-semibold tabular-nums {{ $f->status === 'passed' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-300 text-slate-700' }}">{{ $cabNames[$cid] ?? 'ตู้ที่ลบแล้ว' }}</span>
                                    @endforeach
                                </p>
                            </details>
                        @endif
                        @if ($f->note)<p class="whitespace-pre-line text-slate-600">{{ $f->note }}</p>@endif
                        @if ($f->isAfterDue($project))
                            <p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900" role="alert">FAT ช้ากว่าวันครบกำหนดของโครงการ ({{ $project->due_date->thaiDate() }}) {{ $project->due_date->diffInDays($f->lastDay()) }} วัน · เลื่อนวันส่งมอบ หรือขยับวัน FAT</p>
                        @endif
                    </div>
                    <div class="flex flex-wrap items-start gap-2 sm:justify-end">
                        @if ($canFat)
                            <button type="button" @click="open(@js($form($f->id)))" class="btn btn-secondary h-9 min-h-0">แก้</button>
                            @if ($redo($f))
                                <button type="button" @click="open(@js($form('again'.$f->id)))" class="btn btn-primary h-9 min-h-0">นัดใหม่</button>
                            @endif
                        @elseif ($canResultOf($f))
                            <button type="button" @click="$dispatch('open-modal', 'project-fat-result-{{ $f->id }}')" class="btn {{ $f->status === 'scheduled' ? 'btn-primary' : 'btn-secondary' }} h-9 min-h-0">{{ $f->status === 'scheduled' ? 'บันทึกผล' : 'แก้ผล' }}</button>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
        @if ($allMoves->isNotEmpty())
            <div class="mt-2 border-t border-slate-100 pt-3">
                <h4 class="text-sm font-semibold text-slate-800">ประวัติการเลื่อนวัน FAT</h4>
                @include('projects.partials._date-moves', ['moves' => $allMoves, 'withRound' => $fats->count() > 1])
            </div>
        @endif
    @endif

      </div>
    </div>
  </div>

    @if ($canFat)
        @include('projects.partials._fat-form')
    @endif
    @foreach ($fats->filter($canResultOf) as $f)
        @include('projects.partials._fat-result', ['fat' => $f, 'modal' => 'project-fat-result-'.$f->id])
    @endforeach
</section>
