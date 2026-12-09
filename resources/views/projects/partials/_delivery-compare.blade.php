{{-- One round's vehicles (รถบริษัท): what PM asked for on the left beside what the delivery department put on it on the
     right - shown as they are, PM judges them. Needs $d (ProjectDelivery with vehicles.vehicle). --}}
<div class="mb-2 grid gap-2 text-xs sm:grid-cols-2">
    <div class="rounded-lg border border-slate-200 bg-slate-50 p-2.5">
        <p class="mb-1.5 font-semibold text-slate-500">PM ขอ</p>
        <ul class="space-y-1">
            @forelse ($d->typeCounts() as $type => $n)
                <li class="flex items-baseline gap-2"><span class="font-medium text-slate-900">{{ $type }}</span><span class="ml-auto shrink-0 tabular-nums text-slate-700">{{ $n }} คัน</span></li>
            @empty
                <li class="text-slate-500">ไม่ได้ระบุรถ</li>
            @endforelse
            <li class="mt-1 flex items-baseline gap-2 border-t border-slate-200 pt-1"><span class="text-slate-600">คน</span><span class="ml-auto tabular-nums text-slate-700">{{ $d->crew_size ? $d->crew_size.' คน' : '-' }}</span></li>
        </ul>
    </div>
    <div class="rounded-lg border border-slate-200 p-2.5">
        <p class="mb-1.5 font-semibold text-slate-500">แผนกจัดส่งจัดให้</p>
        @if ($d->isOpen())
            <p class="text-slate-500">ยังไม่ได้จัดรถ / คน</p>
        @else
            <ul class="space-y-1">
                @foreach ($d->vehicles as $v)
                    <li>
                        <span class="block font-medium text-slate-900">{{ $v->name() }}</span>
                        @if ($v->people())<span class="block text-slate-500">{{ implode(', ', $v->people()) }}</span>@endif
                    </li>
                @endforeach
                <li class="mt-1 flex items-baseline gap-2 border-t border-slate-200 pt-1"><span class="text-slate-600">คน</span><span class="ml-auto tabular-nums text-slate-700">{{ count($d->people()) }} คน</span></li>
            </ul>
        @endif
    </div>
</div>
