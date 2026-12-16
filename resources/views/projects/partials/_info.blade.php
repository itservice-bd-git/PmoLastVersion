{{-- The project page's ภาพรวม tab (2026-12-03): สถานะโครงการ, FAT and การจัดส่ง in one row (_summary), what needs
     following up, and the cabinet / MO table. The project's fields are in its left column (_spine). Data from
     App\Services\ProjectOverview ($overview). --}}
@php
    $s = $overview['summary'];
    $tones = [
        'red' => ['btn' => 'text-red-600', 'ring' => 'ring-red-200', 'dot' => 'bg-red-500'],
        'orange' => ['btn' => 'text-orange-600', 'ring' => 'ring-orange-200', 'dot' => 'bg-orange-500'],
        'blue' => ['btn' => 'text-blue-600', 'ring' => 'ring-blue-200', 'dot' => 'bg-blue-500'],
        'gray' => ['btn' => 'text-slate-600', 'ring' => 'ring-slate-200', 'dot' => 'bg-slate-400'],
    ];
    $alerts = collect($overview['alerts']);
    $quiet = $alerts->where('count', 0)->pluck('title');
@endphp

<div class="space-y-4" x-data="pmoProjectInfo(@js($overview['rows']))" @keydown.escape.window="alert = null">

    {{-- ===== 1. สถานะโครงการ · FAT · การจัดส่ง ===== --}}
    @include('projects.partials._summary')

    {{-- work whose checklist is all ticked but never closed (ticked for the department): one line; "ดูทั้งหมด" opens the
         list and the button that closes them in one go, then the project can close --}}
    @if ($overview['ticked'])
        <section aria-label="Checklist ครบแต่ยังไม่ได้ปิดงาน" class="rounded-xl bg-orange-50" x-data="{ list: false }">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2 py-2 pl-3 pr-2">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-orange-600 text-white" aria-hidden="true">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" viewBox="0 0 24 24"><path d="M12 8v5M12 16.5h.01"/></svg></span>
                <p class="min-w-0 flex-1 text-sm text-orange-950">Checklist ครบแล้วแต่ยังไม่ได้ปิดใบงาน <b class="text-orange-800">{{ count($overview['ticked']) }} รายการ</b></p>
                <button type="button" @click="list = ! list" :aria-expanded="list" aria-controls="ticked-list"
                        class="rounded-lg bg-white px-3 py-1.5 text-xs font-semibold text-orange-800 hover:bg-orange-100" x-text="list ? 'ซ่อน' : 'ดูทั้งหมด'">ดูทั้งหมด</button>
            </div>
            <div id="ticked-list" x-show="list" x-cloak class="flex flex-wrap items-start gap-x-4 gap-y-2 border-t border-orange-200/70 px-4 py-3">
                <div class="min-w-0 flex-1">
                    <p class="text-sm text-orange-900">แผนกยังไม่ได้กดรับงาน / เสร็จงาน (เช่น มีคนติ๊กแทน) · ปิดงานเหล่านี้แล้วจึงปิดโครงการได้</p>
                    <ul class="mt-1.5 flex flex-wrap gap-1.5 text-xs">
                        @foreach (array_slice($overview['ticked'], 0, 8) as $t)
                            <li class="rounded-full bg-white px-2 py-0.5 text-orange-950 ring-1 ring-orange-200">{{ $t['mo'] }} · {{ $t['name'] }} · {{ $t['dept'] }} <span class="text-orange-800">({{ $t['state'] }})</span></li>
                        @endforeach
                        @if (count($overview['ticked']) > 8)<li class="px-1 py-0.5 text-orange-900">และอีก {{ count($overview['ticked']) - 8 }} งาน</li>@endif
                    </ul>
                </div>
                <form method="POST" action="{{ route('projects.finish-ticked', $project) }}" data-confirm="ปิดงาน {{ count($overview['ticked']) }} งานที่ติ๊กครบแล้ว แทนแผนก?" data-confirm-body="รับงาน → เริ่มงาน → เสร็จงาน บันทึกว่าทำแทนโดยคุณ" data-confirm-ok="ปิดงานแทนแผนก">
                    @csrf
                    <button class="btn btn-warning">ปิดงานเหล่านี้ (ทำแทนแผนก)</button>
                </form>
            </div>
        </section>
    @endif

    {{-- every department's work is done: Admin / PM are asked to close the project (Completed locks it, so never automatic) --}}
    @if ($ready = $overview['readyToClose'])
        <section aria-label="งานครบทุกแผนกแล้ว" class="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3">
            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-emerald-600 text-white" aria-hidden="true">✓</span>
            <div class="min-w-0 flex-1">
                <p class="font-bold text-emerald-900">งานครบทุกแผนกแล้ว ({{ $ready['done'] }} งาน) · ปิดโครงการเป็น Completed ได้</p>
                <p class="text-sm text-emerald-800">ปิดแล้วจะแก้งานและ Checklist ไม่ได้ จนกว่าจะเปลี่ยนสถานะกลับ
                    @if ($ready['unassigned'])<span class="font-semibold"> · ยังมีงานที่ไม่ได้จ่าย {{ $ready['unassigned'] }} งาน</span>@endif
                    @if ($ready['fat'])<span class="font-semibold"> · {{ $ready['fat'] }}</span>@endif
                </p>
            </div>
            <form method="POST" action="{{ route('projects.complete', $project) }}" data-confirm="ปิดโครงการ {{ $project->project_no }} เป็น Completed?" data-confirm-body="หลังปิดจะแก้งานและ Checklist ไม่ได้ จนกว่าจะเปลี่ยนสถานะกลับ" data-confirm-ok="ปิดโครงการ">
                @csrf
                <button class="btn btn-success">ปิดโครงการ</button>
            </form>
        </section>
    @endif

    {{-- วัน FAT: the latest round, its history, and (Admin / PM) the form --}}
    @include('projects.partials._dates', ['subject' => $project])
    @include('projects.partials._fat')
    @include('projects.partials._delivery')

    {{-- ===== 2. what needs following up: worded chips, each opening a short list; the empty ones are listed quietly ===== --}}
    <section aria-label="เรื่องที่ต้องตาม" class="flex flex-wrap items-center gap-2" @click.outside="alert = null">
        <span class="mr-1 text-sm font-bold text-slate-600">ต้องตาม</span>
        @foreach ($alerts->where('count', '>', 0) as $a)
            @php $t = $tones[$a['tone']]; @endphp
            <div class="relative">
                <button type="button" @click="alert = alert === '{{ $a['key'] }}' ? null : '{{ $a['key'] }}'"
                        :aria-expanded="alert === '{{ $a['key'] }}'" aria-controls="alert-{{ $a['key'] }}"
                        class="inline-flex min-h-9 items-center gap-2 rounded-full border border-slate-200 bg-white py-1 pl-3 pr-2.5 text-sm text-slate-700 shadow-sm hover:border-slate-400"
                        :class="alert === '{{ $a['key'] }}' && 'ring-2 {{ $t['ring'] }}'">
                    <span class="h-2 w-2 rounded-full {{ $t['dot'] }}"></span>
                    <strong class="tabular-nums {{ $t['btn'] }}">{{ $a['count'] }}</strong>{{ $a['title'] }}
                    <svg class="h-3 w-3 opacity-60" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                </button>
                <div id="alert-{{ $a['key'] }}" x-show="alert === '{{ $a['key'] }}'" x-cloak x-transition.opacity
                     class="absolute left-0 z-30 mt-2 w-[min(22rem,calc(100vw-2rem))] overflow-hidden rounded-xl border border-slate-200 bg-white text-sm shadow-xl">
                    <div class="flex items-center gap-2 border-b border-slate-100 px-4 py-2.5 font-semibold text-slate-800"><span class="h-2 w-2 rounded-full {{ $t['dot'] }}"></span>{{ $a['title'] }} ({{ $a['count'] }})</div>
                    <ul class="max-h-72 divide-y divide-slate-50 overflow-y-auto">
                        @foreach ($a['items'] as $item)
                            <li>
                                <a href="{{ $item['url'] }}" class="flex items-start justify-between gap-3 px-4 py-2 hover:bg-slate-50 focus:bg-slate-50 focus:outline-none">
                                    <span class="min-w-0">
                                        <span class="flex items-center gap-1.5 font-medium text-slate-800">@if ($item['color'])<span class="h-2 w-2 shrink-0 rounded-full" style="background: {{ $item['color'] }}"></span>@endif<span class="truncate">{{ $item['label'] }}</span></span>
                                        <span class="block truncate text-xs text-slate-500">{{ $item['sub'] }}</span>
                                    </span>
                                    @if ($item['note'])<span class="shrink-0 whitespace-nowrap text-xs font-semibold {{ $t['btn'] }}">{{ $item['note'] }}</span>@endif
                                </a>
                            </li>
                        @endforeach
                        @foreach ($a['departments'] ?? [] as $d)
                            <li class="flex items-center justify-between gap-3 px-4 py-2">
                                <span class="min-w-0">
                                    <span class="flex items-center gap-1.5 font-medium text-slate-800"><span class="h-2 w-2 shrink-0 rounded-full" style="background: {{ $d['color'] }}"></span><span class="truncate">{{ $d['name'] }}</span></span>
                                    <span class="block text-xs text-slate-500">รอรับ {{ $d['count'] }} งาน · นานสุด {{ $d['days'] }} วัน</span>
                                </span>
                                @if ($overview['canDispatch'])
                                    <button type="button" onclick="pmoRemind('{{ route('cabinet-subtasks.remind') }}', @js($d['ids']), this)"
                                            class="shrink-0 rounded-md border border-blue-300 px-2 py-1 text-xs font-semibold text-blue-700 hover:bg-blue-50 disabled:opacity-50">ทวงถาม</button>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @if ($a['filter'] || $a['count'] > count($a['items']) && empty($a['departments']))
                        <div class="border-t border-slate-100 px-4 py-2 text-right">
                            @if ($a['filter'])
                                <button type="button" @click="risk = '{{ $a['filter'] }}'; filters = true; page = 1; alert = null; $nextTick(() => $refs.table.scrollIntoView({ behavior: 'smooth', block: 'start' }))"
                                        class="text-xs font-semibold text-blue-600 hover:underline">ดูทั้งหมดในตาราง →</button>
                            @else
                                <span class="text-xs text-slate-500">แสดง {{ count($a['items']) }} จาก {{ $a['count'] }} รายการ</span>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        @endforeach
        {{-- nothing to follow up: one green word for it (2026-12-03); otherwise the empty ones are named quietly --}}
        @if ($quiet->count() === $alerts->count())
            <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 text-sm font-semibold text-emerald-700">
                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg>ไม่มีเรื่องค้าง</span>
        @elseif ($quiet->isNotEmpty())
            <span class="text-xs text-slate-500">ไม่มี: {{ $quiet->implode(' · ') }}</span>
        @endif
    </section>

    {{-- ===== 3. cabinet / MO table ===== --}}
    <section x-ref="table" id="cabinets-section" aria-label="ตู้ / ใบสั่งผลิต" class="scroll-mt-20 rounded-xl border border-slate-200 bg-white">
        <div class="flex flex-wrap items-center gap-2 px-5 py-3.5">
            <h3 class="mr-2 text-base font-semibold text-ae-navy">ตู้ / ใบสั่งผลิต <span class="font-medium text-slate-500">{{ $overview['cabinetCount'] }}</span></h3>
            <div class="relative min-w-0 flex-1 basis-48 sm:max-w-xs">
                <label for="cab-search" class="sr-only">ค้นหาตู้</label>
                <svg class="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="m20 20-3.5-3.5"/></svg>
                <input id="cab-search" type="search" x-model="q" @input="page = 1" placeholder="ค้นหา MO / ชื่อตู้" class="w-full rounded-lg border-slate-300 py-1.5 pl-8 text-sm">
            </div>
            <div x-show="hasUnits()" x-cloak class="inline-flex rounded-full bg-slate-100 p-0.5" role="group" aria-label="การแสดงตู้">
                <button type="button" @click="byMo = true; page = 1" :aria-pressed="byMo.toString()" class="rounded-full px-3 py-1 text-sm" :class="byMo ? 'bg-white font-semibold text-slate-900 shadow-sm' : 'text-slate-600'">รวมตาม MO</button>
                <button type="button" @click="byMo = false; page = 1" :aria-pressed="(! byMo).toString()" class="rounded-full px-3 py-1 text-sm" :class="! byMo ? 'bg-white font-semibold text-slate-900 shadow-sm' : 'text-slate-600'">แยกทุกตู้</button>
            </div>
            <button type="button" @click="filters = ! filters" :aria-expanded="filters" aria-controls="cab-filters"
                    class="btn btn-secondary btn-sm gap-1.5 text-slate-700">
                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4"/></svg>ตัวกรอง
                <span x-show="activeFilters()" x-cloak class="badge bg-blue-600 text-white" x-text="activeFilters()"></span>
            </button>

            <div class="ml-auto flex flex-wrap items-center gap-2">
                @php
                    $canStep = $overview['canDispatch'] && $overview['groups'];
                    $canEdit = auth()->user()->canDispatchWork();   // the same check as @editplan
                    // every step a group offers, named with its template when the project mixes templates
                    $steps = $canStep ? collect($overview['groups'])->flatMap(fn ($g) => collect($g['steps'])->map(fn ($st) => ['label' => (count($overview['groups']) > 1 ? ($g['templateName'] ?? 'Template').' · ' : '').$st['label'], 'parts' => $st['parts']]))->values() : [];
                @endphp
                @if ($canStep || $canEdit)
                    <div class="relative" x-data="pmoStepDispatch(@js($steps))">
                        <div x-data="{ menu: false }" @click.outside="menu = false" @keydown.escape="menu = false">
                            <button type="button" @click="menu = ! menu" :aria-expanded="menu" aria-haspopup="true"
                                    class="btn btn-secondary btn-sm gap-1.5 text-slate-700">
                                จ่ายงาน / Checklist
                                <svg class="h-3 w-3" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                            </button>
                            <div x-show="menu" x-cloak x-transition.opacity class="absolute right-0 z-30 mt-1 w-56 overflow-hidden rounded-xl border border-slate-200 bg-white py-1 text-sm shadow-xl">
                                @if ($canStep)
                                    <button type="button" @click="menu = false; open(0)" class="block w-full px-4 py-2 text-left text-slate-700 hover:bg-slate-50">จ่ายงานทั้งขั้น</button>
                                @endif
                                @if ($canEdit)
                                    <button type="button" @click="menu = false; $dispatch('open-modal', 'checklist-bulk')" class="block w-full px-4 py-2 text-left text-slate-700 hover:bg-slate-50">แก้ Checklist ทั้งโครงการ</button>
                                @endif
                            </div>
                        </div>
                        @if ($canStep)
                            @include('projects.partials._step-dispatch')
                        @endif
                    </div>
                @endif
                @editplan
                <a href="{{ route('projects.mo-import', $project) }}" class="btn btn-secondary btn-sm">สร้างตู้จาก MO</a>
                <button type="button" x-data @click="$dispatch('open-modal', 'add-cabinet')" class="btn btn-primary btn-sm">+ เพิ่มตู้</button>
                @endeditplan
            </div>

            <div id="cab-filters" x-show="filters" x-cloak class="flex w-full flex-wrap items-center gap-2 pt-1">
                <label class="sr-only" for="cab-status">สถานะ</label>
                <select id="cab-status" x-model="status" @change="page = 1" class="rounded-lg border-slate-300 py-1.5 text-sm">
                    <option value="">ทุกสถานะ</option>
                    <option value="not_started">ยังไม่เริ่ม</option>
                    <option value="in_progress">กำลังผลิต</option>
                    <option value="completed">เสร็จแล้ว</option>
                    <option value="on_hold">พักไว้</option>
                </select>
                @if (count($overview['types']) > 1)
                    <label class="sr-only" for="cab-type">ประเภท</label>
                    <select id="cab-type" x-model="type" @change="page = 1" class="rounded-lg border-slate-300 py-1.5 text-sm">
                        <option value="">ทุกประเภท</option>
                        @foreach ($overview['types'] as $type)<option value="{{ $type }}">{{ $type }}</option>@endforeach
                    </select>
                @endif
                <label class="sr-only" for="cab-risk">ความเสี่ยง</label>
                <select id="cab-risk" x-model="risk" @change="page = 1" class="rounded-lg border-slate-300 py-1.5 text-sm">
                    <option value="">ทุกความเสี่ยง</option>
                    <option value="high">สูง</option>
                    <option value="watch">เฝ้าระวัง</option>
                    <option value="ok">ปกติ</option>
                    <option value="delayed">ตู้ล่าช้า</option>
                    <option value="late-tasks">มีงานเลยกำหนด</option>
                </select>
                <button type="button" x-show="activeFilters()" @click="status = ''; type = ''; risk = ''; page = 1" class="px-2 py-1.5 text-sm font-medium text-blue-600 hover:underline">ล้างตัวกรอง</button>
            </div>
        </div>

        <div class="relative overflow-x-auto">   {{-- relative: keeps the sr-only header label inside the scroll box --}}
            <table class="data-table min-w-full text-sm">
                <thead>
                    <tr class="border-y border-slate-100 text-left text-xs font-semibold text-slate-600">
                        <th class="w-10 py-2.5 pl-5 pr-0 text-right"><span aria-hidden="true">#</span><span class="sr-only">ลำดับ</span></th>
                        <th class="px-4 py-2">ตู้ @if ($overview['moPrefix'])<span class="font-normal text-slate-400" title="ทุกตู้ขึ้นต้นด้วย {{ $overview['moPrefix'] }}">({{ $overview['moPrefix'] }} …)</span>@endif</th>
                        <th class="px-2 py-2">ความคืบหน้า</th>
                        <th class="hidden px-2 py-2 md:table-cell">ตอนนี้อยู่ขั้น</th>
                        <th class="hidden px-2 py-2 lg:table-cell">FAT</th>
                        <th class="hidden px-2 py-2 sm:table-cell">ส่ง</th>
                        <th class="hidden whitespace-nowrap px-2 py-2 text-right sm:table-cell">งานเลยกำหนด</th>
                        <th class="px-2 py-2"><span class="sr-only">ดำเนินการ</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <template x-for="r in paged()" :key="r.id">
                        {{-- a cabinet, or one MO's cabinets folded into a row (r.group: its units under it once opened) --}}
                        <tr class="cursor-pointer" :class="r.group ? 'bg-slate-50 hover:bg-slate-100' : 'hover:bg-slate-50'"
                            @click="if ($event.target.closest('a, button')) return; r.group ? toggle(r) : (window.location = r.url)">
                            <td class="py-3 pl-5 pr-0 text-right align-top text-sm font-semibold tabular-nums text-slate-400" x-text="r.child ? '' : r.no"></td>
                            <td class="max-w-[15rem] px-4 py-3" :class="r.child && 'pl-10'" :title="(r.group ? r.moNo : r.mo) + (r.model ? ' · ' + r.model : '')">
                                <template x-if="r.group">
                                    <span class="flex items-center gap-2">
                                        <button type="button" @click="toggle(r)" :aria-expanded="isOpen(r).toString()" :aria-label="(isOpen(r) ? 'ซ่อนตู้ของ ' : 'แสดงตู้ของ ') + r.moNo"
                                                class="-ml-1 flex h-7 w-7 shrink-0 items-center justify-center rounded-md text-slate-500 hover:bg-white hover:text-slate-800">
                                            <svg class="h-4 w-4 transition-transform" :class="isOpen(r) && 'rotate-90'" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M7 5l6 5-6 5V5z"/></svg>
                                        </button>
                                        <span class="line-clamp-2 break-words font-semibold leading-snug text-ae-navy" x-text="r.site"></span>
                                        <span class="badge shrink-0 bg-indigo-100 text-indigo-800" x-text="r.units.length + ' ตู้'"></span>
                                    </span>
                                </template>
                                <template x-if="! r.group">
                                    <span class="flex items-center gap-2">
                                        <a :href="r.url" class="line-clamp-2 break-words font-semibold leading-snug text-ae-navy hover:underline" x-text="r.site"></a>
                                        <span x-show="r.status === 'on_hold'" class="badge shrink-0 bg-amber-50 text-amber-700">พักไว้</span>
                                    </span>
                                </template>
                                <div class="line-clamp-2 break-words text-xs text-slate-600" :class="r.group && 'pl-8'" x-text="r.model"></div>
                            </td>
                            <td class="px-2 py-3">
                                {{-- an MO's row: a piece of bar per cabinet, the average and how many are done --}}
                                <template x-if="r.group">
                                    <div class="min-w-[7rem]">
                                        <div class="flex gap-0.5">
                                            <template x-for="u in r.units" :key="u.id">
                                                <span class="relative h-1.5 flex-1 overflow-hidden rounded-sm bg-slate-200" :title="'#' + u.unit + ' ' + u.progress + '%'">
                                                    <span class="absolute inset-y-0 left-0" :class="u.progress >= 100 ? 'bg-emerald-600' : 'bg-blue-600'" :style="'width:' + u.progress + '%'"></span>
                                                </span>
                                            </template>
                                        </div>
                                        <div class="mt-1 text-xs tabular-nums text-slate-600" x-text="'เฉลี่ย ' + r.progress + '% · เสร็จ ' + r.done + '/' + r.units.length"></div>
                                    </div>
                                </template>
                                <template x-if="! r.group">
                                    <div class="flex min-w-[7rem] items-center gap-2">
                                        <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-100"><div class="h-1.5 rounded-full" :class="r.progress >= 100 ? 'bg-emerald-600' : 'bg-blue-600'" :style="'width:' + r.progress + '%'"></div></div>
                                        <span class="w-9 text-right text-xs font-bold tabular-nums" :class="r.progress ? 'text-slate-800' : 'text-slate-500'" x-text="r.progress + '%'"></span>
                                    </div>
                                </template>
                            </td>
                            <td class="hidden max-w-[16rem] px-2 py-3 md:table-cell">
                                <span class="flex items-center gap-2">
                                    <span class="h-2 w-2 shrink-0 rounded" :style="'background:' + r.currentColor"></span>
                                    <span class="min-w-0">
                                        <span class="block truncate font-medium text-slate-800" x-text="r.current" :title="r.current"></span>
                                        <span class="block truncate text-xs text-slate-500" x-show="r.currentDept" x-text="r.currentDept"></span>
                                    </span>
                                </span>
                            </td>
                            {{-- the latest FAT round the cabinet is in, as the "ส่ง" column: the day, then days to it, or its result (in words) --}}
                            <td class="hidden whitespace-nowrap px-2 py-3 lg:table-cell" :title="r.fat && r.fat.round > 1 ? 'FAT รอบที่ ' + r.fat.round : null">
                                <span class="block tabular-nums text-slate-600" x-text="r.fat ? r.fat.date : '-'"></span>
                                <span x-show="r.fat && r.fat.days !== null" class="text-xs font-semibold" :class="r.fat && dueClass(r.fat.days)" x-text="r.fat && dueLabel(r.fat.days)"></span>
                                <span x-show="r.fat && r.fat.result" class="text-xs font-semibold" :class="r.fat && r.fat.result === 'failed' ? 'text-red-600' : 'text-emerald-700'" x-text="r.fat ? '· ' + r.fat.resultText : ''"></span>
                            </td>
                            <td class="hidden whitespace-nowrap px-2 py-3 sm:table-cell">
                                <span class="block tabular-nums text-slate-600" x-text="r.due || '-'"></span>
                                <span x-show="r.daysLeft !== null" class="text-xs font-semibold" :class="dueClass(r.daysLeft)" x-text="dueLabel(r.daysLeft)"></span>
                            </td>
                            <td class="hidden whitespace-nowrap px-2 py-3 text-right sm:table-cell">
                                <span x-show="r.lateTasks" class="badge bg-red-50 text-red-700" x-text="r.lateTasks + ' งาน'"></span>
                                <span x-show="! r.lateTasks" class="text-xs text-slate-500">ไม่มี</span>
                            </td>
                            <td class="whitespace-nowrap py-3 pl-2 pr-5 text-right">
                                <template x-if="! r.group">
                                <span class="inline-flex items-center gap-1.5">
                                    <a :href="r.url" class="btn btn-ghost btn-xs hidden text-blue-700 sm:inline-block">ดูรายละเอียด</a>
                                    @editplan
                                    {{-- the cabinet's other actions (its copy window: one copy-cabinet, given the id) --}}
                                    {{-- fixed, from the button's place: the table's scroll box would clip it otherwise --}}
                                    <span x-data="{ menu: false, x: 0, y: 0 }" @click.outside="menu = false" @keydown.escape="menu = false" @scroll.window="menu = false" @resize.window="menu = false">
                                        <button type="button" @click="const b = $el.getBoundingClientRect(); x = b.right; y = b.bottom; menu = ! menu" :aria-expanded="menu" aria-haspopup="true" :aria-label="'เมนูของตู้ ' + r.mo"
                                                class="flex h-10 w-10 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 hover:bg-slate-50 hover:text-slate-800 sm:h-8 sm:w-8">
                                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg>
                                        </button>
                                        <span x-show="menu" x-cloak x-transition.opacity :style="'left:' + (x - 160) + 'px; top:' + (y + 4) + 'px'" class="fixed z-40 block w-40 overflow-hidden rounded-xl border border-slate-200 bg-white p-1 text-left text-sm shadow-xl">
                                            <a :href="r.url" class="block rounded-lg px-3 py-2 font-medium text-slate-700 hover:bg-slate-50">เปิดหน้าตู้</a>
                                            <button type="button" @click="menu = false; $dispatch('pmo-copy-cabinet', r.id)" class="block w-full rounded-lg px-3 py-2 text-left font-medium text-slate-700 hover:bg-slate-50">คัดลอกตู้</button>
                                        </span>
                                    </span>
                                    @endeditplan
                                </span>
                                </template>
                            </td>
                        </tr>
                    </template>
                    <tr x-show="! filtered().length">
                        <td colspan="8"><x-empty-state compact :icon="$overview['cabinetCount'] ? 'search' : 'cabinet'" :title="$overview['cabinetCount'] ? 'ไม่มีตู้ที่ตรงกับตัวกรอง' : 'ยังไม่มีตู้ไฟฟ้าในโครงการนี้'" /></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-5 py-2.5 text-xs text-slate-600" x-show="filtered().length">
            <span x-text="top().length === filtered().length ? 'แสดง ' + ((page - 1) * per + 1) + '–' + Math.min(page * per, filtered().length) + ' จาก ' + filtered().length + ' ตู้'
                                                                : 'แสดง ' + ((page - 1) * per + 1) + '–' + Math.min(page * per, top().length) + ' จาก ' + top().length + ' แถว · ' + filtered().length + ' ตู้'"></span>
            <span class="flex items-center gap-1" x-show="pages() > 1">
                <button type="button" @click="page--" :disabled="page <= 1" class="rounded-md border border-slate-200 px-2 py-1 font-medium hover:bg-slate-50 disabled:opacity-40" aria-label="หน้าก่อน">‹</button>
                <span class="px-1 tabular-nums" x-text="page + ' / ' + pages()"></span>
                <button type="button" @click="page++" :disabled="page >= pages()" class="rounded-md border border-slate-200 px-2 py-1 font-medium hover:bg-slate-50 disabled:opacity-40" aria-label="หน้าถัดไป">›</button>
            </span>
        </div>
    </section>
</div>
