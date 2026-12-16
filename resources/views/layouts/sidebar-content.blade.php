{{-- The side menu: the company's navy panel (layouts/app: #0f2747 → #0b1f3a, 2026-12-02), the items in groups under small
     headings, the page you are on marked in the template's orange (#ff4a00). Each group hangs off a thin copper busbar: every item taps it with an unlit
     lamp, the page you are on is the one lit (a switchboard's pilot light; .sidebar-rail / .sidebar-link in app.css) - the orange is the menu's only, not the app's. A group with nothing the person may open is left out (Settings > สิทธิ์การใช้งาน). --}}
@php
    $me = auth()->user();
    $whoAmI = $me?->department ? 'แผนก '.$me->department->name : (\App\Models\User::roleLabels()[$me?->role] ?? '');
@endphp
<div class="sidebar-logo-row h-16 flex items-center gap-2.5 px-5 border-b border-white/10 shrink-0">
    <img src="{{ asset('images/logo.png') }}" alt="Avatar Electric" class="w-9 h-9 rounded-lg bg-white object-contain p-0.5 shrink-0">
    <div class="sidebar-label min-w-0 leading-tight">
        {{-- sizes in px on purpose: text-base / text-xs bring their own line heights (24 / 16px) and crowd the 64px row;
             these keep leading-tight's --}}
        <p class="text-[15px] font-semibold text-white">Avatar Electric</p>
        <p class="text-[12px] text-slate-400">Project &amp; Production Tracking</p>
    </div>
    <button type="button" @click="mobileNavOpen = false" class="lg:hidden -mr-2 ml-auto inline-flex h-11 w-11 items-center justify-center rounded-lg text-slate-300 hover:bg-white/10 hover:text-white" aria-label="ปิดเมนู">
        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
    </button>
</div>

@php
    // 'active' = the routes that light the item up (default: its own route and what starts with it)
    $groups = [
        // the overviews first (2026-12-03, asked so), then each person's own work, the lists of data, the system;
        // ถังขยะ is in Settings only (2026-12-03)
        'ภาพรวม' => [
            ['route' => 'dashboard', 'show' => $me?->allows('page.dashboard'), 'label' => 'แดชบอร์ด', 'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
            ['route' => 'reports.projects', 'show' => $me?->allows('page.today'), 'label' => 'สรุปงานรายโครงการ', 'icon' => 'M4 5a1 1 0 011-1h4a1 1 0 011 1v5a1 1 0 01-1 1H5a1 1 0 01-1-1V5zm10 0a1 1 0 011-1h4a1 1 0 011 1v2a1 1 0 01-1 1h-4a1 1 0 01-1-1V5zM4 15a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1v-4zm10-3a1 1 0 011-1h4a1 1 0 011 1v7a1 1 0 01-1 1h-4a1 1 0 01-1-1v-7z'],
            ['route' => 'reports.year', 'show' => $me?->allows('page.today'), 'label' => 'สรุปรายปี', 'icon' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
            ['route' => 'reports.today', 'show' => $me?->allows('page.today'), 'label' => 'สรุปงานรายแผนก', 'icon' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
            ['route' => 'reports.parts', 'show' => $me?->allows('page.today'), 'label' => 'สรุปอุปกรณ์', 'icon' => 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4'],
        ],
        'งานของฉัน' => [
            ['route' => 'planning.board', 'show' => $me?->allows('page.planning'), 'count' => $me?->allows('page.planning') ? $me->waitingWorkCount() : 0, 'label' => 'งานแผนกของฉัน', 'icon' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
            // Admin/PM only - the same role gate SubtaskAssignmentService enforces server-side
            // จ่ายงาน: off the menu for now (2026-12-03) - work is handed out from the project page / Planning, not here; the page
            // itself still opens (its link in Planning, a saved address). Put back: the old condition, $me?->canDispatchWork() && $me->allows('page.assignments')
            ['route' => 'assignments.index', 'active' => ['assignments.*'], 'show' => false, 'label' => 'จ่ายงาน', 'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4'],
            ['route' => 'deliveries.index', 'show' => $me?->allows('edit.delivery'), 'label' => 'งานจัดส่ง', 'icon' => 'M9 17a2 2 0 11-4 0 2 2 0 014 0zm10 0a2 2 0 11-4 0 2 2 0 014 0zM13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1m-6-1a1 1 0 001 1h1M5 17a2 2 0 104 0m-4 0a2 2 0 114 0m6 0a2 2 0 104 0m-4 0a2 2 0 114 0'],
            ['route' => 'driver.schedule', 'show' => $me?->allows('page.driver_schedule'), 'label' => 'ตารางงานคนขับ', 'icon' => 'M12 21a9 9 0 100-18 9 9 0 000 18zm0-7a2 2 0 100-4 2 2 0 000 4zm-9-2h7m4 0h7m-9 2v7'],
        ],
        'ข้อมูล' => [
            ['route' => 'projects.index', 'show' => $me?->allows('page.projects'), 'label' => 'โครงการ', 'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
            ['route' => 'cabinets.index', 'active' => ['cabinets.*'], 'show' => $me?->allows('page.cabinets'), 'label' => 'ตู้ไฟฟ้า', 'icon' => 'M5 3h14a1 1 0 011 1v16a1 1 0 01-1 1H5a1 1 0 01-1-1V4a1 1 0 011-1zm7 0v18m-2.5-10v2m5-2v2'],
        ],
        'ระบบ' => [
            // one entry for all settings; the tab bar inside (<x-settings-nav>) shows each person only what they may open
            ['route' => 'settings.index', 'active' => ['settings.*', 'cabinet-templates.*', 'trash.*'], 'show' => true, 'label' => 'ตั้งค่า', 'icon' => 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065zM15 12a3 3 0 11-6 0 3 3 0 016 0z'],
        ],
    ];
@endphp

<nav class="sidebar-scroll flex-1 overflow-y-auto py-3">
    @php $shown = 0; @endphp
    @foreach ($groups as $heading => $items)
        @php $items = array_filter($items, fn ($item) => $item['show']); @endphp
        @continue (! $items)
        {{-- folded menu: the headings are hidden, a thin line keeps the groups apart (app.css) --}}
        @if ($shown++)
            <div class="sidebar-rule mx-3 my-2 hidden border-t border-white/10" aria-hidden="true"></div>
        @endif
        <p class="sidebar-label px-6 pb-1.5 pt-3 text-xs font-semibold text-slate-400">{{ $heading }}</p>
        <div class="sidebar-rail">
        @foreach ($items as $item)
            @php $active = request()->routeIs(...($item['active'] ?? [$item['route'].'*'])); @endphp
            @php $name = $item['label'].(! empty($item['count']) ? ' (รอรับงาน '.$item['count'].' งาน)' : ''); @endphp
            <a href="{{ route($item['route']) }}" title="{{ $name }}" aria-label="{{ $name }}" @if ($active) aria-current="page" @endif
               class="sidebar-link relative flex items-center gap-3 px-6 py-3 text-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[#FF4A00]/40
                      {{ $active ? 'bg-[#FF4A00]/15 font-semibold text-[#FFB08A]' : 'font-medium text-slate-300 hover:bg-white/5 hover:text-white' }}">
                <svg class="w-5 h-5 shrink-0 {{ $active ? 'text-[#FF4A00]' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $item['icon'] }}" /></svg>
                <span class="sidebar-label">{{ $item['label'] }}</span>
                @if (! empty($item['count']))
                    {{-- the number when the menu is open; a dot on the icon when it is folded (app.css) --}}
                    <span class="sidebar-label badge ml-auto bg-amber-400/20 text-amber-200">{{ $item['count'] }}</span>
                    <span class="sidebar-dot absolute left-1/2 top-2 ml-1.5 hidden h-2 w-2 rounded-full bg-amber-400 ring-2 ring-[#0b1f3a]" aria-hidden="true"></span>
                @endif
            </a>
        @endforeach
        </div>
    @endforeach
</nav>

@php $day = today()->locale('th'); @endphp
{{-- whose menu this is (their department, else their role) and today's date --}}
<div class="sidebar-label px-6 py-3 border-t border-white/10 text-xs text-slate-400">
    @if ($whoAmI)
        <p class="truncate font-medium text-slate-200" title="{{ $whoAmI }}">{{ $whoAmI }}</p>
    @endif
    <p class="mt-0.5 flex items-center justify-between">
        <span>{{ $day->translatedFormat('D j M') }} {{ $day->year + 543 }}</span>
        <span>v1</span>
    </p>
</div>
