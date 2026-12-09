{{-- A project's PMO status the way Planning shows it (its Thai name, Project::$statuses - 2026-12-02: no longer English): a lamp
     (dot) in the status colour on a light tint of it, in the .badge shape. --}}
@props(['status'])
@php
    $color = \App\Services\PlanningBoard::statusColor($status);
    $label = \App\Models\Project::$statuses[$status] ?? $status;
@endphp
<span {{ $attributes->merge(['class' => 'badge gap-1.5']) }}
      style="background: {{ $color }}1f; color: color-mix(in srgb, {{ $color }} 70%, #0f172a)">
    <span class="h-1.5 w-1.5 rounded-full" style="background: {{ $color }}"></span>{{ $label }}
</span>
