{{--
    Where this page is, under its title in the top bar: each level a link back to it, the last one (this page) plain.
    :items = [['โครงการ', route('projects.index')], [$project->project_no, route('projects.show', $project)], ['แก้ไข']]
    Hidden on a phone (the bar keeps its room for the title; x-back-link is there). DESIGN.md.
--}}
@props(['items'])

<nav aria-label="ตำแหน่งของหน้านี้" {{ $attributes->merge(['class' => 'hidden min-w-0 items-center gap-1 text-xs leading-tight text-slate-500 sm:flex']) }}>
    @foreach ($items as $i => $item)
        @if ($i)
            <svg class="h-3 w-3 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
        @endif
        @if (! $loop->last && ($item[1] ?? null))
            <a href="{{ $item[1] }}" class="max-w-[14rem] shrink-0 truncate text-blue-700 hover:underline">{{ $item[0] }}</a>
        @else
            <span class="min-w-0 truncate" @if ($loop->last) aria-current="page" @endif>{{ $item[0] }}</span>
        @endif
    @endforeach
</nav>
