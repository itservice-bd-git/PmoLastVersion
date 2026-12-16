<x-app-layout>
    <x-slot name="header">
        <h1 class="text-lg font-semibold text-slate-900">โครงการ</h1>
    </x-slot>

    @php
        // a filter link that keeps the other filters (search / status / priority) as they are
        $link = fn (array $change) => route('projects.index', array_filter(array_merge($filters, $change), fn ($v) => $v !== null && $v !== ''));
        $status = $filters['status'] ?? '';
        // with a search the first tab already finds every project (open and closed): no separate ทั้งหมด tab then
        $searching = ($filters['q'] ?? '') !== '';
        $tabs = ['' => $searching ? 'ทั้งหมด' : 'ที่เปิดอยู่'] + ($searching ? [] : ['all' => 'ทั้งหมด']) + $statuses;
        $activeTab = $searching && $status === 'all' ? '' : $status;
        $priority = $filters['priority'] ?? '';
        // from the dashboard cards: a chip that says what the list is narrowed to, and takes it off
        $chip = match (true) {
            ($filters['due'] ?? '') === 'late' => ['ล่าช้า (เลยวันส่ง)', ['due' => null]],
            ($filters['due'] ?? '') === 'ontrack' => ['ตามแผน (ยังไม่เลยวันส่ง)', ['due' => null]],
            $status === 'not_started' => ['รอเริ่ม (Draft / Planning)', ['status' => null]],
            $status === 'closed' => ['ปิดแล้ว (เสร็จสิ้น / ยกเลิก)', ['status' => null]],
            default => null,
        };
    @endphp

    <div data-touch class="-mx-2 sm:-mx-3 lg:-mx-4 space-y-4">

        {{-- toolbar, in Planning's style: search, a segmented status switch, the ⚑ priority buttons --}}
        <div class="card flex flex-wrap items-center gap-2 p-3">
            <form method="GET" class="relative min-w-0 flex-1 basis-64 sm:max-w-xs">
                @foreach (['status' => $status, 'priority' => $priority, 'due' => $filters['due'] ?? '', 'team' => $filters['team'] ?? ''] as $k => $v)
                    @if ($v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
                @endforeach
                <label for="project-search" class="sr-only">ค้นหาโครงการ</label>
                <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="m20 20-3.5-3.5"/></svg>
                <input id="project-search" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="ค้นหาเลขโครงการ / เลข AVT / ชื่อ / ลูกค้า…"
                       class="w-full rounded-lg border-slate-300 pl-9 text-sm focus:border-blue-500 focus:ring-blue-500">
            </form>

            <nav aria-label="กรองตามสถานะ" class="tabs">
                @foreach ($tabs as $key => $label)
                    <a href="{{ $link(['status' => $key ?: null]) }}" @if ($activeTab === $key) aria-current="true" @endif class="tab">
                        @if ($key && $key !== 'all')<span class="h-1.5 w-1.5 rounded-full" style="background: {{ \App\Services\PlanningBoard::statusColor($key) }}"></span>@endif
                        {{ $label }}
                    </a>
                @endforeach
            </nav>

            <div class="flex gap-1.5">
                @foreach (['urgent' => ['ด่วน', 'text-red-600', 'border-red-300 bg-red-50'], 'high' => ['สูง', 'text-orange-600', 'border-orange-300 bg-orange-50']] as $key => [$label, $text, $on])
                    <a href="{{ $link(['priority' => $priority === $key ? null : $key]) }}" @if ($priority === $key) aria-current="true" @endif
                       class="inline-flex items-center gap-1 rounded-lg border px-3 py-1.5 text-sm font-semibold {{ $text }} {{ $priority === $key ? $on : 'border-slate-200 bg-white hover:bg-slate-50' }}">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M5 3a1 1 0 0 1 1 1v.3c1.7-.9 3.6-.9 5.6 0 1.8.8 3.5.8 5.3-.1A1 1 0 0 1 18.3 5v8.2a1 1 0 0 1-.5.9c-2.4 1.3-4.9 1.4-7.2.4-1.6-.7-3.1-.7-4.6.1V20a1 1 0 1 1-2 0V4a1 1 0 0 1 1-1z"/></svg>{{ $label }}
                    </a>
                @endforeach
            </div>

            {{-- ทีม: the projects of one team (its sales person's team); shown once a department has teams (Settings › แผนก) --}}
            @if ($teams->isNotEmpty())
                <form method="GET" x-data class="flex items-center gap-1.5">
                    @foreach (['q' => $filters['q'] ?? '', 'status' => $status, 'priority' => $priority, 'due' => $filters['due'] ?? ''] as $k => $v)
                        @if ($v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
                    @endforeach
                    <label for="project-team" class="text-sm font-semibold text-slate-600">ทีม</label>
                    <select id="project-team" name="team" @change="$el.form.submit()"
                            class="rounded-lg border-slate-300 py-1.5 text-sm {{ ($filters['team'] ?? '') ? 'border-blue-400 bg-blue-50 font-semibold text-blue-700' : '' }}">
                        <option value="">ทุกทีม</option>
                        @foreach ($teams->groupBy(fn ($t) => $t->department?->name) as $dept => $list)
                            <optgroup label="{{ $dept }}">
                                @foreach ($list as $team)
                                    <option value="{{ $team->id }}" @selected((string) ($filters['team'] ?? '') === (string) $team->id)>{{ $team->name }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    <noscript><button class="btn btn-secondary btn-sm">กรอง</button></noscript>
                </form>
            @endif

            @if ($chip)
                <a href="{{ $link($chip[1]) }}" class="inline-flex items-center gap-1.5 rounded-lg border border-blue-300 bg-blue-50 px-3 py-1.5 text-sm font-semibold text-blue-700 hover:bg-blue-100" title="เอาตัวกรองนี้ออก">
                    เฉพาะ{{ $chip[0] }} <span aria-hidden="true">×</span><span class="sr-only">เอาตัวกรองออก</span>
                </a>
            @endif

            <div class="ml-auto flex items-center gap-2">
                @if (auth()->user()->allows('page.export'))
                    <a href="{{ route('projects.export', $filters) }}" class="btn btn-secondary btn-sm">ดาวน์โหลด CSV</a>
                    <button type="button" class="btn btn-secondary btn-sm" x-data @click="$dispatch('open-modal', 'cabinet-export')">ดาวน์โหลดตู้ (CSV)</button>
                @endif
                @editplan
                    <a href="{{ route('projects.create') }}" class="btn btn-primary btn-sm gap-1.5">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>โครงการใหม่
                    </a>
                @endeditplan
            </div>
        </div>

        @if (auth()->user()->allows('page.export'))
            @include('projects.partials._cabinet-export', ['scope' => ($tabs[$activeTab] ?? 'ทั้งหมด').($chip ? ', '.$chip[0] : '').($priority ? ', '.($priority === 'urgent' ? 'ด่วน' : 'สูง') : '').(($filters['team'] ?? '') ? ', '.($teams->firstWhere('id', (int) $filters['team'])?->name ?? 'ทีมที่เลือก') : '').($searching ? ', ค้นหา "'.$filters['q'].'"' : ''), 'closedLeftOut' => $status === '' && ! $searching])
        @endif

        <div class="card overflow-hidden">
            <div class="flex items-baseline justify-between border-b border-slate-100 px-5 py-3">
                <h3 class="text-sm font-semibold text-ae-navy">โครงการ <span class="font-medium text-slate-500">· {{ $projects->total() }}</span></h3>
                <span class="text-xs text-slate-400">เรียงตามวันส่งที่ใกล้ที่สุด</span>
            </div>
            {{-- a computer: the table; a tablet or phone (below lg): a card per project (below), the same order and pages --}}
            <div class="hidden overflow-x-auto lg:block lg:max-h-[calc(100vh-13rem)] lg:overflow-y-auto">
                <table class="data-table data-table-sticky min-w-full text-sm">
                    <thead>
                        <tr class="border-b border-slate-100 bg-slate-50 text-left text-xs font-semibold text-slate-500">
                            <th class="sticky left-0 z-[1] bg-slate-50 py-2.5 pl-5 pr-3">โครงการ</th>
                            <th class="whitespace-nowrap px-3 py-2.5">ลูกค้า</th>
                            <th class="whitespace-nowrap px-3 py-2.5">ทีมขาย</th>
                            <th class="whitespace-nowrap px-3 py-2.5">ประเภทงาน</th>
                            <th class="whitespace-nowrap px-3 py-2.5">FAT</th>
                            <th class="whitespace-nowrap px-3 py-2.5">กำหนดส่ง</th>
                            <th class="whitespace-nowrap px-3 py-2.5">สถานะ</th>
                            <th class="whitespace-nowrap px-3 py-2.5">เลข AVT</th>
                            <th class="w-24 min-w-[6rem] whitespace-nowrap px-3 py-2.5">การผลิต</th>
                            <th class="whitespace-nowrap px-3 py-2.5 pr-4 text-right">ตู้</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($projects as $project)
                            @php
                                $color = \App\Services\PlanningBoard::statusColor($project->status);
                                $done = in_array($project->status, [\App\Models\Project::STATUS_COMPLETED, \App\Models\Project::STATUS_CANCELLED], true);
                            @endphp
                            <tr class="group cursor-pointer hover:bg-blue-50/40" onclick="window.location='{{ route('projects.show', $project) }}'">
                                <td class="sticky left-0 z-[1] bg-white py-3 pl-5 pr-3 group-hover:bg-[#f6f9fe]">
                                    <div class="flex items-start gap-3">
                                        {{-- the status ring Planning puts in front of every project --}}
                                        <span class="mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full border-2" style="border-color: {{ $color }}" aria-hidden="true">
                                            @if ($done)<span class="h-2 w-2 rounded-full" style="background: {{ $color }}"></span>@endif
                                        </span>
                                        <div class="min-w-0">
                                            <a href="{{ route('projects.show', $project) }}" class="flex items-center gap-2 font-bold text-ae-navy hover:underline">{{ $project->project_no }} <x-priority-flag :priority="$project->priority" pill /></a>
                                            <p class="max-w-[9.5rem] truncate text-xs text-slate-500" title="{{ $project->project_name }}">{{ $project->project_name }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="min-w-[8.5rem] max-w-[11rem] px-3 py-3 text-slate-600"><span class="line-clamp-2" title="{{ $project->customer_name }}">{{ $project->customer_name }}</span></td>
                                {{-- ทีมขาย: the team of the project's sales person (Settings › แผนก) --}}
                                <td class="whitespace-nowrap px-3 py-3">
                                    @if ($team = $project->team?->name)
                                        <span class="badge bg-[#eef2ff] text-[#3730a3] ring-1 ring-inset ring-[#c7d2fe]">{{ $team }}</span>
                                    @else
                                        <span class="text-slate-400">-</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-3 py-3 text-slate-600">{{ $project->jobType?->name ?? '-' }}</td>
                                {{-- วัน FAT: the round still to come, else the latest (ProjectFat::current), as in หน้าโครงการ's FAT card --}}
                                <td class="whitespace-nowrap px-3 py-3">
                                    @if ($fat = \App\Models\ProjectFat::current($project->fats))
                                        <div class="tabular-nums text-slate-700 {{ $fat->date_pending_at ? 'hidden' : '' }}">{{ $fat->dateRange() }}@if ($fat->fat_time) <span class="text-slate-500">· {{ $fat->fat_time }} น.</span>@endif</div>
                                        @if ($fat->date_pending_at)<span class="badge mt-0.5 bg-indigo-100 text-indigo-800">รอกำหนดส่ง</span>@endif
                                        @unless ($fat->date_pending_at)
                                        <span class="badge st-pill mt-0.5" style="--c: {{ $fat->stateColor($project) }}">{{ $fat->statusLabel() }}</span>
                                        @if ($fat->round > 1 || $fat->days() > 1 || $project->fats->count() > 1)<span class="text-xs tabular-nums text-slate-500">{{ collect([$fat->days() > 1 ? $fat->days().' วัน' : null, $fat->round > 1 || $project->fats->count() > 1 ? 'รอบ '.$fat->round.($project->fats->count() > 1 ? '/'.$project->fats->count() : '') : null])->filter()->implode(' · ') }}</span>@endif
                                        @if ($fat->isAfterDue($project))<div class="mt-0.5 text-xs font-semibold text-amber-700">หลังวันกำหนดส่ง</div>@endif
                                        @endunless
                                    @else
                                        <span class="text-slate-400">-</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-3 py-3">
                                    @unless ($project->isDuePending())<div class="tabular-nums text-slate-700">{{ optional($project->due_date)->thaiDate() ?? '-' }}</div>@endunless
                                    @if ($project->due_date && ! $done && $project->isDuePending())
                                        {{-- รอฝ่ายขายแจ้งกำหนดส่ง (ProjectDates): put off with no new date yet - not late, nothing counted --}}
                                        <span class="badge mt-0.5 bg-indigo-100 text-indigo-800">{{ $project->duePendingLabel() }}</span>
                                    @elseif ($project->due_date && ! $done)
                                        @php $days = $project->days_remaining; @endphp
                                        {{-- past its day but every cabinet made: waiting to be closed, not late work - grey, so red is only for what is
                                             still being made (2026-12-03) --}}
                                        @if ($days < 0 && $project->production_progress >= 100)
                                            <span data-countdown class="badge mt-0.5 bg-slate-100 text-slate-600">ผลิตครบ · รอปิดโครงการ</span>
                                        @else
                                            <span data-countdown class="badge mt-0.5 {{ $days < 0 ? 'bg-red-100 text-red-700' : ($days <= 7 ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-500') }}">
                                                {{ $days < 0 ? 'เลยกำหนด '.abs($days).' วัน' : ($days === 0 ? 'ครบกำหนดวันนี้' : 'เหลือ '.$days.' วัน') }}
                                            </span>
                                        @endif
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-3 py-3"><x-project-status :status="$project->status" /></td>
                                <td class="whitespace-nowrap px-3 py-3 tabular-nums text-slate-600">{{ $project->avt_no ?: '-' }}</td>
                                <td class="px-3 py-3">
                                    <div class="flex items-center gap-2">
                                        <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-100">
                                            <div class="h-1.5 rounded-full {{ $project->production_progress >= 100 ? 'bg-emerald-500' : 'bg-blue-500' }}" style="width: {{ $project->production_progress }}%"></div>
                                        </div>
                                        <span class="w-9 text-right text-xs font-bold tabular-nums text-slate-700">{{ $project->production_progress }}%</span>
                                    </div>
                                    @if ($project->project_tasks_avg_progress !== null)
                                        <div class="mt-0.5 text-xs text-slate-400">งานบริหาร {{ $project->task_progress }}%</div>
                                    @endif
                                </td>
                                <td class="px-3 py-3 pr-4 text-right">
                                    <span class="badge gap-1 border border-slate-200 tabular-nums text-slate-600">
                                        <svg class="h-3 w-3 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6"/></svg>{{ $project->cabinets_count }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            @php $filtered = collect($filters)->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty(); @endphp
                            <tr><td colspan="10">
                                <x-empty-state :icon="$filtered ? 'search' : 'project'" title="ไม่พบโครงการ" :text="$filtered ? 'ไม่มีโครงการที่ตรงกับคำค้นหรือตัวกรองที่เลือก' : null">
                                    @if ($filtered)
                                        <a href="{{ route('projects.index', ['status' => 'all']) }}" class="btn btn-secondary btn-sm">ดูโครงการทั้งหมด</a>
                                    @else
                                        @editplan<a href="{{ route('projects.create') }}" class="btn btn-primary btn-sm">สร้างโครงการ</a>@endeditplan
                                    @endif
                                </x-empty-state>
                            </td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- below lg the table ran off the screen (สถานะ and การผลิต out of sight, 2026-12-02): one card per project - its number,
                 name, customer and team, how it stands, how far it is made, when it is due --}}
            <ul class="grid gap-3 p-3 sm:grid-cols-2 lg:hidden">
                @forelse ($projects as $project)
                    @php
                        $done = in_array($project->status, [\App\Models\Project::STATUS_COMPLETED, \App\Models\Project::STATUS_CANCELLED], true);
                        $days = $project->due_date && ! $done && ! $project->isDuePending() ? $project->days_remaining : null;
                        $made = (int) $project->production_progress;
                    @endphp
                    <li>
                        <a href="{{ route('projects.show', $project) }}" class="flex h-full flex-col gap-2 rounded-xl border border-slate-200 bg-white p-3.5 shadow-sm transition hover:border-slate-300 hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">
                            <span class="flex items-start justify-between gap-2">
                                <span class="flex min-w-0 items-center gap-2 font-bold text-ae-navy">{{ $project->project_no }} <x-priority-flag :priority="$project->priority" /></span>
                                <x-project-status :status="$project->status" class="shrink-0" />
                            </span>
                            <span class="line-clamp-2 text-sm font-semibold leading-snug text-slate-900">{{ $project->project_name }}</span>
                            <span class="flex min-w-0 items-center gap-2 text-xs text-slate-600">
                                <span class="min-w-0 truncate">{{ $project->customer_name ?: '-' }}</span>
                                @if ($team = $project->team?->name)<span class="badge shrink-0 bg-[#eef2ff] text-[#3730a3] ring-1 ring-inset ring-[#c7d2fe]">{{ $team }}</span>@endif
                            </span>
                            <span class="mt-auto flex items-center gap-2 pt-1">
                                <span class="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-100" aria-hidden="true"><span class="block h-1.5 rounded-full {{ $made >= 100 ? 'bg-emerald-500' : 'bg-blue-500' }}" style="width: {{ $made }}%"></span></span>
                                <span class="text-xs font-bold tabular-nums text-slate-700">{{ $made }}%</span>
                                <span class="text-xs tabular-nums text-slate-500">· {{ $project->cabinets_count }} ตู้</span>
                            </span>
                            <span class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1 text-xs">
                                <span class="tabular-nums text-slate-600">ส่ง {{ $project->isDuePending() ? '' : (optional($project->due_date)->thaiDate() ?? '-') }}
                                    @if ($project->isDuePending() && ! $done)<span class="badge bg-indigo-100 text-indigo-800">{{ $project->duePendingLabel() }}</span>@endif
                                </span>
                                @if ($days !== null && $days < 0 && $made >= 100)
                                    <span class="badge bg-slate-100 text-slate-600">ผลิตครบ · รอปิดโครงการ</span>
                                @elseif ($days !== null)
                                    <span class="badge {{ $days < 0 ? 'bg-red-100 text-red-700' : ($days <= 7 ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-500') }}">{{ $days < 0 ? 'เลยกำหนด '.abs($days).' วัน' : ($days === 0 ? 'ครบกำหนดวันนี้' : 'เหลือ '.$days.' วัน') }}</span>
                                @endif
                            </span>
                        </a>
                    </li>
                @empty
                    @php $filtered = collect($filters)->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty(); @endphp
                    <li class="sm:col-span-2">
                        <x-empty-state :icon="$filtered ? 'search' : 'project'" title="ไม่พบโครงการ" :text="$filtered ? 'ไม่มีโครงการที่ตรงกับคำค้นหรือตัวกรองที่เลือก' : null">
                            @if ($filtered)
                                <a href="{{ route('projects.index', ['status' => 'all']) }}" class="btn btn-secondary btn-sm">ดูโครงการทั้งหมด</a>
                            @else
                                @editplan<a href="{{ route('projects.create') }}" class="btn btn-primary btn-sm">สร้างโครงการ</a>@endeditplan
                            @endif
                        </x-empty-state>
                    </li>
                @endforelse
            </ul>
        </div>

        {{-- the closed ones are left out of the default list (as on Planning's dashboard): say so, and open them --}}
        @if ($closedCount)
            <p class="text-sm text-slate-600">ไม่แสดงโครงการที่ปิดแล้ว {{ number_format($closedCount) }} โครงการ ·
                <a href="{{ $link(['status' => 'closed']) }}" class="font-semibold text-blue-700 hover:underline">ดูโครงการที่ปิดแล้ว</a>
                <span class="text-slate-500">(ค้นหาเลขหรือชื่อโครงการจะเจอโครงการที่ปิดแล้วด้วย)</span></p>
        @endif
        {{ $projects->links() }}
    </div>
</x-app-layout>
