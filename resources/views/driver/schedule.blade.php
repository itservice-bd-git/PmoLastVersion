{{-- ตารางงานคนขับ (DriverScheduleController, its own menu): the drivers, mostly on a phone - a month Monday to Sunday, each
     day with its rounds (only those with vehicles on them); a day pressed lists its work under the month (beside it on a
     wide screen): when, where (and the way there), who to call, which vehicle, who goes, how many cabinets. It opens on the
     one looking's own work; a name picked is remembered on this phone. Big targets: gloves, sunlight. --}}
@php
    $go = fn (string $m) => request()->fullUrlWithQuery(['m' => $m]);
    $weekdays = ['จ.', 'อ.', 'พ.', 'พฤ.', 'ศ.', 'ส.', 'อา.'];
@endphp
<x-app-layout>
    <x-slot name="header">
        <h1 class="text-lg font-semibold text-slate-900">ตารางงานคนขับ</h1>
    </x-slot>

    <div class="-mx-2 space-y-4 pb-8 tabular-nums sm:-mx-3 lg:-mx-4"
         x-data="{
             jobs: @js((object) $jobs), days: @js($days), people: @js($people),
             driver: '', day: @js($open),
             init() {
                 let saved = '';
                 try { saved = localStorage.getItem('pmo_driver_name') || ''; } catch (e) { /* this phone does not keep it */ }
                 const asked = @js($driver);
                 this.driver = this.people.includes(asked) ? asked : (this.people.includes(saved) ? saved : '');   // 'ทุกคน' when neither is on a vehicle
                 this.$watch('driver', (v) => { try { localStorage.setItem('pmo_driver_name', v); } catch (e) { /* not kept */ } });
             },
             mine(id) { const j = this.jobs[id]; return !! j && (! this.driver || j.people.includes(this.driver)); },
             jobsOn(d) { return d.jobs.filter((id) => this.mine(id)); },
             get today() { return this.days.find((d) => d.date === this.day) || this.days[0]; },
             get monthCount() { return new Set(this.days.filter((d) => d.inMonth).flatMap((d) => this.jobsOn(d))).size; },
         }">

        {{-- which month, whose work --}}
        <header class="flex flex-wrap items-center gap-x-4 gap-y-3">
            <nav class="flex items-center gap-1.5" aria-label="เลือกเดือน">
                <a href="{{ $go($prev) }}" class="flex h-11 w-11 items-center justify-center rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-slate-50" aria-label="เดือนก่อน">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                </a>
                <h2 class="min-w-[9.5rem] text-center text-lg font-semibold text-slate-900">{{ $title }}</h2>
                <a href="{{ $go($next) }}" class="flex h-11 w-11 items-center justify-center rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-slate-50" aria-label="เดือนถัดไป">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                </a>
                @if ($month !== $thisMonth)
                    <a href="{{ $go($thisMonth) }}" class="inline-flex h-11 items-center rounded-lg px-3 text-sm font-semibold text-teal-800 hover:bg-teal-50">เดือนนี้</a>
                @endif
            </nav>
            {{-- whose work: everyone, or one name (the driver, or one who goes with the vehicle) --}}
            <label class="flex w-full items-center gap-2 sm:ml-auto sm:w-auto">
                <span class="shrink-0 text-sm font-semibold text-slate-700">คนขับ</span>
                <select x-model="driver" class="h-11 min-w-0 flex-1 rounded-lg border-slate-300 bg-white text-base font-semibold text-slate-900 focus:border-teal-600 focus:ring-teal-600 sm:w-56 sm:flex-none">
                    <option value="">ทุกคน</option>
                    <template x-for="name in people" :key="name"><option :value="name" x-text="name" :selected="name === driver"></option></template>
                </select>
            </label>
        </header>
        <p class="text-sm text-slate-600">
            <span x-text="monthCount ? 'เดือนนี้มีงาน ' + monthCount + ' รอบ' + (driver ? ' ของ ' + driver : '') : (driver ? 'เดือนนี้ไม่มีงานของ ' + driver : 'เดือนนี้ยังไม่มีงานที่จัดรถแล้ว')"></span>
            · แสดงเฉพาะงานที่แผนกจัดส่งจัดรถแล้ว
        </p>

        <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_24rem] lg:items-start">
            {{-- the month: a column a weekday, Monday first --}}
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white" aria-label="{{ $title }}">
                <div class="grid grid-cols-7 border-b border-slate-200 bg-slate-50 text-center text-xs font-semibold text-slate-600" aria-hidden="true">
                    @foreach ($weekdays as $i => $w)<div class="py-2 {{ $i > 4 ? 'text-slate-400' : '' }}">{{ $w }}</div>@endforeach
                </div>
                <div class="grid grid-cols-7">
                    <template x-for="d in days" :key="d.date">
                        <button type="button" @click="day = d.date" :aria-pressed="(day === d.date).toString()"
                                :aria-label="d.label + (jobsOn(d).length ? ' มีงาน ' + jobsOn(d).length + ' รอบ' : ' ไม่มีงาน')"
                                class="relative flex min-h-[3.5rem] flex-col items-stretch gap-1 border-b border-r border-slate-100 p-1 text-left focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-teal-600 sm:min-h-[6.5rem] sm:p-1.5 [&:nth-child(7n)]:border-r-0"
                                :class="[day === d.date ? 'bg-teal-50 ring-2 ring-inset ring-teal-600' : 'hover:bg-slate-50', d.inMonth ? '' : 'bg-slate-50/70']">
                            <span class="flex items-center justify-center sm:justify-start">
                                <span class="flex h-7 w-7 items-center justify-center rounded-full text-sm font-semibold"
                                      :class="d.today ? 'bg-teal-700 text-white' : (! d.inMonth ? 'text-slate-300' : (d.weekend ? 'text-slate-400' : 'text-slate-800'))" x-text="d.n"></span>
                            </span>
                            {{-- a phone: a dot a round (up to 3, then +n) --}}
                            <span class="flex flex-wrap items-center justify-center gap-1 sm:hidden" aria-hidden="true">
                                <template x-for="id in jobsOn(d).slice(0, 3)" :key="id"><span class="h-2 w-2 rounded-full" :style="'background:' + jobs[id].color"></span></template>
                                <span x-show="jobsOn(d).length > 3" class="text-[10px] font-bold leading-none text-slate-600" x-text="'+' + (jobsOn(d).length - 3)"></span>
                            </span>
                            {{-- a wide screen: a line a round (its time, the SO), up to 3 --}}
                            <span class="hidden flex-col gap-1 sm:flex" aria-hidden="true">
                                <template x-for="id in jobsOn(d).slice(0, 3)" :key="id">
                                    <span class="truncate rounded px-1.5 py-0.5 text-[11px] font-semibold leading-tight"
                                          :style="'color:' + jobs[id].color + '; background:' + jobs[id].color + '1a'"
                                          x-text="(jobs[id].time ? jobs[id].time.replace(' น.', '') + ' ' : '') + jobs[id].project"></span>
                                </template>
                                <span x-show="jobsOn(d).length > 3" class="px-1 text-[11px] font-semibold text-slate-500" x-text="'อีก ' + (jobsOn(d).length - 3) + ' รอบ'"></span>
                            </span>
                        </button>
                    </template>
                </div>
            </section>

            {{-- the day pressed: its work, in the order it goes --}}
            <section class="space-y-3" aria-live="polite">
                <h3 class="text-base font-bold text-slate-900" x-text="today.label"></h3>
                <p x-show="! jobsOn(today).length" class="rounded-xl border border-dashed border-slate-300 bg-white px-4 py-8 text-center text-sm text-slate-500"
                   x-text="driver ? 'วันนี้ไม่มีงานของ ' + driver : 'วันนี้ไม่มีงานที่จัดรถแล้ว'"></p>
                <template x-for="id in jobsOn(today)" :key="id">
                    <article class="rounded-xl border border-slate-200 bg-white p-4" x-data="{ j: jobs[id] }">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-base font-bold text-slate-900"><span x-text="j.project"></span> <span class="whitespace-nowrap" x-text="'รอบ ' + j.round"></span></p>
                                <p class="text-sm text-slate-700" x-text="j.name"></p>
                            </div>
                            <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-bold" :style="'color:' + j.color + '; background:' + j.color + '1a'" x-text="j.state"></span>
                        </div>
                        <dl class="mt-3 grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-2 text-sm">
                            <dt class="text-slate-500">เวลา</dt><dd class="font-semibold text-slate-900" x-text="j.when"></dd>
                            <dt class="text-slate-500">ส่งที่</dt><dd class="break-words text-slate-900" x-text="j.site || 'ยังไม่ระบุ'"></dd>
                            <dt class="text-slate-500">รถ</dt>
                            <dd class="space-y-1 text-slate-900">
                                <template x-for="(v, i) in j.vehicles" :key="i">
                                    <p><span class="font-semibold" x-text="v.name"></span><span class="text-slate-600" x-text="[v.driver ? 'คนขับ ' + v.driver : '', v.crew.length ? 'ไปด้วย ' + v.crew.join(', ') : ''].filter(Boolean).length ? ' · ' + [v.driver ? 'คนขับ ' + v.driver : '', v.crew.length ? 'ไปด้วย ' + v.crew.join(', ') : ''].filter(Boolean).join(' · ') : ''"></span></p>
                                </template>
                                <p x-show="! j.vehicles.length" x-text="j.transport || '-'"></p>
                            </dd>
                            <dt class="text-slate-500">ตู้</dt><dd class="text-slate-900" x-text="j.cabinets ? j.cabinets + ' ตู้' : '-'"></dd>
                            <template x-if="j.contact"><dt class="text-slate-500">ผู้ติดต่อ</dt></template>
                            <template x-if="j.contact"><dd class="text-slate-900" x-text="j.contact"></dd></template>
                        </dl>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <a x-show="j.nav" :href="j.nav" target="_blank" rel="noopener"
                               class="inline-flex h-11 flex-1 items-center justify-center gap-2 rounded-lg border border-teal-700 bg-white px-3 text-sm font-bold text-teal-800 hover:bg-teal-50">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="m3 11 18-8-8 18-2-8z"/></svg>
                                <span x-text="j.pin ? 'นำทางไปหน้างาน' : 'ค้นหาในแผนที่'"></span>
                            </a>
                            <a x-show="j.phone" :href="'tel:' + j.phone"
                               class="inline-flex h-11 flex-1 items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-3 text-sm font-bold text-slate-800 hover:bg-slate-50">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/></svg>
                                โทรหาผู้ติดต่อ
                            </a>
                        </div>
                    </article>
                </template>
            </section>
        </div>
    </div>
</x-app-layout>
