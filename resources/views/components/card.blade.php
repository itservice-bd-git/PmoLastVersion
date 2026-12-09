@props(['title' => null, 'subtitle' => null])

<div {{ $attributes->merge(['class' => 'card']) }}>
    @if ($title)
        {{-- the actions drop under the title on a narrow screen rather than squeezing it --}}
        <div class="card-header">
            <div class="min-w-0 flex-1 basis-64">
                <h3 class="card-title">{{ $title }}</h3>
                @if ($subtitle)
                    <p class="card-subtitle">{{ $subtitle }}</p>
                @endif
            </div>
            @isset($actions)
                <div class="shrink-0">{{ $actions }}</div>
            @endisset
        </div>
    @endif
    <div class="card-body">
        {{ $slot }}
    </div>
</div>
