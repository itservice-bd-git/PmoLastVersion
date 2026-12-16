<x-app-layout>
    <x-slot name="header">
        <div class="flex min-w-0 items-center gap-2">
            <x-back-link :href="route('projects.show', [$cabinet->project, 'tab' => 'cabinets'])" :label="$cabinet->project->project_no" />
            <div class="min-w-0">
                <h2 class="truncate text-lg font-semibold text-slate-900">{{ $cabinet->mo_label }}</h2>
                <x-breadcrumb :items="[['โครงการ', route('projects.index')], [$cabinet->project->project_no, route('projects.show', [$cabinet->project, 'tab' => 'cabinets'])], ['ตู้ '.$cabinet->mo_label]]" />
            </div>
        </div>
    </x-slot>

    @php
        // $canPair, $tagCatalog, $dates, $canDates, $cabFat, $checklistVersion, $subtaskView (per Sub Task), $reasons / $linked /
        // $notifyDepts (the dates window): App\Services\CabinetPage
        $canComments = auth()->user()->allows('data.comments');   // Settings > สิทธิ์การใช้งาน
        $initialTab = in_array(request('tab'), array_merge(['tasks', 'remarks'], $parts['rows'] ? ['parts'] : [], $canComments ? ['comment', 'activity'] : [])) ? request('tab') : 'tasks';

        $allSubtasks = $cabinet->tasks->flatMap->subtasks;
        // "แก้คู่เทียบ" of this cabinet (Admin / PM): any other Sub Task of the cabinet
        $canBuild = $canPair;   // "+ เพิ่ม Task / Sub Task" (Admin / PM, open project): this cabinet only
        $pairOptions = $canPair ? $cabinet->tasks->flatMap(fn ($t) => $t->subtasks->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'task' => $t->name, 'dept' => (string) $s->department?->name]))->values() : collect();
        $expectedLate = $cabinet->expected_completion_date && $cabinet->due_date && $cabinet->expected_completion_date->gt($cabinet->due_date);
        $cabFatDays = $cabFat?->daysTo();
    @endphp

    {{-- every checklist editor and the status summaries below draw their chips from this --}}
    <script>window.pmoChecklistStatuses = @js($tagCatalog);</script>
    <div class="-mx-2 sm:-mx-3 lg:-mx-4 space-y-5" x-data="{ tab: '{{ $initialTab }}', remarkTask: null, remarkDept: null }" x-init="$watch('tab', (t) => keepTabInUrl(t, 'tasks'))">

        <x-closed-project-banner :project="$cabinet->project" />

        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                {{-- the cabinet's name large, its MO under it - as the project page (name, then SO); the bar above already
                     carries the MO (2026-12-03) --}}
                <h1 class="break-words text-xl font-semibold text-ae-navy">{{ $cabinet->cabinet_name ?: $cabinet->mo_label }}</h1>
                <div class="mt-1 flex flex-wrap items-center gap-2 text-sm text-slate-600">
                    @if ($cabinet->cabinet_name)<span class="font-bold tabular-nums text-slate-900">{{ $cabinet->mo_no }}</span>@endif
                    @if ($units->count() > 1)<span class="rounded-md bg-indigo-100 px-2 py-0.5 text-xs font-semibold text-indigo-800">#{{ $cabinet->unit_no }}/{{ $units->count() }}</span>@endif
                    <x-status-badge :status="$cabinet->status" id="cabinet-{{ $cabinet->id }}" />
                    @if ($cabinet->status !== \App\Models\Cabinet::STATUS_COMPLETED && $cabinet->days_remaining !== null && $cabinet->days_remaining < 0)
                        <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-red-700"><span class="h-1.5 w-1.5 rounded-full bg-red-500"></span>เลยกำหนด {{ abs($cabinet->days_remaining) }} วัน</span>
                    @endif
                </div>
            </div>
            <div class="flex shrink-0 flex-wrap items-center gap-2">
                @if ($units->count() > 6)
                    {{-- many cabinets on the MO (20 …): one menu rather than a row of buttons --}}
                    <label class="sr-only" for="mo-units">ตู้ของ {{ $cabinet->mo_no }}</label>
                    <select id="mo-units" onchange="if (this.value) window.location.href = this.value" class="rounded-lg border-slate-300 py-1.5 text-sm font-semibold">
                        @foreach ($units as $u)
                            <option value="{{ route('cabinets.show', $u) }}" @selected($u->id === $cabinet->id)>#{{ $u->unit_no }}/{{ $units->count() }} · {{ (int) $u->progress }}%</option>
                        @endforeach
                    </select>
                @elseif ($units->count() > 1)
                    <nav aria-label="ตู้ของ {{ $cabinet->mo_no }}" class="flex flex-wrap items-center gap-1">
                        @foreach ($units as $u)
                            <a href="{{ route('cabinets.show', $u) }}" @if ($u->id === $cabinet->id) aria-current="page" @endif
                               class="rounded-full px-3 py-1 text-sm font-semibold {{ $u->id === $cabinet->id ? 'bg-blue-600 text-white' : 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50' }}">#{{ $u->unit_no }} <span class="font-normal opacity-80">{{ (int) $u->progress }}%</span></a>
                        @endforeach
                    </nav>
                @endif
                @if ($siblings['count'] > 1)
                    <nav aria-label="ตู้อื่นในโครงการ" class="flex items-center gap-1.5">
                        @if ($siblings['prev'])
                            <a href="{{ route('cabinets.show', $siblings['prev']) }}" class="rounded-lg border border-slate-200 bg-white p-2 text-slate-600 hover:bg-slate-50" title="{{ $siblings['prev']->mo_label }}" aria-label="ตู้ก่อนหน้า: {{ $siblings['prev']->mo_label }}">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 18l-6-6 6-6"/></svg>
                            </a>
                        @endif
                        <span class="text-sm tabular-nums text-slate-500">ตู้ {{ $siblings['at'] }} / {{ $siblings['count'] }}</span>
                        @if ($siblings['next'])
                            <a href="{{ route('cabinets.show', $siblings['next']) }}" class="rounded-lg border border-slate-200 bg-white p-2 text-slate-600 hover:bg-slate-50" title="{{ $siblings['next']->mo_label }}" aria-label="ตู้ถัดไป: {{ $siblings['next']->mo_label }}">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 18l6-6-6-6"/></svg>
                            </a>
                        @endif
                    </nav>
                @endif
                @editplan
                <a href="{{ route('cabinets.edit', $cabinet) }}" class="btn btn-secondary">แก้ไขตู้</a>
                {{-- deleting moves the cabinet and its work to the trash: in the ⋯ menu, not beside แก้ไขตู้ (2026-12-03, as ลบโครงการ) --}}
                <div class="relative" x-data="{ menu: false }" @click.outside="menu = false" @keydown.escape="menu = false">
                    <button type="button" @click="menu = ! menu" :aria-expanded="menu" aria-haspopup="true" aria-label="เมนูเพิ่มเติม"
                            class="flex h-10 w-10 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-50">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg>
                    </button>
                    <div x-show="menu" x-cloak x-transition.opacity class="absolute right-0 z-30 mt-1 w-44 overflow-hidden rounded-xl border border-slate-200 bg-white p-1 text-sm shadow-xl">
                        <form method="POST" action="{{ route('cabinets.destroy', $cabinet) }}" data-confirm="ลบตู้ {{ $cabinet->mo_label }}?" data-confirm-body="Task / Sub Task / Checklist ทั้งหมดของตู้นี้จะย้ายไปถังขยะ Admin / PM กู้คืนได้" data-confirm-ok="ลบตู้">
                            @csrf @method('DELETE')
                            <button class="block w-full rounded-lg px-3 py-2 text-left font-medium text-red-600 hover:bg-red-50">ลบตู้</button>
                        </form>
                    </div>
                </div>
                @endeditplan
            </div>
        </div>

        <div class="tabs" role="tablist" aria-label="ส่วนของตู้">
            <button type="button" @click="tab = 'tasks'"
                    role="tab" :aria-selected="(tab === 'tasks').toString()" class="tab">งาน ({{ $allSubtasks->count() }})</button>
            @if ($parts['rows'])
            <button type="button" @click="tab = 'parts'"
                    role="tab" :aria-selected="(tab === 'parts').toString()" class="tab">อุปกรณ์ ({{ count($parts['rows']) }})</button>
            @endif
            <button type="button" @click="tab = 'remarks'; remarkTask = null"
                    role="tab" :aria-selected="(tab === 'remarks').toString()" class="tab">หมายเหตุ ({{ $remarks->count() }})</button>
            @if ($canComments)
            <button type="button" @click="tab = 'comment'"
                    role="tab" :aria-selected="(tab === 'comment').toString()" class="tab">ความคิดเห็น</button>
            <button type="button" @click="tab = 'activity'"
                    role="tab" :aria-selected="(tab === 'activity').toString()" class="tab">ประวัติการแก้ไข</button>
            @endif
        </div>

        @include('cabinets.partials._remarks', ['remarks' => $remarks])
        @if ($parts['rows'])
            @include('cabinets.partials._parts')
        @endif
        @if ($canComments)
        <div x-show="tab === 'comment'" x-cloak>
            <x-comment-thread :comments="$comments" note-route="cabinets.notes.store" :note-model="$cabinet"
                               title="ความคิดเห็น" subtitle="ความคิดเห็น/บันทึกของตู้นี้ เรียงล่าสุดก่อน" />
        </div>

        <div x-show="tab === 'activity'" x-cloak>
            <x-activity-tree :url="route('cabinets.activity-tree', $cabinet)" :export-url="auth()->user()->allows('page.export') ? route('cabinets.activity-export', $cabinet) : null" subtitle="ประวัติการเปลี่ยนแปลงทั้งหมดของตู้นี้ จัดกลุ่มตาม Task/Sub Task เรียงล่าสุดก่อน" />
        </div>
        @endif

        <div x-show="tab === 'tasks'" class="flex flex-wrap items-start gap-5">

            {{-- ===== cabinet facts ===== --}}
            <aside aria-label="ข้อมูลตู้" class="w-full space-y-4 lg:w-72 lg:shrink-0">
                <div class="card">
                    <div class="space-y-2 border-b border-slate-100 p-4">
                        <div class="flex items-baseline justify-between text-xs text-slate-500">
                            <span>ความคืบหน้าตู้</span>
                            <span>Checklist <span id="checklist-count-cabinet-{{ $cabinet->id }}">{{ $cabinet->checklist_counts['completed'] }}/{{ $cabinet->checklist_counts['total'] }}</span></span>
                        </div>
                        <div class="text-3xl font-bold leading-none text-ae-navy" id="progress-value-cabinet-{{ $cabinet->id }}">{{ $cabinet->progress }}%</div>
                        <x-progress-bar :value="$cabinet->progress" id="cabinet-{{ $cabinet->id }}" />
                    </div>
                    <dl class="grid grid-cols-[7.5rem_minmax(0,1fr)] gap-x-2 gap-y-1.5 border-b border-slate-100 p-4 text-sm">
                        <dt class="text-slate-500">กำหนดเสร็จ</dt>
                        <dd class="min-w-0 font-semibold text-slate-800" x-data>
                            {{ optional($cabinet->due_date)->thaiDate() ?? '-' }}
                            {{-- the narrow side card: chip and button on their own line, wrapping inside it --}}
                            @if ($dates['changes']->isNotEmpty() || ($canDates && $cabinet->due_date))
                                <span class="mt-1 flex flex-wrap gap-1">
                                    @if ($dates['rounds'])
                                        <button type="button" @click="$dispatch('open-modal', 'project-date-history')" class="max-w-full rounded-full bg-orange-100 px-2 py-0.5 text-left text-xs font-bold text-orange-800 hover:bg-orange-200"><span class="whitespace-nowrap">เลื่อน {{ $dates['rounds'] }} ครั้ง</span>@if ($dates['days']) <span class="whitespace-nowrap">{{ ($dates['days'] > 0 ? '+' : '').$dates['days'] }} วัน ›</span>@else ›@endif</button>
                                    @elseif ($dates['changes']->isNotEmpty())
                                        <button type="button" @click="$dispatch('open-modal', 'project-date-history')" class="text-xs font-semibold text-blue-700 hover:underline">ประวัติ ›</button>
                                    @endif
                                    @if ($canDates && $cabinet->due_date)
                                        <button type="button" @click="$dispatch('open-modal', 'project-dates')" class="btn btn-secondary btn-xs">เลื่อน / แก้วัน</button>
                                    @endif
                                </span>
                            @endif
                        </dd>
                        @if ($dates['rounds'] && $dates['firstDue'])
                            <dt class="text-slate-500">กำหนดเสร็จตอนแรก</dt><dd class="tabular-nums text-slate-500 line-through">{{ $dates['firstDue']->thaiDate() }}</dd>
                        @endif
                        <dt class="text-slate-500">คาดว่าจะเสร็จ</dt>
                        <dd class="font-semibold {{ $expectedLate ? 'text-red-700' : 'text-slate-800' }}">{{ optional($cabinet->expected_completion_date)->thaiDate() ?? '-' }}@if ($expectedLate) (+{{ $cabinet->due_date->diffInDays($cabinet->expected_completion_date) }} วัน)@endif</dd>
                        @if ($cabFat)
                            {{-- as the project page's table: the day, then days to it or its result (words, not the colour alone) --}}
                            <dt class="text-slate-500">วัน FAT</dt>
                            <dd class="min-w-0 text-slate-800">
                                <span class="font-semibold tabular-nums">{{ $cabFat->dateRange() }}</span>
                                @if ($cabFatDays !== null)
                                    <span class="text-xs font-semibold {{ $cabFatDays < 0 ? 'text-red-600' : ($cabFatDays <= 7 ? 'text-orange-600' : 'text-slate-500') }}">· {{ $cabFatDays < 0 ? 'เลย '.abs($cabFatDays).' วัน' : ($cabFatDays === 0 ? 'วันนี้' : $cabFatDays.' วัน') }}</span>
                                @else
                                    <span class="text-xs font-semibold {{ $cabFat->status === \App\Models\ProjectFat::FAILED ? 'text-red-600' : 'text-emerald-700' }}">· {{ $cabFat->statusLabel() }}</span>
                                @endif
                                <a href="{{ route('projects.show', $cabinet->project_id) }}#fat" class="mt-0.5 block text-xs font-semibold text-blue-700 hover:underline">{{ collect([$cabFat->round > 1 ? 'รอบที่ '.$cabFat->round : null, $cabFat->fat_time ? $cabFat->fat_time.' น.' : null, $cabFat->cabinet_ids ? count($cabFat->cabinet_ids).' ตู้' : 'ทุกตู้'])->filter()->implode(' · ') }} · <span class="whitespace-nowrap">ดู FAT ›</span></a>
                            </dd>
                        @endif
                        <dt class="text-slate-500">วันเริ่ม</dt><dd class="text-slate-800">{{ optional($cabinet->start_date)->thaiDate() ?? '-' }}</dd>
                        <dt class="text-slate-500">วันทำงาน</dt><dd class="text-slate-800">{{ $cabinet->total_working_days !== null ? $cabinet->total_working_days.' วัน (ไม่รวมเสาร์-อาทิตย์)' : '-' }}</dd>
                    </dl>
                    <dl class="grid grid-cols-[7.5rem_minmax(0,1fr)] gap-x-2 gap-y-1.5 p-4 text-sm">
                        <dt class="text-slate-500">ประเภทตู้</dt><dd class="font-semibold text-slate-800">{{ $cabinet->cabinet_type ?? '-' }}</dd>
                        <dt class="text-slate-500">ขนาดตู้</dt><dd class="text-slate-800">{{ $cabinet->size ?? '-' }}</dd>
                        <dt class="text-slate-500">จำนวน</dt><dd class="text-slate-800">{{ $cabinet->quantity }}</dd>
                        @if ($cabinet->description)
                            <dt class="text-slate-500">รายละเอียด</dt><dd class="text-slate-700">{{ $cabinet->description }}</dd>
                        @endif
                    </dl>
                </div>
                {{-- Settings > สีสถานะ Checklist: each status of the cabinet and how many items carry it (live, from the lists below);
                     a row filters the lists to it and scrolls to its first item --}}
                @if ($tagCatalog)
                    <div x-show="$store.checklistTags.tally().length" x-cloak class="card overflow-hidden"
                         x-data="{ showTag(id) {
                            this.tab = 'tasks';
                            window.dispatchEvent(new CustomEvent('checklist-tag-filter', { detail: { id } }));
                            const hit = Object.values(this.$store.checklistTags.lists).flat().find((i) => i.tags.includes(id));
                            this.$nextTick(() => {
                                const el = hit && document.getElementById('checklist-' + hit.id);
                                if (!el) return;
                                for (let d = el.closest('details'); d; d = d.parentElement.closest('details')) d.open = true;
                                el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            });
                         } }">
                        <p class="border-b border-slate-100 px-4 py-2.5 text-sm font-semibold text-slate-900">สถานะในตู้นี้</p>
                        <template x-for="t in $store.checklistTags.tally()" :key="t.id">
                            <button type="button" @click="showTag(t.id)" class="flex min-h-[44px] w-full items-center gap-2.5 border-b border-slate-50 px-4 text-left hover:bg-slate-50" :title="'แสดงเฉพาะรายการที่ติด ' + t.name">
                                <span class="h-2.5 w-2.5 shrink-0 rounded-full" :style="'background:' + t.dot"></span>
                                <span class="min-w-0 flex-1 truncate text-sm text-slate-900" x-text="t.name"></span>
                                <span class="text-sm font-bold tabular-nums text-slate-900" x-text="t.n + ' รายการ'"></span>
                            </button>
                        </template>
                    </div>
                @endif
                {{-- the latest remarks of the cabinet's work; all of them in the "หมายเหตุ" tab --}}
                @if ($remarks->isNotEmpty())
                    <div class="overflow-hidden rounded-xl border border-amber-200 bg-white shadow-sm">
                        <div class="flex items-center gap-1.5 bg-amber-50 px-4 py-2.5 text-sm font-semibold text-amber-900">
                            <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4h16v12H8l-4 4z"/><path stroke-linecap="round" d="M8 9h8M8 12h5"/></svg>
                            หมายเหตุ ({{ $remarks->count() }})
                            <button type="button" @click="tab = 'remarks'; remarkTask = null; window.scrollTo({ top: 0 })" class="ml-auto text-xs font-semibold text-blue-600 hover:underline">ดูทั้งหมด ›</button>
                        </div>
                        @foreach ($remarks->sortByDesc('at')->take(3) as $r)
                            <div class="border-t border-amber-100 px-4 py-2">
                                <p class="truncate text-xs text-slate-500" title="{{ $r['path'] }}">{{ $r['path'] }}</p>
                                <p class="whitespace-pre-line break-words text-sm text-slate-800">{{ \Illuminate\Support\Str::limit($r['text'], 140) }}</p>
                            </div>
                        @endforeach
                    </div>
                @endif
                <a href="{{ route('projects.show', [$cabinet->project, 'tab' => 'cabinets']) }}" class="block rounded-xl border border-slate-200 bg-white p-4 shadow-sm hover:border-slate-300">
                    <div class="text-xs text-slate-500">โครงการ {{ $cabinet->project->project_no }}</div>
                    <div class="font-bold text-ae-navy">{{ $cabinet->project->project_name }}</div>
                    <div class="mt-0.5 text-sm text-slate-600">{{ $cabinet->project->customer_name }}@if ($cabinet->project->due_date) · ส่งมอบ {{ $cabinet->project->due_date->thaiDate() }}@endif</div>
                    <div class="mt-1.5 text-sm font-semibold text-[#0F4C81]">กลับไปหน้าโครงการ</div>
                </a>
            </aside>

            {{-- ===== the work list: one card per task (open / close), its sub tasks inside, each opening its checklist ===== --}}
            <div class="min-w-0 flex-1 basis-[32rem] space-y-4">
                @if ($cabinet->tasks->isEmpty() && ! auth()->user()->canSeeAllWork())
                    <x-card><x-empty-state compact icon="task" title="ตู้นี้ยังไม่มีงานของแผนกคุณ" /></x-card>
                @endif
                @foreach ($cabinet->tasks as $task)
                    <x-card class="!p-0 scroll-mt-20" id="task-card-{{ $task->id }}">
                        {{-- a Task all done starts folded (2026-12-02): the work still to do comes up without scrolling past it;
                             a link to one of its Sub Tasks unfolds it (linkedSubtask, cabinet-page.js) --}}
                        <details @if ($task->progress < 100) open @endif class="group">
                            <summary class="list-none cursor-pointer px-5 py-4 flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                                <div class="flex flex-wrap items-center gap-3 min-w-0">
                                    <svg class="w-4 h-4 text-slate-400 shrink-0 transition-transform group-open:rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" /></svg>
                                    <h3 class="font-semibold text-slate-900">{{ $task->name }}</h3>
                                    @if ($tagCatalog)
                                        {{-- its items' statuses, added up (only the ones it has) --}}
                                        <template x-for="t in $store.checklistTags.tally(@js($task->subtasks->pluck('id')->values()))" :key="t.id">
                                            <span class="inline-flex h-6 items-center gap-1.5 rounded-full px-2 text-xs font-semibold" :style="'background:' + t.bg + ';color:' + t.fg" :title="t.name + ' ' + t.n + ' รายการ'">
                                                <span class="h-2 w-2 rounded-full" :style="'background:' + t.dot"></span><span x-text="t.name + ' ' + t.n"></span></span>
                                        </template>
                                    @endif
                                    @if ($n = $remarks->where('taskId', $task->id)->count())
                                        <button type="button" @click.stop.prevent="remarkTask = {{ $task->id }}; tab = 'remarks'; window.scrollTo({ top: 0 })"
                                                class="inline-flex items-center gap-1 rounded-full border border-amber-300 bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-800 hover:bg-amber-100"
                                                title="ดูหมายเหตุของงานนี้" aria-label="หมายเหตุ {{ $n }} รายการ ของ {{ $task->name }}">
                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4h16v12H8l-4 4z"/></svg>{{ $n }}
                                        </button>
                                    @endif
                                    <x-status-badge :status="$task->status" id="task-{{ $task->id }}" />
                                    @if ($task->start_date)
                                        <span class="text-xs text-slate-500 whitespace-nowrap">เริ่ม <span class="font-semibold text-slate-800 tabular-nums">{{ $task->start_date->thaiDate() }}</span></span>
                                    @endif
                                    @if ($task->due_date)
                                        <span class="text-xs text-slate-500 whitespace-nowrap">จบ <span class="font-semibold text-slate-800 tabular-nums">{{ $task->due_date->thaiDate() }}</span></span>
                                        @if ($task->status !== \App\Models\CabinetTask::STATUS_COMPLETED)
                                            <span class="text-xs font-medium px-1.5 py-0.5 rounded whitespace-nowrap {{ $task->days_remaining < 0 ? 'bg-red-100 text-red-700' : ($task->days_remaining <= 3 ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-500') }}">
                                                {{ $task->days_remaining >= 0 ? 'เหลือ '.$task->days_remaining.' วัน' : 'เลยกำหนด '.abs($task->days_remaining).' วัน' }}
                                            </span>
                                        @endif
                                    @endif
                                    @editplan
                                    {{-- แก้ไข as a grey pencil (2026-12-03): the work's name reads first --}}
                                    <button type="button" x-data @click.stop.prevent="$dispatch('open-modal', 'edit-task-{{ $task->id }}')" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500" title="แก้ไข Task" aria-label="แก้ไข Task {{ $task->name }}"><svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg></button>
                                    @endeditplan
                                </div>
                                <div class="w-full sm:w-52 sm:shrink-0">
                                    <div class="flex items-center justify-end gap-2 mb-1">
                                        <span class="text-sm font-bold text-slate-800" id="progress-value-task-{{ $task->id }}">{{ $task->progress }}%</span>
                                        <span class="badge gap-1 text-blue-700 bg-blue-50">
                                            <span id="checklist-count-task-{{ $task->id }}">{{ $task->checklist_counts['completed'] }}/{{ $task->checklist_counts['total'] }}</span> Checklists
                                        </span>
                                    </div>
                                    <x-progress-bar :value="$task->progress" size="sm" id="task-{{ $task->id }}" />
                                </div>
                            </summary>

                            <div class="border-t border-slate-100 divide-y divide-slate-100">
                                @forelse ($task->subtasks as $subtask)
                                    {{-- opens by itself when a link points at it (alerts, notifications: #subtask-{id}; สรุปงาน: #goto-subtask-{id}) --}}
                                    <details class="pl-12 pr-5 py-3 border-l-2 border-slate-100 ml-5 scroll-mt-20" id="subtask-{{ $subtask->id }}"
                                             x-data="linkedSubtask({{ $subtask->id }})">
                                        <summary class="list-none cursor-pointer flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 sm:min-w-[22rem] flex-1" data-status-menu>
                                                {{-- the one a link from สรุปงาน came to: marked for a few seconds --}}
                                                <span x-show="marked" x-cloak x-transition.opacity.duration.500ms class="relative inline-flex h-6 w-6 shrink-0 items-center justify-center" title="หัวข้อที่ลิงก์มา">
                                                    <span class="absolute inset-0 rounded-full bg-blue-600 opacity-75 motion-safe:animate-ping"></span>
                                                    <span class="relative inline-flex h-6 w-6 items-center justify-center rounded-full bg-blue-600 text-white">
                                                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                                                    </span>
                                                    <span class="sr-only">หัวข้อที่ลิงก์มา</span>
                                                </span>
                                                <span class="text-sm font-medium text-slate-800 min-w-[10rem] max-w-xs">{{ $subtask->name }}</span>
                                                {{-- the status badge opens the work-status menu (in _assignment: data-status-menu-panel); เริ่มงาน / เสร็จงาน live there instead of as buttons --}}
                                                <button type="button" class="inline-flex items-center gap-0.5 rounded-full focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                                                        data-status-menu-toggle aria-haspopup="menu" aria-expanded="false" title="อัปเดตสถานะงาน">
                                                    {{-- the work's one status (SubtaskAssignmentRules::work_status_*), kept live by applyAssignment (assignment.js) --}}
                                                    <span id="work-status-{{ $subtask->id }}" class="badge badge-status {{ $subtask->work_status_class }}">{{ $subtask->work_status_label }}</span>
                                                    <span class="text-xs text-slate-500" aria-hidden="true">▾</span>
                                                </button>
                                                {{-- a click here must not fold the Sub Task, but must still reach the page's handler (รับงาน / เริ่มงาน, _assignment-scripts): prevent, never stop --}}
                                                <div class="flex flex-wrap items-center gap-2" data-assignment="{{ $subtask->id }}" data-no-step-bar @click="$event.preventDefault()">
                                                    @include('cabinets.partials._assignment', ['subtask' => $subtask, 'departments' => $departments, 'stepBar' => false])
                                                </div>
                                                @if ($subtask->start_date)
                                                    <span class="text-xs text-slate-500 whitespace-nowrap">เริ่ม <span class="font-semibold text-slate-800 tabular-nums">{{ $subtask->start_date->thaiDate() }}</span></span>
                                                @endif
                                                @if ($subtask->due_date)
                                                    <span class="text-xs text-slate-500 whitespace-nowrap">จบ <span class="font-semibold text-slate-800 tabular-nums">{{ $subtask->due_date->thaiDate() }}</span></span>
                                                    @if ($subtask->status !== \App\Models\CabinetSubtask::STATUS_COMPLETED)
                                                        <span class="text-xs font-medium px-1.5 py-0.5 rounded whitespace-nowrap {{ $subtask->days_remaining < 0 ? 'bg-red-100 text-red-700' : ($subtask->days_remaining <= 3 ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-500') }}">
                                                            {{ $subtask->days_remaining >= 0 ? 'เหลือ '.$subtask->days_remaining.' วัน' : 'เลยกำหนด '.abs($subtask->days_remaining).' วัน' }}
                                                        </span>
                                                    @endif
                                                @endif
                                            </div>
                                            <div class="flex flex-wrap items-center gap-3">
                                                <div class="w-full sm:w-44">
                                                    <div class="flex items-center justify-end gap-2 mb-1">
                                                        <span class="text-sm font-bold text-slate-800" id="progress-value-subtask-{{ $subtask->id }}">{{ $subtask->progress }}%</span>
                                                        <span class="badge gap-1 text-blue-700 bg-blue-50">
                                                            <span id="checklist-count-subtask-{{ $subtask->id }}">{{ $subtask->checklists->where('is_completed', true)->count() }}/{{ $subtask->checklists->count() }}</span> Checklists
                                                        </span>
                                                    </div>
                                                    <x-progress-bar :value="$subtask->progress" size="sm" id="subtask-{{ $subtask->id }}" />
                                                </div>
                                                @editplan
                                                <button type="button" x-data @click.stop.prevent="$dispatch('open-modal', 'edit-subtask-{{ $subtask->id }}')" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500" title="แก้ไข Sub Task" aria-label="แก้ไข Sub Task {{ $subtask->name }}"><svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg></button>
                                                @endeditplan
                                            </div>
                                            {{-- the Sub Task's remark, seen at once (it was only in the edit window) --}}
                                            @if (filled($subtask->remark))
                                                <div class="flex basis-full gap-1.5 rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-1.5 text-sm leading-relaxed text-amber-900">
                                                    <span aria-hidden="true">📝</span>
                                                    <span class="min-w-0 whitespace-pre-line break-words">{{ $subtask->remark }}@editplan <button type="button" x-data @click.stop.prevent="$dispatch('open-modal', 'edit-subtask-{{ $subtask->id }}')" class="ml-1 text-xs font-semibold text-blue-600 hover:underline">แก้ไข</button>@endeditplan</span>
                                                </div>
                                            @endif
                                            {{-- its checklist items' remarks, seen without opening it (all of them: the "หมายเหตุ" tab) --}}
                                            @php $itemRemarks = $subtask->checklists->filter(fn ($c) => filled($c->remark))->sortBy('sequence'); @endphp
                                            @if ($itemRemarks->isNotEmpty())
                                                <div class="basis-full rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-1.5 text-sm leading-relaxed text-amber-900" x-data="{ all: false }">
                                                    <p class="text-xs font-semibold text-amber-800">หมายเหตุในรายการ ({{ $itemRemarks->count() }})</p>
                                                    <ul class="mt-0.5 space-y-0.5">
                                                        @foreach ($itemRemarks->values() as $i => $item)
                                                            <li class="break-words" @if ($i >= 5) x-show="all" x-cloak @endif><span class="font-medium">{{ $item->name }}:</span> <span class="whitespace-pre-line">{{ $item->remark }}</span></li>
                                                        @endforeach
                                                    </ul>
                                                    {{-- the first 5; the rest open here (a click in the row would otherwise open / close the Sub Task) --}}
                                                    @if ($itemRemarks->count() > 5)
                                                        <button type="button" @click.stop.prevent="all = !all" :aria-expanded="all" class="mt-0.5 text-xs font-semibold text-blue-600 hover:underline"
                                                                x-text="all ? 'ย่อ ▴' : 'แสดงอีก {{ $itemRemarks->count() - 5 }} รายการ ▾'">แสดงอีก {{ $itemRemarks->count() - 5 }} รายการ ▾</button>
                                                    @endif
                                                </div>
                                            @endif
                                        </summary>

                                        @if ($canPair)
                                            <x-pair-picker class="mt-3 ml-7" :url="route('cabinet-subtasks.pairs', $subtask)" :can-edit="true" :chips="false" :reload="true"
                                                           :chosen="$subtaskView[$subtask->id]['pairChosen']"
                                                           :options="$pairOptions->where('id', '!=', $subtask->id)->values()"
                                                           hint="เลือก Sub Task ที่จะเทียบ Checklist ด้วย (เฉพาะตู้นี้ · เทมเพลตไม่เปลี่ยน)" />
                                        @endif
                                        {{-- the one checklist editor: tick, edit in place, add many / paste from Excel, select to move / copy / delete, undo --}}
                                        <x-checklist-editor kind="subtask" :owner="$subtask" class="mt-3 ml-7"
                                                            :items="$subtaskView[$subtask->id]['items']"
                                                            :editable="$subtask->isChecklistEditableBy(auth()->user())"
                                                            :tickable="$subtask->tickWouldAccept(auth()->user())"
                                                            :date-label="$subtaskView[$subtask->id]['dateLabel']"
                                                            :linked="$subtaskView[$subtask->id]['linked']"
                                                            :receivers="$subtaskView[$subtask->id]['receivers']" />
                                    </details>
                                @empty
                                    <p class="px-5 py-4 text-sm text-slate-400">ยังไม่มี Sub Task</p>
                                @endforelse
                                @if ($canBuild)
                                    <div class="ml-5 py-3 pl-12 pr-5" x-data="{ open: false }">
                                        <button type="button" x-show="!open" @click="open = true; $nextTick(() => $refs.name.focus())" class="btn btn-secondary btn-sm border-dashed text-blue-600">+ เพิ่ม Sub Task</button>
                                        <form x-show="open" x-cloak method="POST" action="{{ route('cabinet-subtasks.store', $task) }}" data-add-inline="subtask" class="flex flex-wrap items-end gap-2">
                                            @csrf
                                            <div class="min-w-[14rem] flex-1">
                                                <x-input-label value="ชื่อ Sub Task" class="text-xs" />
                                                <x-text-input name="name" x-ref="name" class="mt-1 block w-full text-sm" maxlength="255" required @keydown.escape="open = false" />
                                            </div>
                                            <div>
                                                <x-input-label value="ส่งให้แผนก (ไม่บังคับ)" class="text-xs" />
                                                <select name="department_id" class="mt-1 block rounded-lg border-slate-300 text-sm">
                                                    <option value="">— ยังไม่ส่ง —</option>
                                                    @foreach ($departments->where('is_active', true) as $d)
                                                        <option value="{{ $d->id }}">{{ $d->name }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <button class="btn btn-primary">เพิ่ม</button>
                                            <button type="button" @click="open = false" class="px-2 py-2 text-sm font-medium text-slate-500">ยกเลิก</button>
                                        </form>
                                    </div>
                                @endif
                            </div>
                        </details>
                    </x-card>
                @endforeach
                @if ($canBuild)
                    <div x-data="{ open: false }">
                        <button type="button" x-show="!open" @click="open = true; $nextTick(() => $refs.name.focus())" class="btn btn-secondary border-dashed">+ เพิ่ม Task</button>
                        <form x-show="open" x-cloak method="POST" action="{{ route('cabinet-tasks.store', $cabinet) }}" data-add-inline="task" class="card flex flex-wrap items-end gap-2 p-4">
                            @csrf
                            <div class="min-w-[14rem] flex-1">
                                <x-input-label value="ชื่อ Task" class="text-xs" />
                                <x-text-input name="name" x-ref="name" class="mt-1 block w-full text-sm" maxlength="255" placeholder="เช่น QC / แพ็กสินค้า" required @keydown.escape="open = false" />
                            </div>
                            <button class="btn btn-primary">เพิ่ม</button>
                            <button type="button" @click="open = false" class="px-2 py-2 text-sm font-medium text-slate-500">ยกเลิก</button>
                            <p class="w-full text-xs text-slate-400">เพิ่มเฉพาะตู้นี้ · เทมเพลตไม่เปลี่ยน · แล้วเพิ่ม Sub Task ใน Task ใหม่ได้เลย</p>
                        </form>
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- the ผู้รับผิดชอบ list of every Sub Task's edit window: once for the page (it was written into each one) --}}
    <template id="cabinet-user-options">@foreach ($users as $user)<option value="{{ $user->id }}">{{ $user->name }}</option>@endforeach</template>
    @foreach ($cabinet->tasks as $task)
        <div data-edit-modal="task-{{ $task->id }}">
        <x-modal panel lazy :name="'edit-task-'.$task->id" :show="old('task_id') == $task->id">
            <form method="POST" action="{{ route('cabinet-tasks.update', $task) }}" class="p-6">
                @csrf @method('PUT')
                <input type="hidden" name="task_id" value="{{ $task->id }}">
                <h3 class="text-base font-semibold text-slate-900 mb-4">แก้ Task — {{ $task->name }}</h3>
                <div class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <x-input-label value="วันเริ่ม" />
                            <input type="date" name="start_date"
                                   value="{{ old('task_id') == $task->id ? old('start_date') : optional($task->start_date)->format('Y-m-d') }}"
                                   class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                        </div>
                        <div>
                            <x-input-label value="วันครบกำหนด" />
                            <input type="date" name="due_date"
                                   value="{{ old('task_id') == $task->id ? old('due_date') : optional($task->due_date)->format('Y-m-d') }}"
                                   class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                            @error('due_date')
                                <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                    <div>
                        <x-input-label value="หมายเหตุ" />
                        <textarea name="remark" rows="2" class="mt-1 block w-full rounded-lg border-slate-300 text-sm">{{ $task->remark }}</textarea>
                    </div>
                </div>
                <div class="panel-foot mt-6 flex items-center justify-end gap-3">
                    {{-- submits the separate delete form below (a form cannot sit inside another) --}}
                    @editplan
                    <button type="submit" form="delete-task-{{ $task->id }}" class="mr-auto px-3 py-2 text-sm font-medium text-red-600 hover:underline">ลบ Task นี้</button>
                    @endeditplan
                    <button type="button" x-data @click="$dispatch('close-modal', 'edit-task-{{ $task->id }}')" class="px-4 py-2 text-sm font-medium text-slate-600">ยกเลิก</button>
                    <button type="submit" class="btn btn-primary">บันทึก</button>
                </div>
            </form>
            @editplan
            @php
                $taken = $task->subtasks->whereIn('assignment_status', [\App\Models\CabinetSubtask::ASSIGNMENT_ACCEPTED, \App\Models\CabinetSubtask::ASSIGNMENT_IN_PROGRESS, \App\Models\CabinetSubtask::ASSIGNMENT_COMPLETED])->count();
                $ask = 'ลบ Task "'.$task->name.'" ของตู้นี้ พร้อม Sub Task '.$task->subtasks->count().' งาน และ Checklist '.$task->subtasks->sum(fn ($s) => $s->checklists->count()).' รายการ?'
                    .($taken ? "\n\nมี ".$taken.' งานที่แผนกรับงานแล้ว — งานนั้นจะหายจากหน้าของแผนกด้วย' : '')
                    ."\n\nกู้คืนได้จากถังขยะ · เทมเพลตไม่เปลี่ยน";
            @endphp
            <form id="delete-task-{{ $task->id }}" method="POST" action="{{ route('cabinet-tasks.destroy', $task) }}" data-confirm="{{ $ask }}" data-confirm-ok="ลบ Task" class="hidden">
                @csrf @method('DELETE')
            </form>
            @endeditplan
        </x-modal>
        </div>

        @foreach ($task->subtasks as $subtask)
            <div data-edit-modal="subtask-{{ $subtask->id }}">
            <x-modal panel lazy :name="'edit-subtask-'.$subtask->id" :show="old('subtask_id') == $subtask->id">
                <form method="POST" action="{{ route('cabinet-subtasks.update', $subtask) }}" class="p-6">
                    @csrf @method('PUT')
                    <input type="hidden" name="subtask_id" value="{{ $subtask->id }}">
                    <h3 class="text-base font-semibold text-slate-900 mb-4">แก้ Sub Task — {{ $subtask->name }}</h3>
                    @error('due_date')
                        <p class="text-xs text-red-600 mb-3">{{ $message }}</p>
                    @enderror
                    <div class="space-y-4">
                        <div>
                            <x-input-label value="สถานะ" />
                            <select name="status" class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                                @foreach ($subtaskStatuses as $key => $label)
                                    <option value="{{ $key }}" @selected($subtask->status === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <p class="text-xs text-slate-400 mt-1">Progress คำนวณจาก Checklist อัตโนมัติ สถานะจะอัปเดตตามเปอร์เซ็นต์ เว้นแต่ตั้งเป็น On Hold</p>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <x-input-label value="แผนก" />
                                {{-- Disabled once the department has accepted the work (backend rejects a change anyway), or if this user can't dispatch work - disabled fields aren't submitted either way. --}}
                                <select name="department_id" data-modal-department="{{ $subtask->id }}" @disabled($subtask->is_department_locked || ! auth()->user()?->canDispatchWork())
                                        @if ($subtask->is_department_locked) title="ไม่สามารถเปลี่ยนแผนกได้ เนื่องจากแผนกรับงานแล้ว"
                                        @elseif (! auth()->user()?->canDispatchWork()) title="เฉพาะผู้ดูแลระบบ (Admin) หรือ Project Manager เท่านั้นที่มีสิทธิ์เปลี่ยนแผนก" @endif
                                        class="mt-1 block w-full rounded-lg border-slate-300 text-sm disabled:bg-slate-100 disabled:text-slate-500 disabled:cursor-not-allowed">
                                    <option value="">-</option>
                                    @foreach ($departments as $department)
                                        <option value="{{ $department->id }}" @selected($subtask->department_id == $department->id)>{{ $department->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <x-input-label value="ผู้รับผิดชอบ" />
                                {{-- everyone's names written once for the page (#cabinet-user-options), copied in here --}}
                                <select name="owner_id" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"
                                        x-data x-init="$el.insertAdjacentHTML('beforeend', document.getElementById('cabinet-user-options').innerHTML); $el.value = @js((string) ($subtask->owner_id ?? ''))">
                                    <option value="">-</option>
                                </select>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-[1fr_1fr_6rem] gap-3" data-span>
                            <div>
                                <x-input-label value="วันเริ่ม" />
                                <input type="date" name="start_date" data-span-start
                                       value="{{ old('subtask_id') == $subtask->id ? old('start_date') : optional($subtask->start_date)->format('Y-m-d') }}"
                                       class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                                <p class="text-xs text-slate-400 mt-1">ว่าง + ใส่จำนวนวัน = เริ่มวันนี้</p>
                            </div>
                            <div>
                                <x-input-label value="วันครบกำหนด" />
                                <input type="date" name="due_date" data-span-due
                                       value="{{ old('subtask_id') == $subtask->id ? old('due_date') : optional($subtask->due_date)->format('Y-m-d') }}"
                                       class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                                <p class="text-xs text-slate-400 mt-1">วันที่ต้องทำงานย่อยนี้ให้เสร็จ</p>
                            </div>
                            <div>
                                <x-input-label value="จำนวนวัน" />
                                <input type="number" min="1" max="999" inputmode="numeric" data-span-days aria-label="จำนวนวันทำงาน"
                                       value="{{ $subtaskView[$subtask->id]['workingDays'] }}"
                                       class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                                <p class="text-xs text-slate-400 mt-1">วันทำงาน</p>
                            </div>
                        </div>
                        <div>
                            <x-input-label value="หมายเหตุ" />
                            <textarea name="remark" rows="2" class="mt-1 block w-full rounded-lg border-slate-300 text-sm">{{ $subtask->remark }}</textarea>
                        </div>
                    </div>
                    <div class="panel-foot mt-6 flex items-center justify-end gap-3">
                        @editplan
                        <button type="submit" form="delete-subtask-{{ $subtask->id }}" class="mr-auto px-3 py-2 text-sm font-medium text-red-600 hover:underline">ลบ Sub Task นี้</button>
                        @endeditplan
                        <button type="button" x-data @click="$dispatch('close-modal', 'edit-subtask-{{ $subtask->id }}')" class="px-4 py-2 text-sm font-medium text-slate-600">ยกเลิก</button>
                        <button type="submit" class="btn btn-primary">บันทึก</button>
                    </div>
                </form>
                @editplan
                @php
                    $ask = 'ลบ Sub Task "'.$subtask->name.'" ของตู้นี้ พร้อม Checklist '.$subtask->checklists->count().' รายการ?'
                        .(in_array($subtask->assignment_status, [\App\Models\CabinetSubtask::ASSIGNMENT_ACCEPTED, \App\Models\CabinetSubtask::ASSIGNMENT_IN_PROGRESS, \App\Models\CabinetSubtask::ASSIGNMENT_COMPLETED], true)
                            ? "\n\nแผนก ".($subtask->department?->name ?? '-').' รับงานนี้แล้ว — งานจะหายจากหน้าของแผนกด้วย' : '')
                        ."\n\nกู้คืนได้จากถังขยะ · เทมเพลตไม่เปลี่ยน";
                @endphp
                <form id="delete-subtask-{{ $subtask->id }}" method="POST" action="{{ route('cabinet-subtasks.destroy', $subtask) }}" data-confirm="{{ $ask }}" data-confirm-ok="ลบ Sub Task" class="hidden">
                    @csrf @method('DELETE')
                </form>
                @endeditplan
            </x-modal>
            </div>
        @endforeach
    @endforeach

    {{-- เลื่อน / แก้วัน of this cabinet: its history and (Admin / PM) the form --}}
    @include('projects.partials._dates', ['subject' => $cabinet])

    @push('scripts')
    {{-- เริ่มงาน / เสร็จงาน are in the status badge's menu on this page, so the row keeps only รับงาน / ไม่รับงาน;
         the status itself is the menu's button, so the row's own copy of it is not shown twice --}}
    <style>[data-status-menu] .assignment-step-button, [data-status-menu] [data-assignment-status] { display: none; }</style>
    {{-- the page's values for resources/js/cabinet-page.js --}}
    <script>window.pmoCabinetPage = @js([
        'liveUrl' => route('cabinets.checklists-live', $cabinet),
        'version' => $checklistVersion,
        'cabinetId' => $cabinet->id,
        'newSubtask' => session('new_subtask'),
        'newTask' => session('new_task'),
    ]);</script>
    @endpush
</x-app-layout>
