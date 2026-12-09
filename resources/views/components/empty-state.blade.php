{{--
    "Nothing here": a quiet line icon, what is empty (title), why or what to do next (text), and the way to do it (slot: a
    .btn, only for who may). Use it for a list, a table (inside <td colspan>) or a tab that has nothing yet - DESIGN.md.
    <x-empty-state icon="cabinet" title="ยังไม่มีตู้ในโครงการนี้" text="เพิ่มตู้จากแม่แบบ แล้วจ่ายงานให้แต่ละแผนกได้">
        <a href="…" class="btn btn-primary btn-sm">เพิ่มตู้</a>
    </x-empty-state>
    compact: less room above and below, for a small card or a panel.
--}}
@props(['title', 'text' => null, 'icon' => 'inbox', 'compact' => false])

@php
    $icons = [
        'inbox' => 'M4 13h4l1.5 2.5h5L16 13h4M4 13l2.2-7.3A1 1 0 017.2 5h9.6a1 1 0 01.96.7L20 13M4 13v5a1 1 0 001 1h14a1 1 0 001-1v-5',
        'search' => 'M21 21l-5.2-5.2M10.5 17a6.5 6.5 0 100-13 6.5 6.5 0 000 13z',
        'project' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
        'cabinet' => 'M5 3h14a1 1 0 011 1v16a1 1 0 01-1 1H5a1 1 0 01-1-1V4a1 1 0 011-1zm7 0v18m-2.5-10v2m5-2v2',
        'task' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4',
        'note' => 'M4 5a1 1 0 011-1h14a1 1 0 011 1v10a1 1 0 01-1 1H9l-5 4V5z',
        'bell' => 'M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2a2 2 0 01-.6 1.4L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9',
        'rule' => 'M4 21V4m0 0h11l-1.5 4L15 12H4',
        'users' => 'M16 19v-1a4 4 0 00-4-4H6a4 4 0 00-4 4v1M9 10a3 3 0 100-6 3 3 0 000 6zm13 9v-1a4 4 0 00-3-3.87M16 4.13a3 3 0 010 5.74',
        'tag' => 'M7 7h.01M3 11.6V4a1 1 0 011-1h7.6a1 1 0 01.7.3l8.4 8.4a1 1 0 010 1.4l-7.6 7.6a1 1 0 01-1.4 0L3.3 12.3a1 1 0 01-.3-.7z',
        'truck' => 'M9 17a2 2 0 11-4 0 2 2 0 014 0zm10 0a2 2 0 11-4 0 2 2 0 014 0zM13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1',
    ];
@endphp

<div {{ $attributes->merge(['class' => 'flex flex-col items-center gap-1 px-4 text-center '.($compact ? 'py-5' : 'py-10')]) }}>
    <svg class="mb-1.5 {{ $compact ? 'h-8 w-8' : 'h-10 w-10' }} text-slate-300" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icons[$icon] ?? $icons['inbox'] }}" /></svg>
    <p class="text-sm font-semibold text-slate-700">{{ $title }}</p>
    @if ($text)
        <p class="max-w-sm text-sm text-slate-500">{{ $text }}</p>
    @endif
    @if (! $slot->isEmpty())
        <div class="mt-2.5 flex flex-wrap justify-center gap-2">{{ $slot }}</div>
    @endif
</div>
