{{-- The top row of the project page's ภาพรวม (2026-12-03): สถานะโครงการ (time left and work done first, the tube, the
     step it is at), then FAT and การจัดส่ง small - their latest two rounds, two lines each; "รายละเอียด" opens their panels
     (_fat / _delivery, through the pmo-fat / pmo-delivery events). Three across on a wide screen, the status over the two
     on a laptop, one under another on a phone. Needs $overview, $fats, $fatCabinets, $hdrRounds, $hdrCanAppt (ProjectPage). --}}
@use('App\Models\ProjectDelivery', 'PD')
@use('App\Models\ProjectFat', 'PF')
@php
    $s = $overview['summary'];
    $today = today();
    $dShort = fn ($d) => $d ? $d->format('j').' '.['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'][$d->month]
        .($d->year !== $today->year ? ' '.substr((string) ($d->year + 543), 2) : '') : '';
    $span = fn ($a, $b) => $dShort($a).($b && $b->gt($a) ? ' – '.$dShort($b) : '');
    $closed = $project->status === 'completed';

    // ---- สถานะโครงการ ----
    $left = $project->isLocked() || $project->isDuePending() ? null : $project->days_remaining;
    $leftBig = match (true) {
        $closed => ['ปิดแล้ว', ''],
        $project->isDuePending() => ['รอ', 'กำหนดส่ง'],
        $left === null => ['-', ''],
        $left < 0 => [abs($left), 'วัน เลยกำหนด'],
        default => [$left, 'วัน'],
    };
    $leftSub = $project->due_date && ! $project->isDuePending()
        ? 'ครบกำหนด '.$dShort($project->due_date).($s['workingDaysLeft'] !== null && ! $closed ? ' · ทำงาน '.$s['workingDaysLeft'].' วัน' : '')
        : ($project->isDuePending() ? \App\Models\Project::PENDING_LABEL : 'ยังไม่มีวันครบกำหนด');
    $pace = ['on_track' => ['ทันตามเวลา', 'text-emerald-700'], 'watch' => ['เฝ้าระวัง', 'text-orange-700'], 'behind' => ['ช้ากว่าเวลา', 'text-red-700']][$s['pace'] ?? ''] ?? null;
    $lateTasks = collect($overview['rows'])->sum('lateTasks');
    // the tube: its fill = the work done, the dark tick = how far the time has gone (start → due); the blue short of the
    // tick = the work behind the time. No tick once closed or with no dates to count from.
    $work = max(0, min(100, (int) $s['progress']));
    $time = $closed || $s['timeElapsed'] === null ? null : max(0, min(100, (int) $s['timeElapsed']));
    $tickAlign = $time === null ? '' : ($time < 15 ? 'left-0' : ($time > 85 ? 'right-0' : 'left-1/2 -translate-x-1/2'));

    // ---- FAT ----
    $fatLatest = $fats->last();
    $passedAll = $fats->where('status', PF::PASSED)->contains(fn ($f) => ! $f->cabinet_ids);
    $passedCount = $passedAll ? $s['total'] : $fats->where('status', PF::PASSED)->flatMap(fn ($f) => array_map('intval', $f->cabinet_ids ?? []))->unique()->count();
    $cabNames = $fatCabinets->mapWithKeys(fn ($c) => [$c->id => $c->mo_no ?: $c->cabinet_name]);
    $fatCabs = fn (PF $f) => ! $f->cabinet_ids ? 'ทุกตู้'
        : (count($f->cabinet_ids) <= 3 ? collect($f->cabinet_ids)->map(fn ($id) => $cabNames[(int) $id] ?? null)->filter()->implode(', ') : count($f->cabinet_ids).' ตู้');
    $fatButton = match (true) {
        ! $fatLatest => '+ ลงวัน FAT',
        $fatLatest->status === PF::FAILED => 'นัด FAT รอบใหม่',
        $fatLatest->status === PF::SCHEDULED && ! $fatLatest->date_pending_at && $fatLatest->daysTo() < 0 => 'บันทึกผล FAT',
        default => 'แก้วัน FAT',
    };

    // ---- การจัดส่ง: the next round to go first, then the latest gone ----
    $toGo = $hdrRounds->where('status', '!=', PD::DELIVERED)->sortBy(fn ($d) => ($d->date_pending_at ? '9' : '0').($d->delivery_date ? $d->firstDay()->format('Ymd') : '99999999').$d->round)->values();
    $gone = $hdrRounds->where('status', PD::DELIVERED)->sortByDesc(fn ($d) => ($d->delivery_date ? $d->firstDay()->format('Ymd') : '').sprintf('%04d', $d->round))->values();
    $dlShown = $toGo->concat($gone)->take(2);
    $arrived = $gone->contains(fn ($d) => ! $d->cabinet_ids) ? $s['total'] : $gone->flatMap(fn ($d) => $d->cabinet_ids ?? [])->unique()->count();

    // ---- the step it is at: เริ่ม › ผลิต › FAT › ส่งมอบ › ปิดโครงการ ----
    $steps = ['เริ่ม', 'ผลิต', 'FAT', 'ส่งมอบ', 'ปิดโครงการ'];
    $at = match (true) {
        $closed => 5,
        ! $project->start_date || $project->start_date->gt($today) => 0,
        $s['progress'] < 100 => 1,
        $fats->isNotEmpty() && $fatLatest->status !== PF::PASSED => 2,
        $hdrRounds->isEmpty() || $toGo->isNotEmpty() => 3,
        default => 4,
    };
    $card = 'flex min-w-0 flex-col rounded-xl border border-slate-200 bg-white p-4';
    $roundBox = 'mt-2 block w-full rounded-lg border border-slate-200 px-3 py-2 text-left hover:border-slate-400 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600';
@endphp
<section aria-label="สถานะ FAT และการจัดส่ง" class="grid gap-4 md:grid-cols-2 2xl:grid-cols-3">
    {{-- สถานะโครงการ --}}
    <div class="{{ $card }} md:col-span-2 2xl:col-span-1" aria-label="สถานะโครงการ">
        <h3 class="text-base font-semibold text-ae-navy">สถานะโครงการ <span class="text-sm font-medium text-slate-500">ขั้น{{ $steps[min($at, 4)] }}</span></h3>
        <div class="mt-2 grid grid-cols-2 gap-4">
            <div>
                <p class="flex items-center gap-1.5 text-xs font-semibold text-slate-600"><span class="h-2.5 w-2.5 rounded-full bg-slate-400" aria-hidden="true"></span>เหลือเวลา</p>
                <p class="text-2xl font-bold leading-tight tabular-nums {{ $left !== null && $left < 0 ? 'text-red-700' : 'text-slate-900' }}">{{ $leftBig[0] }} <span class="text-sm font-semibold text-slate-500">{{ $leftBig[1] }}</span></p>
                <p class="text-xs text-slate-600">{{ $leftSub }}</p>
            </div>
            <div>
                <p class="flex items-center gap-1.5 text-xs font-semibold text-slate-600"><span class="h-2.5 w-2.5 rounded-full {{ $work >= 100 ? 'bg-emerald-600' : 'bg-blue-600' }}" aria-hidden="true"></span>งานเสร็จ</p>
                <p class="text-2xl font-bold leading-tight tabular-nums text-slate-900">{{ $s['progress'] }}<span class="text-sm font-semibold text-slate-500">%</span></p>
                @if ($work >= 100)
                    <p class="text-xs font-semibold text-emerald-700">ผลิตครบทุกตู้</p>
                @elseif ($pace)
                    <p class="text-xs font-semibold {{ $pace[1] }}">{{ $pace[0] }}</p>
                @endif
            </div>
        </div>
        <div class="relative {{ $time === null ? 'mt-3' : 'mt-8' }}" role="img" aria-label="งานเสร็จ {{ $work }}%{{ $time !== null ? ' เวลาผ่านไป '.$time.'%' : '' }}">
            <div class="h-5 overflow-hidden rounded-full bg-slate-100">
                <div class="flex h-full items-center justify-end rounded-full pr-1.5 {{ $work >= 100 ? 'bg-emerald-600' : 'bg-blue-600' }}" style="width: {{ $work }}%">
                    @if ($work >= 18)<span class="text-xs font-semibold leading-none text-white tabular-nums">{{ $work }}%</span>@endif
                </div>
            </div>
            @if ($time !== null)
                <span class="absolute -top-1 h-7 w-[3px] -translate-x-1/2 rounded-sm bg-slate-900" style="left: {{ $time }}%" aria-hidden="true">
                    <span class="absolute bottom-8 {{ $tickAlign }} whitespace-nowrap text-xs font-semibold text-slate-900">วันนี้ · เวลา {{ $time }}%</span>
                </span>
            @endif
        </div>
        @if ($project->start_date || ($project->due_date && ! $project->isDuePending()))
            <p class="mt-1 flex justify-between text-xs text-slate-500">
                <span>@if ($project->start_date)เริ่ม {{ $dShort($project->start_date) }}@endif</span>
                <span>@if ($project->due_date && ! $project->isDuePending())ครบ {{ $dShort($project->due_date) }}@endif</span>
            </p>
        @endif
        <p class="mt-3 border-t border-slate-100 pt-2 text-xs text-slate-600">ตู้เสร็จ <b class="tabular-nums text-slate-900">{{ $s['completed'] }} / {{ $s['total'] }}</b>
            · งานเลยกำหนด <b class="tabular-nums {{ $lateTasks ? 'text-red-700' : 'text-slate-900' }}">{{ $lateTasks }}</b></p>
        <ol class="mt-2 grid grid-cols-5 gap-1" aria-label="ขั้นของโครงการ">
            @foreach ($steps as $i => $step)
                <li class="min-w-0">
                    <span class="block h-1.5 rounded-full {{ $i < $at ? 'bg-emerald-600' : ($i === $at ? 'bg-blue-600' : 'bg-slate-200') }}" aria-hidden="true"></span>
                    <span class="mt-1 block truncate text-center text-xs leading-tight {{ $i === $at ? 'font-semibold text-blue-800' : ($i < $at ? 'text-emerald-800' : 'text-slate-500') }}">{{ $step }}<span class="sr-only">{{ $i < $at ? ' (ผ่านแล้ว)' : ($i === $at ? ' (ขั้นนี้)' : '') }}</span></span>
                </li>
            @endforeach
        </ol>
    </div>

    {{-- FAT --}}
    <div class="{{ $card }}" aria-label="FAT">
        <div class="flex flex-wrap items-baseline gap-x-2">
            <h3 class="text-base font-semibold text-ae-navy">FAT</h3>
            @if ($fats->isNotEmpty())<span class="text-xs text-slate-600">ผ่าน <b class="tabular-nums text-slate-900">{{ $passedCount }} / {{ $s['total'] }}</b> ตู้</span>@endif
            @if ($fats->isNotEmpty())
                <button type="button" @click="$dispatch('pmo-fat', 'show')" class="ml-auto inline-flex min-h-9 items-center text-xs font-semibold text-blue-700 hover:underline">รายละเอียด</button>
            @endif
        </div>
        @forelse ($fats->reverse()->take(2) as $f)
            @php
                $d = $f->date_pending_at ? null : $f->daysTo();
                $when = $f->date_pending_at ? 'รอกำหนดส่ง' : $span($f->fat_date, $f->fat_end_date).($f->fat_time ? ' · '.$f->fat_time.' น.' : '');
                $note = match (true) {
                    $d === null => $f->status === PF::FAILED && $f->note ? \Illuminate\Support\Str::limit($f->note, 60) : null,
                    $d < 0 => ['เลย '.abs($d).' วัน · ยังไม่บันทึกผล', 'font-semibold text-red-700'],
                    $d === 0 => ['วันนี้', 'font-semibold text-blue-700'],
                    default => ['อีก '.$d.' วัน', ''],
                };
            @endphp
            <button type="button" @click="$dispatch('pmo-fat', 'show')" class="{{ $roundBox }} {{ $loop->first ? '' : 'bg-slate-50' }}">
                <span class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
                    <b class="text-slate-900">รอบ {{ $f->round }}</b><span class="tabular-nums text-slate-700">{{ $when }}</span>
                    <span class="badge st-pill ml-auto" style="--c: {{ $f->stateColor($project) }}">{{ $f->statusLabel() }}</span>
                </span>
                <span class="mt-0.5 block truncate text-xs text-slate-600">{{ $fatCabs($f) }}@if (is_array($note)) · <span class="{{ $note[1] }}">{{ $note[0] }}</span>@elseif ($note) · {{ $note }}@endif</span>
            </button>
        @empty
            <p class="mt-2 text-sm text-slate-500">ยังไม่ได้นัด FAT</p>
        @endforelse
        @if ($hdrCanAppt)
            <button type="button" @click="$dispatch('pmo-fat', 'edit')" class="btn btn-secondary btn-sm mt-3 self-start {{ $fatLatest ? '' : 'border-dashed' }}">{{ $fatButton }}</button>
        @elseif (($canFatResult ?? false) && $fatLatest && ! $fatLatest->date_pending_at && ! $fatLatest->fat_date->isAfter($today))
            <button type="button" @click="$dispatch('pmo-fat', 'result')" class="btn {{ $fatLatest->status === PF::SCHEDULED ? 'btn-primary' : 'btn-secondary' }} btn-sm mt-3 self-start">{{ $fatLatest->status === PF::SCHEDULED ? 'บันทึกผล FAT' : 'แก้ผล FAT' }}</button>
        @endif
    </div>

    {{-- การจัดส่ง --}}
    <div class="{{ $card }}" aria-label="การจัดส่ง">
        <div class="flex flex-wrap items-baseline gap-x-2">
            <h3 class="text-base font-semibold text-ae-navy">การจัดส่ง</h3>
            @if ($hdrRounds->isNotEmpty())<span class="text-xs text-slate-600">ส่งถึง <b class="tabular-nums text-slate-900">{{ $arrived }} / {{ $s['total'] }}</b> ตู้</span>@endif
            @if ($hdrRounds->isNotEmpty())
                <button type="button" @click="$dispatch('pmo-delivery', 'show')" class="ml-auto inline-flex min-h-9 items-center text-xs font-semibold text-blue-700 hover:underline">รายละเอียด</button>
            @endif
        </div>
        @forelse ($dlShown as $r)
            @php
                $isNext = $r->is($toGo->first());
                $in = $isNext && $r->delivery_date && ! $r->date_pending_at ? (int) $today->diffInDays($r->firstDay(), false) : null;
                $when = $r->date_pending_at ? 'รอกำหนดส่ง' : ($r->delivery_date ? $span($r->firstDay(), $r->lastDay()).($r->delivery_time ? ' · '.$r->delivery_time.' น.' : '') : 'ยังไม่ลงวัน');
                $tail = match (true) {
                    $r->status === PD::DELIVERED => [$r->invoice_no ? 'IV '.$r->invoice_no : 'ยังไม่มีเลข IV', $r->invoice_no ? '' : 'font-semibold text-amber-700'],
                    $r->status === PD::REJECTED => ['ขนส่งไม่รับงาน', 'font-semibold text-red-700'],
                    $in === null => null,
                    $in < 0 => ['เลยวันส่ง '.abs($in).' วัน', 'font-semibold text-orange-700'],
                    $in === 0 => ['วันนี้', 'font-semibold text-blue-700'],
                    default => ['อีก '.$in.' วัน', ''],
                };
            @endphp
            <button type="button" @click="$dispatch('pmo-delivery', {{ $r->id }})" class="{{ $roundBox }} {{ $r->status === PD::DELIVERED ? 'bg-slate-50' : '' }}">
                <span class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
                    <b class="text-slate-900">รอบ {{ $r->round }}</b><span class="tabular-nums text-slate-700">{{ $when }}</span>
                    <span class="badge st-pill ml-auto" style="--c: {{ $r->stateColor() }}">{{ $r->stateLabel() }}</span>
                </span>
                <span class="mt-0.5 block truncate text-xs text-slate-600">{{ $r->cabinetsText() }}@if ($tail) · <span class="{{ $tail[1] }}">{{ $tail[0] }}</span>@endif</span>
                {{-- รถบริษัท: how many PM asked for, how many were put on it (as they are; PM judges them) --}}
                @if ($r->method === PD::COMPANY && ($r->vehicle_types || $r->vehicles->isNotEmpty()))
                    <span class="mt-0.5 block text-xs text-slate-600">รถ @if ($r->vehicle_types)PM ขอ <b class="tabular-nums text-slate-900">{{ count($r->vehicle_types) }}</b> · @endif @if ($r->isOpen())ยังไม่จัดรถ@else จัดให้ <b class="tabular-nums text-slate-900">{{ $r->vehicles->count() }}</b> คัน@endif</span>
                @endif
            </button>
        @empty
            <p class="mt-2 text-sm text-slate-500">ยังไม่ได้นัดส่ง</p>
        @endforelse
        <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1">
            @if ($hdrCanAppt)
                <button type="button" @click="$dispatch('pmo-delivery', 'new')" class="btn btn-primary btn-sm">ลงวันส่งมอบ</button>
            @endif
            @if ($hdrRounds->count() > $dlShown->count())
                <button type="button" @click="$dispatch('pmo-delivery', 'show')" class="inline-flex min-h-9 items-center text-xs font-semibold text-blue-700 hover:underline">ดูทุกรอบ ({{ $hdrRounds->count() }} รอบ)</button>
            @endif
        </div>
    </div>
</section>
