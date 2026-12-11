{{--
    "ดาวน์โหลดตู้ (CSV)" on the project list: a panel from the right (as the app's other panels), in the order a person
    decides - how the file looks, which rows, which work, then the cabinet's own filters - with what will come out said
    in words at the bottom, by the download button. The projects are the list's (its filters ride along as hidden fields).
    CabinetExport reads it.
    $scope: the list's filters in words; $closedLeftOut: the default tab (closed projects not in the file).
--}}
@use('App\Models\Cabinet')
@use('App\Models\CabinetSubtask')
@use('App\Models\CabinetTask')
@use('App\Services\CabinetExport')
@php
    $levels = [
        't' => ['title' => 'Task', 'row' => 'task', 'names' => $workNames['tasks'], 'states' => CabinetExport::STATES + CabinetTask::$statuses],
        'st' => ['title' => 'Sub Task', 'row' => 'subtask', 'names' => $workNames['subtasks'], 'states' => CabinetExport::STATES + CabinetSubtask::$assignmentStatuses],
    ];
    $cabStates = ['open' => 'ยังไม่เสร็จ', 'late' => 'เลยกำหนดส่ง และยังไม่เสร็จ'] + Cabinet::$statuses;
    $shipStates = ['no' => 'ยังไม่ส่ง', 'yes' => 'ส่งแล้ว (ออกจากโรงงาน / ส่งถึง)'];
    $layoutHints = [
        'report' => 'หัวข้อโครงการ แล้วตามด้วยรายการตู้ เว้นบรรทัดก่อนโครงการถัดไป อ่านหรือพิมพ์ง่าย',
        'table' => 'หัวตารางบรรทัดเดียว ทุกแถวมีเลขโครงการและ MO กำกับ กรอง เรียง หรือทำ pivot ได้',
    ];
@endphp

<x-modal name="cabinet-export" panel maxWidth="2xl">
    <form method="GET" action="{{ route('projects.export-cabinets') }}" class="flex min-h-full flex-col"
          @submit="$dispatch('close-modal', 'cabinet-export')"
          x-init="$watch('layout', v => { if (v === 'report' && ! rows.includes('project')) rows.unshift('project') })"
          x-data="{
              layout: 'report',
              rows: {{ Js::from(CabinetExport::DEFAULT_ROWS) }},
              pick: { t: [], st: [] },
              find: { t: '', st: '' },
              state: { t: '', st: '' },
              cab: { status: '', shipped: '', from: '', to: '' },
              moreOpen: false,
              names: { t: {{ Js::from($workNames['tasks']) }}, st: {{ Js::from($workNames['subtasks']) }} },
              labels: {
                  rows: {{ Js::from(CabinetExport::ROWS) }},
                  t: {{ Js::from($levels['t']['states']) }},
                  st: {{ Js::from($levels['st']['states']) }},
              },
              shows(level, name) { const q = this.find[level].trim().toLowerCase(); return ! q || name.toLowerCase().includes(q) },
              hits(level) { return this.names[level].filter(n => this.shows(level, n)).length },
              picked(level, row) {
                  if (! this.pick[level].length) return;
                  if (! this.state[level]) this.state[level] = 'open';
                  if (! this.rows.includes(row)) this.rows.push(row);
              },
              has(row) { return this.rows.includes(row) || (row === 'project' && this.layout === 'report') },
              cabCount() { return [this.cab.status, this.cab.shipped, this.cab.from || this.cab.to].filter(Boolean).length },
              work(level, title) {
                  const n = this.pick[level], s = this.state[level];
                  if (! n.length && ! s) return '';
                  const who = n.length ? n.slice(0, 2).join(', ') + (n.length > 2 ? ' และอีก ' + (n.length - 2) + ' งาน' : '') : 'ทุก ' + title;
                  return title + ' ' + (n.length ? who : '') + (s ? (n.length ? ' ' : '') + 'ที่' + this.labels[level][s] : (n.length ? '' : who));
              },
              summary() {
                  const kinds = Object.keys(this.labels.rows).filter(k => this.has(k)).map(k => this.labels.rows[k]);
                  const what = [this.work('t', 'Task'), this.work('st', 'Sub Task')].filter(Boolean);
                  return (kinds.length ? kinds.join(' › ') : 'โครงการ › ตู้')
                      + (what.length ? ' เฉพาะ ' + what.join(' และ ') : ' ทุกงาน')
                      + (this.cabCount() ? ' (กรองตู้ ' + this.cabCount() + ' ข้อ)' : '');
              },
              reset() {
                  this.layout = 'report'; this.rows = {{ Js::from(CabinetExport::DEFAULT_ROWS) }};
                  this.pick = { t: [], st: [] }; this.find = { t: '', st: '' }; this.state = { t: '', st: '' };
                  this.cab = { status: '', shipped: '', from: '', to: '' };
              },
          }">
        @foreach (array_filter($filters, fn ($v) => $v !== null && $v !== '') as $k => $v)
            <input type="hidden" name="{{ $k }}" value="{{ $v }}">
        @endforeach

        <header class="border-b border-slate-200 px-6 pb-4 pr-16 pt-6">
            <h2 class="text-lg font-semibold text-slate-900">ดาวน์โหลดตู้ (CSV)</h2>
            <p class="mt-1 text-sm text-slate-600">
                จากโครงการ {{ number_format($projects->total()) }} รายการตามตัวกรองบนหน้านี้: <span class="font-medium text-slate-800">{{ $scope }}</span>
            </p>
            @if ($closedLeftOut)
                <p class="mt-3 flex items-start gap-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900">
                    <svg class="mt-px h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 8v5m0 3h.01"/></svg>
                    <span>ไม่รวมโครงการที่ปิดแล้ว ถ้าต้องการทุกโครงการ ให้ปิดหน้าต่างนี้แล้วเลือกแท็บ "ทั้งหมด" ก่อน</span>
                </p>
            @endif
        </header>

        <div class="flex-1 space-y-7 px-6 py-5">
            {{-- 1. how the file looks --}}
            <section aria-labelledby="ce-layout">
                <h3 id="ce-layout" class="text-sm font-semibold text-slate-900">รูปแบบไฟล์</h3>
                <div class="mt-2 grid gap-2 sm:grid-cols-2">
                    @foreach (CabinetExport::LAYOUTS as $key => $label)
                        <label class="flex cursor-pointer items-start gap-3 rounded-lg border p-3 transition-colors"
                               :class="layout === '{{ $key }}' ? 'border-blue-500 bg-blue-50 ring-1 ring-blue-500' : 'border-slate-200 hover:border-slate-300'">
                            <input type="radio" name="layout" value="{{ $key }}" x-model="layout" class="mt-0.5 border-slate-300 text-blue-600 focus:ring-blue-500">
                            <span>
                                <span class="block text-sm font-semibold text-slate-900">{{ $label }}</span>
                                <span class="mt-0.5 block text-xs text-slate-600">{{ $layoutHints[$key] }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                <p class="mt-2 text-xs text-slate-600">คอลัมน์: {{ implode(', ', CabinetExport::columns([])) }} (ถ้ามีแถว Task / Sub Task จะมีคอลัมน์ชื่องานเพิ่ม)</p>
            </section>

            {{-- 2. which kinds of row --}}
            <section aria-labelledby="ce-rows">
                <h3 id="ce-rows" class="text-sm font-semibold text-slate-900">แถวในไฟล์</h3>
                <p class="mt-0.5 text-xs text-slate-600">ติ๊กชั้นที่ต้องการ เช่น ติ๊กแค่ Sub Task จะได้เฉพาะแถว Sub Task</p>
                <div class="mt-2 flex flex-wrap items-center gap-1.5">
                    @foreach (CabinetExport::ROWS as $key => $label)
                        @if (! $loop->first)
                            <svg class="h-4 w-4 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6"/></svg>
                        @endif
                        <label class="inline-flex min-h-[2.5rem] cursor-pointer items-center gap-2 rounded-lg border px-3 text-sm transition-colors"
                               :class="has('{{ $key }}') ? 'border-blue-500 bg-blue-50 font-semibold text-blue-800' : 'border-slate-200 text-slate-700 hover:border-slate-300'"
                               @if ($key === 'project') :title="layout === 'report' ? 'แบบรายงานมีหัวข้อโครงการทุกกลุ่มเสมอ' : ''" @endif>
                            <input type="checkbox" name="rows[]" value="{{ $key }}" x-model="rows" class="rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                                   @if ($key === 'project') :disabled="layout === 'report'" @endif>
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
                <p x-show="layout === 'report'" class="mt-1.5 text-xs text-slate-500">แบบรายงานมีหัวข้อโครงการทุกกลุ่มเสมอ</p>
            </section>

            {{-- 3. which work: Task and Sub Task side by side --}}
            <section aria-labelledby="ce-work">
                <h3 id="ce-work" class="text-sm font-semibold text-slate-900">เลือกงาน</h3>
                <p class="mt-0.5 text-xs text-slate-600">ไม่เลือกชื่อ = ทุกงานในชั้นนั้น ถ้าเลือกทั้งสองชั้น Task นั้นต้องมี Sub Task ที่เลือกอยู่ข้างใน</p>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    @foreach ($levels as $level => $l)
                        <fieldset class="flex min-w-0 flex-col rounded-lg border border-slate-200">
                            <legend class="sr-only">{{ $l['title'] }}</legend>
                            <div class="flex min-h-[2.75rem] items-center gap-2 border-b border-slate-100 px-3">
                                <span class="text-sm font-semibold text-slate-900">{{ $l['title'] }}</span>
                                <span class="text-xs text-slate-600" x-text="pick.{{ $level }}.length ? 'เลือก ' + pick.{{ $level }}.length + ' งาน' : 'ทุกงาน'"></span>
                                <button type="button" x-show="pick.{{ $level }}.length" x-cloak @click="pick.{{ $level }} = []"
                                        class="ml-auto rounded px-1.5 py-1 text-xs font-semibold text-blue-700 hover:bg-blue-50">ล้าง</button>
                            </div>
                            <div class="space-y-2 p-3">
                                <label class="block">
                                    <span class="text-xs font-medium text-slate-600">สถานะ</span>
                                    <select name="{{ $level }}_status" x-model="state.{{ $level }}" class="field mt-1">
                                        <option value="">ทุกสถานะ</option>
                                        @foreach ($l['states'] as $key => $label)
                                            <option value="{{ $key }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <div class="relative">
                                    <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="m20 20-3.5-3.5"/></svg>
                                    <input type="search" x-model="find.{{ $level }}" placeholder="ค้นชื่อ {{ $l['title'] }}…" aria-label="ค้นชื่อ {{ $l['title'] }}" class="field pl-9">
                                </div>
                            </div>
                            <div class="max-h-56 overflow-y-auto overscroll-contain border-t border-slate-100 p-1.5">
                                @forelse ($l['names'] as $name)
                                    <label class="flex min-h-[2.25rem] cursor-pointer items-center gap-2.5 rounded-md px-2 text-sm text-slate-700 hover:bg-slate-50"
                                           :class="pick.{{ $level }}.includes({{ Js::from($name) }}) && 'bg-blue-50 font-medium text-blue-900 hover:bg-blue-50'"
                                           x-show="shows('{{ $level }}', {{ Js::from($name) }})">
                                        <input type="checkbox" name="{{ $level }}_names[]" value="{{ $name }}" x-model="pick.{{ $level }}"
                                               @change="picked('{{ $level }}', '{{ $l['row'] }}')" class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                                        <span class="min-w-0">{{ $name }}</span>
                                    </label>
                                @empty
                                    <p class="px-2 py-2 text-sm text-slate-500">ยังไม่มี {{ $l['title'] }}</p>
                                @endforelse
                                <p x-show="find.{{ $level }} && ! hits('{{ $level }}')" x-cloak class="px-2 py-2 text-sm text-slate-500">ไม่พบชื่อที่ค้น</p>
                            </div>
                        </fieldset>
                    @endforeach
                </div>
            </section>

            {{-- 4. the cabinet's own filters, folded away --}}
            <section class="rounded-lg border border-slate-200">
                <button type="button" @click="moreOpen = ! moreOpen" :aria-expanded="moreOpen" aria-controls="ce-cabinet"
                        class="flex min-h-[2.75rem] w-full items-center gap-2 px-3 text-left text-sm font-semibold text-slate-900 hover:bg-slate-50">
                    <svg class="h-4 w-4 text-slate-500 transition-transform" :class="moreOpen && 'rotate-90'" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6"/></svg>
                    ตัวกรองตู้
                    <span x-show="cabCount()" x-cloak class="badge bg-blue-100 text-blue-800" x-text="'ใช้อยู่ ' + cabCount()"></span>
                    <span class="ml-auto text-xs font-normal text-slate-500">สถานะตู้ · การส่งของ · กำหนดส่ง</span>
                </button>
                <div id="ce-cabinet" x-show="moreOpen" x-cloak class="grid gap-3 border-t border-slate-100 p-3 sm:grid-cols-2">
                    <label class="block">
                        <span class="text-xs font-medium text-slate-600">สถานะตู้</span>
                        <select name="cab_status" x-model="cab.status" class="field mt-1">
                            <option value="">ทุกสถานะ</option>
                            @foreach ($cabStates as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block">
                        <span class="text-xs font-medium text-slate-600">การส่งของ</span>
                        <select name="shipped" x-model="cab.shipped" class="field mt-1">
                            <option value="">ทั้งหมด</option>
                            @foreach ($shipStates as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <fieldset class="sm:col-span-2">
                        <legend class="text-xs font-medium text-slate-600">กำหนดส่งตู้ (ตั้งแต่ / ถึง)</legend>
                        <div class="mt-1 grid grid-cols-2 gap-3">
                            <input type="date" name="cab_from" x-model="cab.from" aria-label="กำหนดส่งตู้ตั้งแต่" class="field">
                            <input type="date" name="cab_to" x-model="cab.to" aria-label="กำหนดส่งตู้ถึง" class="field">
                        </div>
                    </fieldset>
                </div>
            </section>
        </div>

        {{-- what will come out, in words, by the button that makes it --}}
        <footer class="sticky bottom-0 border-t border-slate-200 bg-white px-6 py-4">
            <p class="text-sm text-slate-700"><span class="font-semibold text-slate-900">จะได้:</span> <span x-text="summary()"></span></p>
            <div class="mt-3 flex flex-wrap items-center justify-end gap-2">
                <button type="button" class="btn btn-ghost mr-auto" @click="reset()">ล้างตัวเลือก</button>
                <button type="button" class="btn btn-secondary" @click="$dispatch('close-modal', 'cabinet-export')">ยกเลิก</button>
                <button type="submit" class="btn btn-primary">ดาวน์โหลด CSV</button>
            </div>
        </footer>
    </form>
</x-modal>
