{{-- แฟ้มโครงการ (2026-12-03): the project page's left column, kept in sight while the work scrolls on the right - its head
     (name, SO, customer, status, following, the ⋯ menu), then every field of the project open, grouped, never folded.
     Needs $overview, $dates, $canDates, $sizes, $followers (ProjectController::show + App\Services\ProjectPage). --}}
@php
    $s = $overview['summary'];
    $baht = fn ($v) => $v !== null ? number_format((float) $v, 2) : null;
    $canContact = auth()->user()->allows('data.contact');   // Settings > สิทธิ์การใช้งาน
    $canFinance = auth()->user()->allows('data.finance');
    $daysLeft = $project->isLocked() ? null : $project->days_remaining;
    // รอฝ่ายขายแจ้งกำหนดส่ง (ProjectDates): in place of the countdown, and its two ways out - the dates came / the old ones stand
    $pendingTools = '';
    if ($project->isDuePending()) {
        $daysLeft = null;
        $pendingTools = ' <span class="badge ml-1 bg-indigo-100 text-indigo-800">'.e($project->duePendingLabel()).'</span>'
            .'<span class="mt-1 block text-xs font-normal text-slate-600">ตั้งแต่ '.$project->due_pending_at->thaiDate().' · ยังไม่ต้องลงวัน</span>'
            .(auth()->user()->canDispatchWork() ? '<span class="mt-1 flex flex-wrap gap-1.5">'
                .'<button type="button" x-on:click="$dispatch(\'open-modal\', \'project-dates\')" class="btn btn-primary btn-sm">ได้วันแล้ว · ลงวันใหม่</button>'
                .'<form method="POST" action="'.e(route('projects.dates.pending', $project)).'" class="inline">'.csrf_field().'<input type="hidden" name="action" value="cancel">'
                .'<button type="submit" class="btn btn-ghost btn-xs text-slate-600">ยกเลิกการรอ · ใช้วันเดิม</button></form>'
                .'</span>' : '');
    }
    // เลื่อน / แก้วัน (App\Services\ProjectDates): how many rounds, beside the due date, and the button for Admin / PM (windows: _dates)
    $open = fn (string $modal) => 'x-on:click="$dispatch(\'open-modal\', \''.$modal.'\')"';
    $dateTools = ($dates['rounds']
            ? ' <button type="button" '.$open('project-date-history').' class="mt-1 inline-block max-w-full rounded-full bg-orange-100 text-left px-2 py-0.5 text-xs font-bold text-orange-800 hover:bg-orange-200">เลื่อนแล้ว '
                .$dates['rounds'].' ครั้ง'.($dates['days'] ? ' · '.($dates['days'] > 0 ? '+' : '').$dates['days'].' วัน' : '').' ›</button>'
            : ($dates['changes']->isNotEmpty() ? ' <button type="button" '.$open('project-date-history').' class="text-xs font-semibold text-blue-700 hover:underline">ประวัติ ›</button>' : ''))
        .($canDates && $project->due_date ? ' <button type="button" '.$open('project-dates').' class="btn btn-secondary btn-xs mt-1 inline-block">เลื่อน / แก้วัน</button>' : '');
    $muted = fn (string $t) => ' <span class="font-normal text-slate-600">'.$t.'</span>';

    // [label, value (null = not filled in yet), extra dd classes]. Legacy fields the form no longer asks for (ใบสั่งขาย,
    // เจ้าของโครงการ) appear only when an older project still has a value.
    $groups = [
        'งาน' => array_values(array_filter([
            ['ประเภทงาน', $project->jobType ? e($project->jobType->name) : null, ''],
            ['ตู้', $s['total'].' ตู้'.($sizes->isNotEmpty() ? $muted('· '.e($sizes->keys()->first()).($sizes->count() > 1 ? ' และอีก '.($sizes->count() - 1).' ขนาด' : '')) : ''), 'tabular-nums'],
            ['เลขที่ PO', $project->po_no ? e($project->po_no) : null, ''],
            ['เลข AVT', $project->avt_no ? e($project->avt_no) : null, ''],
            $project->sales_order_no ? ['ใบสั่งขาย / อ้างอิง', e($project->sales_order_no), ''] : null,
        ])),
        'กำหนดการ' => array_values(array_filter([
            ['วันเริ่ม', $project->start_date?->thaiDate(), 'tabular-nums'],
            ['วันครบกำหนด', $project->due_date ? ($project->isDuePending() ? '' : $project->due_date->thaiDate()).($daysLeft !== null
                ? ' <span class="badge '.($daysLeft < 0 ? 'bg-red-100 text-red-700' : ($daysLeft <= 7 ? 'bg-orange-100 text-orange-700' : 'bg-slate-100 text-slate-600')).'">'
                    .($daysLeft < 0 ? 'เลยกำหนด '.abs($daysLeft).' วัน' : ($daysLeft === 0 ? 'ครบกำหนดวันนี้' : 'เหลือ '.$daysLeft.' วัน')).'</span>' : '').$pendingTools.$dateTools : null, 'tabular-nums'],
            $dates['rounds'] && $dates['firstDue'] ? ['ตอนแรก', '<span class="font-normal text-slate-500 line-through">'.$dates['firstDue']->thaiDate().'</span>', 'tabular-nums'] : null,
            ['วันทำงานคงเหลือ', $s['workingDaysLeft'] !== null ? $s['workingDaysLeft'].' วัน (จ.–ศ.)' : '-', ''],   // worked out from the due date, never typed in
        ])),
        'ทีมและการติดต่อ' => array_values(array_filter([
            ['PM', $project->projectManager ? e($project->projectManager->name) : null, ''],
            ['ทีม', $project->team ? e($project->team->name) : null, ''],
            $project->project_owner ? ['เจ้าของโครงการ', e($project->project_owner), ''] : null,
            $canContact ? ['เบอร์ลูกค้า', $project->customer_phone
                ? '<a href="tel:'.e(preg_replace('/[^0-9+]/', '', $project->customer_phone)).'" class="text-blue-700 hover:underline">'.e($project->customer_phone).'</a>' : null, 'tabular-nums'] : null,
        ])),
    ];
    $money = array_values(array_filter([
        ['เงื่อนไขการชำระ', $project->payment_terms ? e($project->payment_terms) : null, ''],
        $canFinance ? ['มูลค่างาน (ก่อน VAT)', $baht($project->contract_value), 'tabular-nums'] : null,
        $canFinance && $project->contract_value !== null ? ['รวม VAT 7%', $baht($project->contractValueWithVat()), 'tabular-nums text-ae-navy'] : null,
        $canFinance ? ['Margin', $project->margin !== null ? $baht($project->margin).($project->marginPercent() !== null ? ' · '.$project->marginPercent().' %' : '') : null, 'tabular-nums'] : null,
    ]));
    $risk = ['on_track' => ['ทันตามเวลา', 'bg-emerald-50 text-emerald-800', 'bg-emerald-500'], 'watch' => ['เฝ้าระวัง', 'bg-orange-50 text-orange-800', 'bg-orange-500'],
        'behind' => ['ช้ากว่าเวลา', 'bg-red-50 text-red-800', 'bg-red-500']][$s['pace'] ?? ''] ?? null;
    $following = $followers->contains('id', auth()->id());
    // who follows it, said by team: the team's people (source sales) as the ทีม's name, then whoever pressed ติดตาม themselves
    $own = $followers->reject(fn ($u) => $u->pivot?->source === \App\Services\ProjectFollowers::SALES);
    $teamName = $project->team && $own->count() < $followers->count() ? $project->team->name : null;
    $names = collect([$teamName])->merge($own->pluck('name'))->filter()->implode(', ');
    $followText = $teamName ? $teamName.($own->isNotEmpty() ? ' +'.$own->count().' คน' : '') : ($followers->isNotEmpty() ? $followers->count().' คน' : '');
@endphp
<aside aria-label="แฟ้มโครงการ"
       class="card rounded-2xl divide-y divide-slate-100 shadow-[0_1px_2px_rgba(11,31,58,.05),0_6px_18px_-12px_rgba(11,31,58,.18)] lg:sticky lg:top-20 lg:max-h-[calc(100vh-6rem)] lg:overflow-y-auto">
    {{-- หัวโครงการ --}}
    <section aria-label="หัวโครงการ" class="p-4">
        <h1 class="text-xl font-semibold leading-snug text-ae-navy">{{ $project->project_name }}</h1>
        <p class="mt-0.5 flex flex-wrap gap-x-3.5 text-sm text-slate-600">
            <span class="font-bold tabular-nums text-slate-900">{{ $project->project_no }}</span>
            @if ($project->customer_name)<span>{{ $project->customer_name }}</span>@endif
        </p>
        <div class="mt-2.5 flex flex-wrap items-center gap-1.5">
            <x-project-status :status="$project->status" />
            <x-priority-flag :priority="$project->priority" />
            @if ($risk)
                <span class="badge gap-1.5 {{ $risk[1] }}"><span class="h-1.5 w-1.5 rounded-full {{ $risk[2] }}"></span>{{ $risk[0] }}</span>
            @endif
        </div>
        <div class="mt-3 flex flex-wrap items-center gap-2">
            {{-- "ติดตามโครงการ": anyone who sees the project (ProjectFollowers); its ทีม's people follow it already. Who follows it:
                 the team's name (+ how many more) on the button, the team and the names of the others when pointed at --}}
            <form method="POST" action="{{ route('projects.follow', $project) }}">
                @csrf
                <button class="inline-flex h-10 items-center gap-1.5 rounded-lg border px-2.5 text-xs font-semibold sm:h-9 {{ $following ? 'border-blue-200 bg-blue-50 text-blue-700 hover:bg-blue-100' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50' }}"
                        title="{{ $names ? 'ผู้ติดตาม: '.$names.' · ' : '' }}{{ $following ? 'กดเพื่อเลิกติดตาม' : 'รับแจ้งเตือนความเคลื่อนไหวของโครงการนี้' }}" aria-pressed="{{ $following ? 'true' : 'false' }}">
                    <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
                    {{ $following ? 'ติดตามอยู่' : 'ติดตามโครงการ' }}
                    @if ($followText)<span class="tabular-nums">· {{ $followText }}</span>@endif
                </button>
            </form>
            @editplan
            <a href="{{ route('projects.edit', $project) }}" class="btn btn-secondary btn-sm h-10 sm:h-9">แก้ไขโครงการ</a>
            {{-- the rest of the actions; deleting moves the whole project to the trash, so it sits last --}}
            <div class="relative" x-data="{ menu: false }" @click.outside="menu = false" @keydown.escape="menu = false">
                <button type="button" @click="menu = ! menu" :aria-expanded="menu" aria-haspopup="true" aria-label="เมนูเพิ่มเติม"
                        class="flex h-10 w-10 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 sm:h-9 sm:w-9">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg>
                </button>
                <div x-show="menu" x-cloak x-transition.opacity class="absolute left-0 z-30 mt-1 w-52 overflow-hidden rounded-xl border border-slate-200 bg-white p-1 text-sm shadow-xl">
                    @if (! $project->isLocked() && $project->due_date)
                        <button type="button" @click="menu = false; tab = 'info'; $nextTick(() => $dispatch('open-modal', 'project-dates'))" class="block w-full rounded-lg px-3 py-2 text-left font-medium text-slate-700 hover:bg-slate-50">เลื่อน / แก้วันโครงการ</button>
                        <div class="my-1 h-px bg-slate-100"></div>
                    @endif
                    <form method="POST" action="{{ route('projects.destroy', $project) }}" data-confirm="ลบโครงการ {{ $project->project_no }}?" data-confirm-body="ตู้และงานทั้งหมดใต้โครงการจะย้ายไปถังขยะ Admin / PM กู้คืนได้" data-confirm-ok="ลบโครงการ" data-confirm-type="{{ $project->project_no }}">
                        @csrf @method('DELETE')
                        <button class="block w-full rounded-lg px-3 py-2 text-left font-medium text-red-600 hover:bg-red-50">ลบโครงการ</button>
                    </form>
                </div>
            </div>
            @endeditplan
        </div>
    </section>

    {{-- ข้อมูลโครงการ: every field, open --}}
    <section aria-label="ข้อมูลโครงการ" class="p-4">
        <h2 class="text-base font-semibold text-ae-navy">ข้อมูลโครงการ</h2>
        @foreach ($groups as $title => $rows)
            <h3 class="mt-3 text-xs font-semibold text-slate-500">{{ $title }}</h3>
            <dl class="mt-0.5 grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 text-sm">
                @foreach ($rows as [$label, $value, $class])
                    <dt class="border-b border-slate-100 py-1.5 text-xs leading-5 text-slate-600">{{ $label }}</dt>
                    <dd class="min-w-0 break-words border-b border-slate-100 py-1.5 {{ $value === null ? 'text-slate-500' : 'font-semibold text-slate-900 '.$class }}">{!! $value ?? 'ยังไม่ระบุ' !!}</dd>
                @endforeach
            </dl>
        @endforeach
    </section>

    {{-- สัญญาและการเงิน, the warranty and the description: longer words get the whole width --}}
    <section aria-label="สัญญาและการเงิน" class="p-4">
        <h2 class="text-base font-semibold text-ae-navy">สัญญาและการเงิน</h2>
        <dl class="mt-1.5 grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 text-sm">
            @foreach ($money as [$label, $value, $class])
                <dt class="border-b border-slate-100 py-1.5 text-xs leading-5 text-slate-600">{{ $label }}</dt>
                <dd class="min-w-0 break-words border-b border-slate-100 py-1.5 {{ $value === null ? 'text-slate-500' : 'font-semibold text-slate-900 '.$class }}">{!! $value ?? 'ยังไม่ระบุ' !!}</dd>
            @endforeach
        </dl>
        @if ($project->warranty)
            <h3 class="mt-3 text-xs font-semibold text-slate-500">การรับประกัน</h3>
            <p class="mt-0.5 whitespace-pre-line text-sm leading-relaxed text-slate-800">{{ $project->warranty }}</p>
        @endif
        {{-- คำอธิบาย: a long one shows 3 lines until "อ่านต่อ" --}}
        <div x-data="{ all: false, long: false }" x-init="$nextTick(() => { long = $refs.text && $refs.text.scrollHeight > $refs.text.clientHeight + 2 })">
            <h3 class="mt-3 text-xs font-semibold text-slate-500">คำอธิบาย</h3>
            @if ($project->description)
                <p x-ref="text" class="mt-0.5 whitespace-pre-line text-sm leading-relaxed text-slate-800" :class="all ? '' : 'line-clamp-3'">{{ $project->description }}</p>
                <button type="button" x-show="long || all" x-cloak @click="all = ! all" :aria-expanded="all" class="mt-1 text-xs font-semibold text-blue-700 hover:underline" x-text="all ? 'ย่อ' : 'อ่านต่อ'">อ่านต่อ</button>
            @else
                <p class="mt-0.5 text-sm text-slate-500">ยังไม่มีคำอธิบาย</p>
            @endif
        </div>
    </section>
</aside>
