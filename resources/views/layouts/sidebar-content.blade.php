{{-- The side menu, Empire-template style: a white panel, the items in groups under small headings, the page you are on
     marked by a blue bar on the left. A group with nothing the person may open is left out (Settings > สิทธิ์การใช้งาน). --}}
<div class="sidebar-logo-row h-16 flex items-center gap-2.5 px-5 border-b border-slate-100 shrink-0">
    <img src="{{ asset('images/logo.png') }}" alt="Avatar Electric" class="w-9 h-9 object-contain shrink-0">
    <div class="sidebar-label leading-tight">
        <p class="text-[15px] font-semibold text-slate-900">Avatar Electric</p>
        <p class="text-[12px] text-slate-500">Project &amp; Production Tracking</p>
    </div>
</div>

@php
    $me = auth()->user();
    // 'active' = the routes that light the item up (default: its own route and what starts with it)
    $groups = [
        'รายงาน' => [
            ['route' => 'dashboard', 'show' => $me?->allows('page.dashboard'), 'label' => 'แดชบอร์ด', 'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
            ['route' => 'reports.today', 'show' => $me?->allows('page.today'), 'label' => 'สรุปงาน', 'icon' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
            ['route' => 'reports.projects', 'show' => $me?->allows('page.today'), 'label' => 'สรุปงานรายโครงการ', 'icon' => 'M4 5a1 1 0 011-1h4a1 1 0 011 1v5a1 1 0 01-1 1H5a1 1 0 01-1-1V5zm10 0a1 1 0 011-1h4a1 1 0 011 1v2a1 1 0 01-1 1h-4a1 1 0 01-1-1V5zM4 15a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1v-4zm10-3a1 1 0 011-1h4a1 1 0 011 1v7a1 1 0 01-1 1h-4a1 1 0 01-1-1v-7z'],
        ],
        'งาน' => [
            ['route' => 'planning.board', 'show' => $me?->allows('page.planning'), 'label' => 'งานแผนกของฉัน', 'icon' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
            ['route' => 'projects.index', 'show' => $me?->allows('page.projects'), 'label' => 'โครงการ', 'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
            ['route' => 'driver.schedule', 'show' => $me?->allows('page.driver_schedule'), 'label' => 'ตารางงานคนขับ', 'icon' => 'M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v13a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1zm3 10h2m4 0h2'],
            ['route' => 'deliveries.index', 'show' => $me?->allows('edit.delivery'), 'label' => 'งานจัดส่ง', 'icon' => 'M9 17a2 2 0 11-4 0 2 2 0 014 0zm10 0a2 2 0 11-4 0 2 2 0 014 0zM13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1m-6-1a1 1 0 001 1h1M5 17a2 2 0 104 0m-4 0a2 2 0 114 0m6 0a2 2 0 104 0m-4 0a2 2 0 114 0'],
            // Admin/PM only - the same role gate SubtaskAssignmentService enforces server-side
            ['route' => 'assignments.index', 'active' => ['assignments.*'], 'show' => $me?->canDispatchWork() && $me->allows('page.assignments'), 'label' => 'จ่ายงาน', 'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4'],
            ['route' => 'cabinets.index', 'active' => ['cabinets.*'], 'show' => $me?->allows('page.cabinets'), 'label' => 'ตู้ไฟฟ้า', 'icon' => 'M5 3h14a1 1 0 011 1v16a1 1 0 01-1 1H5a1 1 0 01-1-1V4a1 1 0 011-1zM8 7h8M8 11h8M8 15h4'],
        ],
        'ระบบ' => [
            ['route' => 'trash.index', 'active' => ['trash.*'], 'show' => $me?->canManageTrash(), 'label' => 'ถังขยะ', 'icon' => 'M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16'],
            // one entry for all settings; the tab bar inside (<x-settings-nav>) shows each person only what they may open
            ['route' => 'settings.index', 'active' => ['settings.*', 'cabinet-templates.*'], 'show' => true, 'label' => 'ตั้งค่า', 'icon' => 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065zM15 12a3 3 0 11-6 0 3 3 0 016 0z'],
        ],
    ];
@endphp

<nav class="flex-1 overflow-y-auto py-3">
    @foreach ($groups as $heading => $items)
        @php $items = array_filter($items, fn ($item) => $item['show']); @endphp
        @continue (! $items)
        <p class="sidebar-label px-6 pb-1.5 pt-3 text-[12px] font-semibold text-slate-400">{{ $heading }}</p>
        @foreach ($items as $item)
            @php $active = request()->routeIs(...($item['active'] ?? [$item['route'].'*'])); @endphp
            <a href="{{ route($item['route']) }}" title="{{ $item['label'] }}" aria-label="{{ $item['label'] }}" @if ($active) aria-current="page" @endif
               class="relative flex items-center gap-3 px-6 py-2.5 text-sm transition-colors
                      {{ $active ? 'bg-blue-50 font-semibold text-blue-700 before:absolute before:inset-y-1.5 before:left-0 before:w-[3px] before:rounded-r before:bg-blue-600' : 'font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}">
                <svg class="w-5 h-5 shrink-0 {{ $active ? 'text-blue-600' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $item['icon'] }}" /></svg>
                <span class="sidebar-label">{{ $item['label'] }}</span>
            </a>
        @endforeach
    @endforeach
</nav>

<div class="sidebar-label px-6 py-4 border-t border-slate-100 text-[12px] text-slate-400">
    V1 &middot; Core Architecture
</div>
