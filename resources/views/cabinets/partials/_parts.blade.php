{{-- The "อุปกรณ์" tab: the cabinet's parts, one row each, a column per Sub Task that works through them (CabinetParts);
     a cell ticks that Sub Task's own copy (checklists.toggle). Behaviour: resources/js/cabinet-parts.js --}}
<div x-show="tab === 'parts'" x-cloak
     x-data="cabinetParts(@js(['url' => route('cabinets.parts', $cabinet), 'toggleUrl' => route('checklists.toggle', ['checklist' => '__ID__']), 'data' => $parts]))">
    <div class="card overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-4 py-3">
            <div class="flex items-baseline gap-2">
                <h2 class="text-base font-semibold text-slate-900">รายการอุปกรณ์</h2>
                <span class="text-sm text-slate-500" x-text="rows.length + ' รายการ'"></span>
            </div>
            <div class="flex flex-wrap gap-1 rounded-full bg-slate-100 p-1" role="group" aria-label="กรองรายการ">
                <button type="button" @click="filter = null" :aria-pressed="(filter === null).toString()"
                        class="rounded-full px-3 py-1.5 text-sm font-medium" :class="filter === null ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'">
                    ทั้งหมด <span class="tabular-nums opacity-70" x-text="rows.length"></span>
                </button>
                <template x-for="(c, i) in columns" :key="c.id">
                    <button type="button" x-show="open(i) > 0" @click="filter = i" :aria-pressed="(filter === i).toString()"
                            class="max-w-[14rem] truncate rounded-full px-3 py-1.5 text-sm font-medium" :class="filter === i ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                            :title="'ค้าง ' + c.name">
                        ค้าง <span x-text="c.name"></span> <span class="tabular-nums opacity-70" x-text="open(i)"></span>
                    </button>
                </template>
            </div>
        </div>
        {{-- the statuses the parts carry (Settings > สีสถานะ Checklist): one picked shows only its rows --}}
        <div x-show="tagList.length" class="flex flex-wrap items-center gap-1.5 border-b border-slate-100 px-4 py-2">
            <template x-for="s in tagList" :key="s.id">
                <button type="button" @click="tag = tag === s.id ? null : s.id" :aria-pressed="(tag === s.id).toString()"
                        class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium"
                        :class="tag === s.id ? 'border-slate-800 bg-white text-slate-900' : 'border-slate-200 bg-white text-slate-700 hover:border-slate-400'">
                    <span class="h-2 w-2 rounded-full" :style="'background:' + s.dot"></span>
                    <span x-text="s.name"></span>
                    <span class="tabular-nums opacity-70" x-text="s.n"></span>
                </button>
            </template>
        </div>
        <div class="overflow-x-auto">
            <table class="data-table min-w-[48rem]">
                <thead>
                    <tr>
                        <th scope="col" class="px-4 py-2 text-left">รหัส</th>
                        <th scope="col" class="px-2 py-2 text-left">รายละเอียด</th>
                        <th scope="col" class="num px-2 py-2">จำนวน</th>
                        <template x-for="c in columns" :key="c.id">
                            <th scope="col" class="w-28 px-2 py-2 align-bottom">
                                <div class="flex flex-col items-center gap-1 whitespace-normal text-center">
                                    <span class="line-clamp-2 font-semibold text-slate-700" x-text="c.name" :title="c.name"></span>
                                    <span class="text-[11px] text-slate-500" x-text="c.department || ''"></span>
                                    <span class="tabular-nums text-slate-600" x-text="c.done + '/' + c.total"></span>
                                    <span class="block h-1 w-16 overflow-hidden rounded bg-slate-200"><span class="block h-1 bg-blue-600" :style="'width:' + pct(c) + '%'"></span></span>
                                </div>
                            </th>
                        </template>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="r in (opened ? shown : [])" :key="r.key">
                        <tr>
                            <th scope="row" class="whitespace-nowrap px-4 py-2 text-left font-mono text-xs font-semibold text-slate-900" x-text="r.code || '–'"></th>
                            <td class="px-2 py-2 text-slate-700">
                                <span x-text="r.name"></span>
                                <span x-show="tagsOf(r).length" class="mt-1 flex flex-wrap gap-1">
                                    <template x-for="s in tagsOf(r)" :key="s.id">
                                        <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium" :style="chip(s)">
                                            <span class="h-1.5 w-1.5 rounded-full" :style="'background:' + s.dot"></span><span x-text="s.name"></span>
                                        </span>
                                    </template>
                                </span>
                            </td>
                            <td class="num px-2 py-2" x-text="r.qty"></td>
                            <template x-for="(cell, i) in r.cells" :key="i">
                                <td class="px-2 py-1.5 text-center">
                                    <template x-if="cell">
                                        <button type="button" @click="tick(i, cell, r)" :disabled="!columns[i].can || busy[cell.id]"
                                                :aria-pressed="cell.done.toString()" :aria-label="columns[i].name + ' ' + (r.code || r.name)" :title="cellTitle(columns[i], cell)"
                                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg transition"
                                                :class="cell.done ? 'bg-blue-600 text-white' + (columns[i].can ? ' hover:bg-blue-700' : '') : (columns[i].can ? 'border-2 border-slate-300 bg-white hover:border-blue-500' : 'border-2 border-slate-200 bg-slate-50 cursor-not-allowed')">
                                            <svg x-show="cell.done" class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.5 8.5l3 3 6-7"/></svg>
                                        </button>
                                    </template>
                                    <template x-if="!cell"><span class="text-slate-300">–</span></template>
                                </td>
                            </template>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>

    <template x-if="opened && body.length">
        <div class="card mt-4 overflow-hidden">
            <h2 class="border-b border-slate-100 px-4 py-3 text-base font-semibold text-slate-900">ตัวตู้</h2>
            <ul class="divide-y divide-slate-100">
                <template x-for="b in body" :key="b.id">
                    <li class="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2 text-sm">
                        <span class="font-mono text-xs font-semibold text-slate-900" x-text="b.code"></span>
                        <span class="min-w-0 flex-1 text-slate-700" x-text="b.name"></span>
                        <span class="tabular-nums text-slate-600" x-text="b.qty"></span>
                        <span class="text-xs text-slate-500" x-text="b.subtask"></span>
                        <span class="badge" :class="b.done ? 'bg-blue-100 text-blue-700' : 'bg-slate-100 text-slate-600'" x-text="b.done ? 'ติ๊กแล้ว' : 'ยังไม่ติ๊ก'"></span>
                    </li>
                </template>
            </ul>
        </div>
    </template>
</div>
