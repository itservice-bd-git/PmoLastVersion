{{--
    While something loads (2026-12-02, UI UX Pro Max: show that it is loading, in the shape of what comes): grey bars with a
    light passing over them (app.css .skeleton), instead of a "กำลังโหลด…" line on an empty space - the space keeps its size,
    so nothing jumps when the real thing arrives. Screen readers hear "กำลังโหลด…".
    shape="rows" (default): a few lines of a list, :rows how many; shape="panel": a project's panel (title, chart, figures).
    <x-skeleton x-show="loading" class="px-5 py-6" />  ·  <x-skeleton shape="panel" x-show="loadingOne" />
--}}
@props(['shape' => 'rows', 'rows' => 3])

<div {{ $attributes->merge(['class' => 'space-y-3', 'role' => 'status']) }}>
    <span class="sr-only">กำลังโหลด…</span>
    @if ($shape === 'panel')
        <div class="skeleton h-5 w-2/3" aria-hidden="true"></div>
        <div class="skeleton h-3.5 w-1/3" aria-hidden="true"></div>
        <div class="skeleton h-28 w-full rounded-lg" aria-hidden="true"></div>
        <div class="grid grid-cols-3 gap-2" aria-hidden="true">
            <div class="skeleton h-12 rounded-lg"></div><div class="skeleton h-12 rounded-lg"></div><div class="skeleton h-12 rounded-lg"></div>
        </div>
        @for ($i = 0; $i < 3; $i++)
            <div class="flex items-center gap-3" aria-hidden="true"><div class="skeleton h-3.5 w-1/4"></div><div class="skeleton h-3.5 flex-1"></div></div>
        @endfor
    @else
        @for ($i = 0; $i < $rows; $i++)
            <div class="space-y-1.5" aria-hidden="true">
                <div class="skeleton h-3.5" style="width: {{ [72, 58, 66, 50][$i % 4] }}%"></div>
                <div class="skeleton h-3" style="width: {{ [40, 32, 46, 36][$i % 4] }}%"></div>
            </div>
        @endfor
    @endif
</div>
