<x-app-layout>
    <x-slot name="header">
        <h1 class="text-lg font-semibold text-slate-900">ตู้ไฟฟ้า</h1>
    </x-slot>

    <div data-touch class="-mx-2 sm:-mx-3 lg:-mx-4 space-y-4">
        {{-- the status filters as soon as it is picked; the words search on Enter; how many beside (2026-12-03) --}}
        <form method="GET" class="flex flex-wrap items-center gap-2">
            <label class="relative w-full sm:w-72">
                <span class="sr-only">ค้นหาตู้</span>
                <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="ค้นหาเลข MO / ชื่อตู้" enterkeyhint="search"
                       class="h-10 w-full rounded-lg border-slate-300 pl-9 text-sm" />
            </label>
            <select name="status" class="h-10 rounded-lg border-slate-300 text-sm" aria-label="สถานะ" onchange="this.form.requestSubmit()">
                <option value="">ทุกสถานะ</option>
                @foreach ($statuses as $key => $label)
                    <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <button class="sr-only">ค้นหา</button>
            <span class="px-1 text-sm tabular-nums text-slate-600">{{ number_format($cabinets->total()) }} ตู้</span>
        </form>

        <x-card class="!p-0 hidden lg:block">
            <div class="overflow-x-auto lg:max-h-[calc(100vh-13rem)] lg:overflow-y-auto">
                <table class="data-table data-table-sticky min-w-full text-sm">
                    <thead>
                        {{-- as the projects list: Thai headers, the first column kept in view when it scrolls sideways --}}
                        <tr class="border-b border-slate-100 bg-slate-50 text-left text-xs font-semibold text-slate-500">
                            <th class="sticky left-0 z-[1] whitespace-nowrap bg-slate-50 px-5 py-2.5">เลข MO</th>
                            <th class="whitespace-nowrap px-3 py-2.5">ชื่อตู้</th>
                            <th class="whitespace-nowrap px-3 py-2.5">โครงการ</th>
                            <th class="whitespace-nowrap px-3 py-2.5">กำหนดเสร็จ</th>
                            <th class="whitespace-nowrap px-3 py-2.5">สถานะ</th>
                            <th class="w-36 min-w-[7rem] whitespace-nowrap px-3 py-2.5 pr-5">ความคืบหน้า</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($cabinets as $cabinet)
                            <tr class="group cursor-pointer hover:bg-blue-50/40" onclick="window.location='{{ route('cabinets.show', $cabinet) }}'">
                                <td class="sticky left-0 z-[1] whitespace-nowrap bg-white px-5 py-3 group-hover:bg-[#f6f9fe]">
                                    <a href="{{ route('cabinets.show', $cabinet) }}" class="font-bold tabular-nums text-ae-navy hover:underline">{{ $cabinet->mo_no ?: '-' }}</a>
                                </td>
                                <td class="min-w-[12rem] max-w-[18rem] px-3 py-3">
                                    {{-- a long name: three lines at most (all of it on hover) --}}
                                    <span class="line-clamp-3 break-words font-medium text-slate-800" title="{{ $cabinet->cabinet_name }}">{{ $cabinet->cabinet_name }}</span>
                                    @php $what = collect([$cabinet->cabinet_type, $cabinet->size ? 'ขนาด '.$cabinet->size : null, $cabinet->quantity > 1 ? $cabinet->quantity.' ตู้' : null])->filter()->implode(' · '); @endphp
                                    @if ($what)<span class="block text-xs text-slate-500">{{ $what }}</span>@endif
                                </td>
                                <td class="min-w-[8rem] max-w-[11rem] px-3 py-3">
                                    <span class="block whitespace-nowrap text-slate-700">{{ $cabinet->project->project_no }}</span>
                                    <span class="block truncate text-xs text-slate-500" title="{{ $cabinet->project->project_name }}">{{ $cabinet->project->project_name }}</span>
                                </td>
                                <td class="px-3 py-3 text-slate-600 whitespace-nowrap">
                                    {{ optional($cabinet->due_date)->thaiDate() ?? '-' }}
                                    @if ($cabinet->due_date && $cabinet->status !== \App\Models\Cabinet::STATUS_COMPLETED)
                                        @php $days = (int) today()->diffInDays($cabinet->due_date, false); @endphp
                                        <p class="mt-0.5">
                                            <span class="inline-block text-xs font-medium px-1.5 py-0.5 rounded {{ $days < 0 ? 'bg-red-100 text-red-700' : ($days <= 7 ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-500') }}">
                                                @if ($days < 0)
                                                    เลยกำหนด {{ abs($days) }} วัน
                                                @elseif ($days === 0)
                                                    ครบกำหนดวันนี้
                                                @else
                                                    เหลือ {{ $days }} วัน
                                                @endif
                                            </span>
                                        </p>
                                        @if ($cabinet->expected_completion_date)
                                            <p class="mt-0.5 text-xs {{ $cabinet->expected_completion_date->gt($cabinet->due_date) ? 'text-red-600' : 'text-slate-400' }}">คาดเสร็จ {{ $cabinet->expected_completion_date->thaiDate() }}</p>
                                        @endif
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-3 py-3"><x-status-badge :status="$cabinet->status" /></td>
                                <td class="px-3 py-3 pr-5">
                                    <div class="flex items-center gap-2">
                                        <x-progress-bar :value="$cabinet->progress" size="sm" class="flex-1" />
                                        <span class="w-9 text-right text-xs font-bold tabular-nums text-slate-700">{{ (int) $cabinet->progress }}%</span>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            @php $filtered = collect($filters ?? [])->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty(); @endphp
                            <tr><td colspan="6">
                                <x-empty-state :icon="$filtered ? 'search' : 'cabinet'" title="ไม่พบตู้ไฟฟ้า" :text="$filtered ? 'ไม่มีตู้ที่ตรงกับคำค้นหรือสถานะที่เลือก' : 'ตู้จะขึ้นที่นี่เมื่อเพิ่มตู้ในหน้าโครงการ'">
                                    @if ($filtered)<a href="{{ route('cabinets.index') }}" class="btn btn-secondary btn-sm">ล้างตัวกรอง</a>@endif
                                </x-empty-state>
                            </td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-card>

        {{-- below lg (a tablet, a phone): one card per cabinet, as the project list (2026-12-03) - its MO and status, name,
             project, how far it is made, when it is due --}}
        <ul class="grid gap-3 sm:grid-cols-2 lg:hidden">
            @forelse ($cabinets as $cabinet)
                @php
                    $open = $cabinet->due_date && $cabinet->status !== \App\Models\Cabinet::STATUS_COMPLETED;
                    $days = $open ? (int) today()->diffInDays($cabinet->due_date, false) : null;
                    $made = (int) $cabinet->progress;
                @endphp
                <li>
                    <a href="{{ route('cabinets.show', $cabinet) }}" class="flex h-full flex-col gap-1.5 rounded-xl border border-slate-200 bg-white p-3.5 shadow-sm transition hover:border-slate-300 hover:shadow">
                        <span class="flex items-start justify-between gap-2">
                            <span class="font-bold tabular-nums text-ae-navy">{{ $cabinet->mo_no ?: '-' }}</span>
                            <x-status-badge :status="$cabinet->status" class="shrink-0" />
                        </span>
                        <span class="line-clamp-2 text-sm font-semibold leading-snug text-slate-900">{{ $cabinet->cabinet_name }}</span>
                        <span class="truncate text-xs text-slate-600">{{ $cabinet->project->project_no }} · {{ $cabinet->project->project_name }}</span>
                        <span class="mt-auto flex items-center gap-2 pt-1">
                            <x-progress-bar :value="$cabinet->progress" size="sm" class="flex-1" />
                            <span class="text-xs font-bold tabular-nums text-slate-700">{{ $made }}%</span>
                        </span>
                        <span class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1 text-xs">
                            <span class="tabular-nums text-slate-600">กำหนดเสร็จ {{ optional($cabinet->due_date)->thaiDate() ?? '-' }}</span>
                            @if ($days !== null)
                                <span class="badge {{ $days < 0 ? 'bg-red-100 text-red-700' : ($days <= 7 ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-500') }}">{{ $days < 0 ? 'เลยกำหนด '.abs($days).' วัน' : ($days === 0 ? 'ครบกำหนดวันนี้' : 'เหลือ '.$days.' วัน') }}</span>
                            @endif
                        </span>
                    </a>
                </li>
            @empty
                @php $filtered = collect($filters ?? [])->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty(); @endphp
                <li class="sm:col-span-2 rounded-xl border border-slate-200 bg-white">
                    <x-empty-state :icon="$filtered ? 'search' : 'cabinet'" title="ไม่พบตู้ไฟฟ้า" :text="$filtered ? 'ไม่มีตู้ที่ตรงกับคำค้นหรือสถานะที่เลือก' : 'ตู้จะขึ้นที่นี่เมื่อเพิ่มตู้ในหน้าโครงการ'">
                        @if ($filtered)<a href="{{ route('cabinets.index') }}" class="btn btn-secondary btn-sm">ล้างตัวกรอง</a>@endif
                    </x-empty-state>
                </li>
            @endforelse
        </ul>

        {{ $cabinets->links() }}
    </div>
</x-app-layout>
