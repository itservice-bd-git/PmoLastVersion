{{--
    The one checklist editor (resources/js/checklist-editor.js + App\Services\ChecklistEditor) for a cabinet's Sub Task
    (kind="subtask": tick, remark, date) or a template's (kind="template": name + remark only).
    $items: the list already loaded by the page (as ChecklistEditor::items() shapes it) - saves a query per Sub Task.
--}}
@props(['kind', 'owner', 'items', 'editable' => false, 'tickable' => false, 'dateLabel' => null, 'linked' => [], 'receivers' => []])

{{-- The editor's markup is the same for every list on the page: written once, each list takes a copy (x-html - Alpine
     wires it to that list's own data). A cabinet with 27 Sub Tasks carried it 27 times (~45 KB each, 2026-12-14). --}}
@once
<template id="checklist-editor-markup">

    {{-- several selected: one bar of actions --}}
    <div x-show="editable && selected.length" x-cloak class="mb-2 flex flex-wrap items-center gap-2 rounded-lg border border-blue-200 bg-blue-50 px-2.5 py-1.5 text-xs">
        <span class="font-semibold text-blue-900" x-text="'เลือก ' + selected.length + ' รายการ'"></span>
        <button type="button" @click="remove(selected)" class="btn btn-danger-outline btn-xs text-red-600">ลบ</button>
        <button type="button" @click="openDialog('move')" class="btn btn-secondary btn-xs text-slate-700">ย้ายไป…</button>
        <button type="button" @click="openDialog('copyTo')" class="rounded-md bg-white px-2 py-1 font-medium text-slate-700 ring-1 ring-slate-200 hover:bg-slate-50" x-text="kind === 'subtask' ? 'คัดลอกไปตู้อื่น…' : 'คัดลอกไป…'"></button>
        <template x-if="dateLabel">
            <label class="inline-flex items-center gap-1 text-slate-700"><span x-text="dateLabel"></span>
                <input type="date" x-model="bulkDate" @change="bulkDate && setDate(selected, bulkDate)" class="h-7 rounded-md border-slate-300 py-0 text-xs"></label>
        </template>
        <button type="button" @click="selected = []" class="ml-auto text-slate-500 hover:text-slate-800">ยกเลิกการเลือก</button>
    </div>

    {{-- the Sub Tasks comparing with this one: who uses this list, where their work is, a link to it --}}
    <template x-if="receivers.length">
        <div class="mb-2 flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg bg-blue-50 px-2.5 py-1.5 text-xs text-blue-900">
            <span class="font-semibold">⇄ ส่งรายการนี้ให้เทียบ:</span>
            <template x-for="r in receivers" :key="r.href">
                <a :href="r.href" class="inline-flex flex-wrap items-center gap-1 hover:underline">
                    <span class="font-semibold" x-text="r.deptName || 'ยังไม่จ่ายแผนก'"></span>
                    <span x-text="'· ' + r.title"></span>
                    <span class="rounded-full px-1.5" :class="r.late ? 'bg-red-100 text-red-700' : 'bg-white text-slate-600'" x-text="r.state + (r.due ? ' · ครบ ' + fmtDate(r.due) : '')"></span>
                    <span aria-hidden="true">→</span>
                </a>
            </template>
        </div>
    </template>

    {{-- compares with other Sub Tasks (pairs set on the cabinet template): which ones, where their work is, a link to each --}}
    <div x-show="linked.length" x-cloak class="mb-1 grid items-end gap-x-3 lg:grid-cols-2">
        <p class="text-xs font-bold uppercase tracking-wide text-slate-500 max-lg:hidden">รายการของแผนกนี้</p>
        <div class="space-y-1">
            <template x-for="l in linked" :key="'lh' + l.id">
                <a :href="l.href" class="flex flex-wrap items-center gap-x-1.5 rounded-md border border-dashed border-slate-300 bg-slate-50 px-2 py-1 text-xs hover:border-blue-400 hover:bg-blue-50">
                    <span class="font-bold uppercase tracking-wide text-slate-500">เทียบกับ</span>
                    <span class="font-semibold text-slate-800" x-text="l.deptName || 'ยังไม่จ่ายแผนก'"></span>
                    <span class="text-slate-600" x-text="'· ' + l.title"></span>
                    <span class="rounded-full px-1.5" :class="l.late ? 'bg-red-100 font-semibold text-red-700' : 'bg-white text-slate-600 ring-1 ring-slate-200'" x-text="l.state + (l.due ? ' · ครบ ' + fmtDate(l.due) : '')"></span>
                    <span class="ml-auto tabular-nums text-slate-500" x-text="l.done + '/' + l.total + ' · ไปดู →'"></span>
                </a>
            </template>
        </div>
    </div>

    {{-- "ดูอย่างเดียว": another department's list this one only follows - its date per item and whether the ones taking the
         items have them yet (e.g. Production: จัดซื้อ's วันของเข้า | คลัง รับแล้ว), nothing here to tick --}}
    <template x-for="l in watched" :key="'w' + l.id">
        <div class="mb-2 overflow-hidden rounded-lg border border-slate-200 bg-slate-50/70">
            <a :href="l.href" class="flex flex-wrap items-center gap-x-1.5 border-b border-slate-200 px-2 py-1 text-xs hover:bg-blue-50">
                <span class="font-bold uppercase tracking-wide text-slate-500">ดูอย่างเดียว</span>
                <span class="font-semibold text-slate-800" x-text="l.deptName || 'ยังไม่จ่ายแผนก'"></span>
                <span class="text-slate-600" x-text="'· ' + l.title"></span>
                <span class="ml-auto tabular-nums text-slate-500" x-text="'ของเข้า ' + l.got + '/' + l.total + ' · ไปดู →'"></span>
            </a>
            <ul class="divide-y divide-slate-100">
                <template x-for="m in l.items" :key="m.id">
                    <li class="flex items-start gap-2 px-2 py-1.5 text-sm">
                        <span class="w-4 shrink-0 text-center" :class="m.received ? 'text-emerald-600' : 'text-slate-300'" x-text="m.received ? '✓' : '○'"></span>
                        <div class="min-w-0 flex-1">
                        <span class="block break-words leading-snug" :class="m.received ? 'text-slate-800' : 'text-slate-600'" x-text="m.text"></span>
                        <div class="mt-0.5 flex flex-wrap items-center gap-1.5">
                        <span class="shrink-0 rounded px-1 text-xs" :class="m.expected ? (!m.received && m.expected < today ? 'bg-red-50 font-semibold text-red-600' : 'bg-amber-50 text-amber-800') : 'text-slate-400'"
                              x-text="m.expected ? '📦 ' + (l.dateLabel ? l.dateLabel + ' ' : '') + fmtDate(m.expected) : 'ยังไม่ลงวัน'"></span>
                        <template x-for="h in (m.receipts || [])" :key="h.dept">
                            <span class="badge shrink-0" :class="h.received ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'"
                                  x-text="h.received ? '✓ ' + h.dept + ' ' + (h.verb || 'รับ') + 'แล้ว' + (h.at ? ' ' + fmtDate(h.at) : '') : 'รอ' + h.dept + (h.verb || 'รับ')"></span>
                        </template>
                        <template x-for="s in tagsOfIds(m.tags)" :key="'mt' + s.id"><span class="inline-flex h-5 shrink-0 items-center gap-1 rounded-full px-1.5 text-xs font-semibold" :style="chipStyle(s)" :title="(s.desc || s.name) + ' · ของ' + ((m.l || l).deptName || 'แผนกที่เทียบ')"><span class="h-1.5 w-1.5 rounded-full" :style="'background:' + s.dot"></span><span x-text="s.name"></span></span></template>
                        </div>
                        </div>
                    </li>
                </template>
                <li x-show="!l.items.length" class="px-2 py-1.5 text-xs text-slate-400">ยังไม่มีรายการ</li>
            </ul>
        </div>
    </template>

    {{-- Settings > สีสถานะ Checklist: the rows show only colour dots, so this says what each colour of this list means
         (with how many items carry it); a colour filters the list to it --}}
    <div x-show="tagOn && tagLegend.length" x-cloak class="mb-2 flex flex-wrap items-center gap-1.5 rounded-lg bg-slate-50 px-2.5 py-1.5 text-xs">
        <span class="mr-1 font-semibold text-slate-900">สีนี้คืออะไร</span>
        <template x-for="s in tagLegend" :key="s.id">
            <button type="button" @click="toggleTagFilter(s.id)" :aria-pressed="tagFilter.includes(s.id)" :title="(s.desc ? s.desc + ' · ' : '') + 'กดเพื่อแสดงเฉพาะสีนี้'" class="inline-flex h-8 items-center gap-1.5 rounded-full border px-3 font-semibold"
                    :class="tagFilter.includes(s.id) ? 'border-slate-800 bg-slate-800 text-white' : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'">
                <span class="h-2 w-2 rounded-full" :style="'background:' + s.dot"></span><span x-text="s.name"></span><span class="tabular-nums" x-text="s.n"></span></button>
        </template>
        <button type="button" x-show="tagFilter.length" @click="tagFilter = []" class="h-8 px-2 font-semibold text-blue-700 hover:underline">ล้างตัวกรอง</button>
        <span x-show="tagFilter.length" class="ml-auto text-slate-600" x-text="'แสดง ' + shownCount + ' จาก ' + items.length + ' รายการ'"></span>
    </div>

    <ul class="divide-y divide-slate-100 rounded-lg border border-slate-200 bg-white">
        <li x-show="items.length > 1 && editable" x-cloak class="flex items-center gap-2 bg-slate-50 px-2 py-1 text-xs text-slate-500">
            <input type="checkbox" :checked="allSelected" @change="toggleAll()" class="h-3.5 w-3.5 rounded border-slate-300" aria-label="เลือกทั้งหมด">
            <span x-text="items.length + ' รายการ' + (kind === 'subtask' ? ' · เสร็จ ' + doneCount : '')"></span>
            <span x-show="!linked.length" class="ml-auto hidden sm:inline">คลิกข้อความเพื่อแก้ · Enter บันทึก · ลาก ⋮⋮ หรือ Alt+↑↓ จัดลำดับ</span>
            <span x-show="linkedIds.size" class="ml-auto hidden sm:inline">🔗 = รายการจากแผนกที่เทียบ (แก้ชื่อ / ลบ ที่ต้นทาง) · ติ๊กและหมายเหตุเป็นของแผนกนี้</span>
        </li>
        <template x-for="item in items" :key="item.id">
            {{-- comparing: one row = this item | the other list's item it is a copy of, or of the same name (side by side on a wide screen, under it on a phone) --}}
            <li x-show="shown(item)" class="group scroll-mt-24" :id="'checklist-' + item.id" :class="[linked.length ? 'lg:grid lg:grid-cols-2' : '', dragId === item.id ? 'opacity-40' : '', isSelected(item.id) ? 'bg-blue-50/60' : '']"
                tabindex="-1" @keydown.alt.arrow-up.prevent="nudge(item, -1)" @keydown.alt.arrow-down.prevent="nudge(item, 1)"
                @dragover.prevent @drop.prevent="drop(item)">
              <div class="relative flex min-w-0 items-start gap-2 px-2 py-1.5 [@media(pointer:coarse)]:flex-wrap">
                <input x-show="editable" type="checkbox" :checked="isSelected(item.id)" @change="toggleSelect(item.id)" class="mt-1 h-3.5 w-3.5 shrink-0 rounded border-slate-300 [@media(pointer:coarse)]:mt-0.5 [@media(pointer:coarse)]:h-6 [@media(pointer:coarse)]:w-6" :aria-label="'เลือก ' + item.name">
                <span x-show="editable" draggable="true" @dragstart="dragStart($event, item)" @dragend="dragId = null" class="mt-0.5 shrink-0 cursor-grab select-none text-slate-300 hover:text-slate-500" title="ลากเพื่อจัดลำดับ">⋮⋮</span>
                <template x-if="kind === 'subtask'">
                    {{-- who ticked it and when: on hover, not a line of its own --}}
                    <input type="checkbox" :checked="item.done" @change="tick(item, $event.target.checked, $event.target)" :disabled="!tickable" class="mt-0.5 h-4 w-4 shrink-0 rounded border-slate-300 text-emerald-600 [@media(pointer:coarse)]:h-7 [@media(pointer:coarse)]:w-7"
                           :title="item.done && item.doneBy ? '✓ ' + item.doneBy + (item.doneAt ? ' · ' + item.doneAt : '') : ''" :aria-label="'ทำแล้ว: ' + item.name">
                </template>
                <div class="min-w-0 flex-1">
                    {{-- name --}}
                    <template x-if="editing && editing.id === item.id && editing.field === 'name'">
                        <input data-edit-input type="text" x-model="editing.value" maxlength="255" class="w-full rounded-md border-blue-400 px-1.5 py-0.5 text-sm"
                               @keydown.enter.prevent="commitEdit('down')" @keydown.tab.prevent="commitEdit('right')" @blur="commitEdit()">
                    </template>
                    {{-- the name, its statuses right after it (wrapping on as needed) --}}
                    <div x-show="!(editing && editing.id === item.id && editing.field === 'name')" class="flex flex-wrap items-center gap-x-1.5 gap-y-1">
                    <span @click="startEdit(item, 'name')"
                          class="min-w-0 break-words text-sm leading-snug" :class="[item.done ? 'text-slate-400 line-through' : 'text-slate-800', editable && !item.from ? 'cursor-text hover:bg-slate-50 rounded' : '']"
                          :title="item.from ? 'รายการจาก ' + fromOf(item) + ' — แก้ชื่อ / ลบ ได้ที่ต้นทาง' : ''"><span x-show="item.from" class="mr-1 text-xs text-blue-500" aria-label="รายการจากแผนกที่เทียบ">🔗</span><span x-text="item.name"></span></span>
                    {{-- its statuses as colour dots only (the bar above says what each colour is); a tap opens the panel below --}}
                    <button type="button" x-show="tagOn && (item.tags || []).length" @click="openPick(item)" :aria-expanded="picking === item.id"
                            :aria-label="'สถานะ: ' + tagTitle(item)" :title="tagTitle(item)"
                            class="inline-flex h-7 items-center gap-1 rounded-full border bg-white px-1.5" :class="picking === item.id ? 'border-slate-800' : 'border-slate-200 hover:border-slate-400'">
                        <template x-for="s in tagsOf(item)" :key="s.id"><span class="h-[11px] w-[11px] rounded-full" :style="'background:' + s.dot + (s.active ? '' : ';opacity:.5')"></span></template>
                    </button>
                    </div>
                    {{-- remark / date --}}
                    <div x-show="item.remark || dateLabel || (item.handoff && item.handoff.length) || (editing && editing.id === item.id && editing.field === 'remark')"
                         class="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-slate-500">
                        <template x-if="editing && editing.id === item.id && editing.field === 'remark'">
                            <input data-edit-input type="text" x-model="editing.value" maxlength="1000" placeholder="หมายเหตุ" class="min-w-[12rem] flex-1 rounded-md border-blue-400 px-1.5 py-0.5 text-xs"
                                   @keydown.enter.prevent="commitEdit('down')" @blur="commitEdit()">
                        </template>
                        <span x-show="item.remark && !(editing && editing.id === item.id && editing.field === 'remark')" @click="startEdit(item, 'remark')"
                              class="cursor-text whitespace-pre-line rounded bg-amber-50 px-1.5 py-0.5 text-xs text-amber-900" x-text="item.remark" title="หมายเหตุ (คลิกเพื่อแก้)"></span>
                        <template x-if="dateLabel">
                            <span class="inline-flex items-center gap-1 text-xs font-medium text-slate-700">📦 <span x-text="dateLabel"></span>
                                <input type="date" :value="item.date || ''" :disabled="!editable" @change="send({ type: 'update', id: item.id, date: $event.target.value }, { quiet: true })" :aria-label="dateLabel + ' ของ ' + item.name"
                                       class="h-7 rounded border-slate-300 px-1.5 py-0 text-xs font-semibold tabular-nums"
                                       :class="item.date ? (item.date < today ? 'border-red-300 bg-red-50 text-red-700' : 'border-amber-300 bg-amber-50 text-amber-900') : 'text-slate-400'"></span>
                        </template>
                        {{-- has the Sub Task comparing with this one got it --}}
                        <template x-for="h in (item.handoff || [])" :key="h.dept">
                            <span class="rounded-full px-1.5 font-medium" :class="h.received ? 'bg-emerald-50 text-emerald-700' : (item.date && item.date < today ? 'bg-red-50 text-red-600' : 'bg-slate-100 text-slate-500')"
                                  x-text="h.received ? '✓ ' + h.dept + ' รับแล้ว' : (item.date && item.date < today ? 'เลยวันแล้ว · ' + h.dept + ' ยังไม่รับ' : 'รอ ' + h.dept + ' รับ')"></span>
                        </template>
                    </div>
                    {{-- the panel: each status by name (× takes it off) and "+ เพิ่ม" a colour (one of a group replaces the other); saved at once --}}
                    {{-- built only while open (x-if): a cabinet has hundreds of rows, and a hidden panel each was most of the page --}}
                    <template x-if="tagOn && picking === item.id">
                    <div role="group" :aria-label="'สถานะของ ' + item.name" @keydown.escape.stop="picking = null"
                         class="mt-1.5 flex flex-col gap-2 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-2">
                        <div x-show="(item.tags || []).length" class="flex flex-wrap gap-1.5">
                            <template x-for="s in tagsOf(item)" :key="s.id">
                                <span class="inline-flex h-[30px] items-center gap-1.5 rounded-full pl-2.5 text-xs font-semibold" :class="editable ? 'pr-1' : 'pr-2.5'" :style="chipStyle(s)" :title="(s.desc || s.name) + (s.active ? '' : ' (ปิดใช้แล้ว)')">
                                    <span class="h-[9px] w-[9px] rounded-full" :style="'background:' + s.dot"></span><span x-text="s.name + (s.active ? '' : ' (ปิดใช้แล้ว)')"></span>
                                    <button type="button" x-show="editable" @click="removeTag(item, s.id)" class="flex h-6 w-6 items-center justify-center rounded-full text-base hover:bg-white/60" :aria-label="'เอา ' + s.name + ' ออก'">×</button>
                                </span>
                            </template>
                        </div>
                        <div x-show="editable && addable(item).length" class="flex flex-wrap items-center gap-1.5">
                            <span class="text-xs text-slate-600">+ เพิ่ม</span>
                            <template x-for="s in addable(item)" :key="s.id">
                                <button type="button" @click="addTag(item, s.id)" :title="s.desc || s.name"
                                        class="inline-flex h-[30px] items-center gap-1.5 rounded-full border border-dashed border-slate-400 bg-white px-2.5 text-xs font-semibold text-slate-700 hover:border-slate-600 hover:bg-slate-50">
                                    <span class="h-[9px] w-[9px] rounded-full" :style="'background:' + s.dot"></span><span x-text="s.name + (rivalOf(item, s) ? ' (แทน ' + rivalOf(item, s).name + ')' : '')"></span><span x-show="s.ticks && !item.done" class="text-emerald-700" title="ติดแล้วติ๊กรายการให้ด้วย" aria-label="ติ๊กรายการให้ด้วย">✓</span></button>
                            </template>
                        </div>
                        {{-- the other side of the pair's statuses: shown, not changed here --}}
                        <template x-for="d in peerDepts(item)" :key="d">
                            <div class="flex flex-wrap items-center gap-1.5 border-t border-slate-200 pt-2">
                                <span class="text-xs text-slate-600" x-text="'ของ ' + d + ':'"></span>
                                <template x-for="s in peersOf(item).filter((x) => x.dept === d)" :key="s.id">
                                    <span class="inline-flex h-[30px] items-center gap-1.5 rounded-full border-2 bg-white px-2.5 text-xs font-semibold text-slate-700" :style="'border-color:' + s.dot" :title="s.name + ' · ติดโดย' + d + ' (ดูอย่างเดียว)'">
                                        <span class="h-[9px] w-[9px] rounded-full border-2" :style="'border-color:' + s.dot"></span><span x-text="s.name"></span></span>
                                </template>
                                <span class="text-xs text-slate-500">ดูอย่างเดียว</span>
                            </div>
                        </template>
                        <p x-show="!(item.tags || []).length && !peersOf(item).length && !(editable && addable(item).length)" class="text-xs text-slate-600">ยังไม่มีสถานะ</p>
                    </div>
                    </template>
                </div>
                {{-- statuses: always on the row's right, as the dots after the name (the same panel) --}}
                <button type="button" x-show="tagOn && editable" @click="openPick(item)" :aria-expanded="picking === item.id" :aria-label="'ติดสถานะให้ ' + item.name" title="ติดสถานะ"
                        class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border [@media(pointer:coarse)]:h-11 [@media(pointer:coarse)]:w-11" :class="picking === item.id ? 'border-slate-800 bg-slate-800 text-white' : 'border-slate-200 bg-white text-slate-500 hover:border-slate-400 hover:text-slate-800'">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12V4a1 1 0 0 1 1-1h8l9 9-9 9-9-9z"/><circle cx="8" cy="8" r="1.5"/></svg></button>
                {{-- floats over the row on hover so it takes no width (left of the status button) --}}
                <span x-show="editable" class="flex shrink-0 items-center gap-0.5 [@media(pointer:coarse)]:w-full [@media(pointer:coarse)]:justify-end opacity-0 group-hover:opacity-100 focus-within:opacity-100 [@media(hover:none)]:opacity-100 [@media(hover:hover)]:absolute [@media(hover:hover)]:top-1 [@media(hover:hover)]:rounded [@media(hover:hover)]:bg-white [@media(hover:hover)]:shadow-sm [@media(hover:hover)]:ring-1 [@media(hover:hover)]:ring-slate-200"
                      :class="tagOn ? '[@media(hover:hover)]:right-11' : '[@media(hover:hover)]:right-1'">
                    <button type="button" x-show="!item.remark" @click="startEdit(item, 'remark')" class="px-1 text-slate-400 hover:text-blue-600 [@media(pointer:coarse)]:inline-flex [@media(pointer:coarse)]:h-11 [@media(pointer:coarse)]:w-11 [@media(pointer:coarse)]:items-center [@media(pointer:coarse)]:justify-center" title="เพิ่มหมายเหตุ" aria-label="เพิ่มหมายเหตุ">📝</button>
                    <button type="button" @click="nudge(item, -1)" class="px-1 text-slate-400 hover:text-slate-800 [@media(pointer:coarse)]:inline-flex [@media(pointer:coarse)]:h-11 [@media(pointer:coarse)]:w-11 [@media(pointer:coarse)]:items-center [@media(pointer:coarse)]:justify-center" title="ขึ้น (Alt+↑)" aria-label="ย้ายขึ้น">↑</button>
                    <button type="button" @click="nudge(item, 1)" class="px-1 text-slate-400 hover:text-slate-800 [@media(pointer:coarse)]:inline-flex [@media(pointer:coarse)]:h-11 [@media(pointer:coarse)]:w-11 [@media(pointer:coarse)]:items-center [@media(pointer:coarse)]:justify-center" title="ลง (Alt+↓)" aria-label="ย้ายลง">↓</button>
                    <button type="button" x-show="!item.from" @click="remove([item.id])" class="rounded px-1 text-red-500 hover:bg-red-50 [@media(pointer:coarse)]:inline-flex [@media(pointer:coarse)]:h-11 [@media(pointer:coarse)]:w-11 [@media(pointer:coarse)]:items-center [@media(pointer:coarse)]:justify-center" title="ลบ" aria-label="ลบรายการ">✕</button>
                </span>
              </div>
              <template x-if="linked.length">
                <div class="border-dashed border-slate-200 bg-slate-50/70 py-1.5 pl-10 pr-2 text-sm max-lg:pt-0 lg:border-l lg:pl-2">
                    <template x-for="m in matchesOf(item)" :key="m.l.id + m.id">
                        <div class="flex flex-wrap items-start gap-x-2 gap-y-0.5">
                            <span class="mt-0.5 w-4 shrink-0 text-center" :class="m.done ? 'text-emerald-600' : 'text-slate-300'" x-text="m.done ? '✓' : '○'"></span>
                            <div class="min-w-[60%] flex-1">
                                <span class="block break-words leading-snug" :class="m.done ? 'text-slate-800' : 'text-slate-500'" x-text="m.text"></span>
                                <span x-show="m.remark" class="mt-0.5 block text-xs text-slate-500" x-text="'📝 ' + m.remark"></span>
                            </div>
                            <span x-show="linked.length > 1" class="shrink-0 text-xs text-slate-400" x-text="m.l.deptName"></span>
                            <span x-show="m.expected" class="shrink-0 rounded px-1 text-xs" :class="!m.received && m.expected < today ? 'bg-red-50 font-semibold text-red-600' : 'bg-amber-50 text-amber-800'"
                                  x-text="'📦 ' + (m.l.dateLabel ? m.l.dateLabel + ' ' : '') + fmtDate(m.expected)"></span>
                            {{-- "ใช้รายการเดียวกัน": has คลัง got it (its tick, not this list's) --}}
                            <template x-for="h in (m.receipts || [])" :key="h.dept">
                                <span class="badge shrink-0" :class="h.received ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'"
                                      x-text="h.received ? '✓ ' + h.dept + ' ' + (h.verb || 'รับ') + 'แล้ว' + (h.at ? ' ' + fmtDate(h.at) : '') : 'รอ' + h.dept + (h.verb || 'รับ')"></span>
                            </template>
                        <template x-for="s in tagsOfIds(m.tags)" :key="'mt' + s.id"><span class="inline-flex h-5 shrink-0 items-center gap-1 rounded-full px-1.5 text-xs font-semibold" :style="chipStyle(s)" :title="(s.desc || s.name) + ' · ของ' + ((m.l || l).deptName || 'แผนกที่เทียบ')"><span class="h-1.5 w-1.5 rounded-full" :style="'background:' + s.dot"></span><span x-text="s.name"></span></span></template>
                        </div>
                    </template>
                    <span x-show="!matchesOf(item).length" class="block text-xs leading-6 text-slate-400"
                          x-text="'— ไม่มีในรายการ' + (linked.length === 1 ? ' ' + (linked[0].deptName || '') : 'ที่เทียบ')"></span>
                </div>
              </template>
            </li>
        </template>
        {{-- in the other list only --}}
        <template x-for="m in unmatched" :key="'um' + m.l.id + m.id">
            <li class="lg:grid lg:grid-cols-2">
                <div class="flex items-center gap-2 px-2 py-1.5 text-xs text-slate-400">
                    <span>— ยังไม่มีในรายการนี้</span>
                    <button type="button" x-show="editable" @click="addFromLinked(m)" class="font-medium text-blue-600 hover:underline">＋ เพิ่ม</button>
                </div>
                <div class="flex flex-wrap items-start gap-x-2 gap-y-0.5 border-dashed border-slate-200 bg-slate-50/70 py-1.5 pl-10 pr-2 text-sm max-lg:pt-0 lg:border-l lg:pl-2">
                    <span class="mt-0.5 w-4 shrink-0 text-center" :class="m.done ? 'text-emerald-600' : 'text-slate-300'" x-text="m.done ? '✓' : '○'"></span>
                    <div class="min-w-[60%] flex-1">
                        <span class="block break-words leading-snug" :class="m.done ? 'text-slate-800' : 'text-slate-500'" x-text="m.text"></span>
                        <span x-show="m.remark" class="mt-0.5 block text-xs text-slate-500" x-text="'📝 ' + m.remark"></span>
                    </div>
                    <span x-show="linked.length > 1" class="shrink-0 text-xs text-slate-400" x-text="m.l.deptName"></span>
                    <span x-show="m.expected" class="shrink-0 rounded px-1 text-xs" :class="m.expected < today ? 'bg-red-50 font-semibold text-red-600' : 'bg-amber-50 text-amber-800'"
                          x-text="'📦 ' + (m.l.dateLabel ? m.l.dateLabel + ' ' : '') + fmtDate(m.expected)"></span>
                            {{-- "ใช้รายการเดียวกัน": has คลัง got it (its tick, not this list's) --}}
                            <template x-for="h in (m.receipts || [])" :key="h.dept">
                                <span class="badge shrink-0" :class="h.received ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'"
                                      x-text="h.received ? '✓ ' + h.dept + ' ' + (h.verb || 'รับ') + 'แล้ว' + (h.at ? ' ' + fmtDate(h.at) : '') : 'รอ' + h.dept + (h.verb || 'รับ')"></span>
                            </template>
                        <template x-for="s in tagsOfIds(m.tags)" :key="'mt' + s.id"><span class="inline-flex h-5 shrink-0 items-center gap-1 rounded-full px-1.5 text-xs font-semibold" :style="chipStyle(s)" :title="(s.desc || s.name) + ' · ของ' + ((m.l || l).deptName || 'แผนกที่เทียบ')"><span class="h-1.5 w-1.5 rounded-full" :style="'background:' + s.dot"></span><span x-text="s.name"></span></span></template>
                </div>
            </li>
        </template>
        <li x-show="!items.length && !unmatched.length" class="px-2 py-2 text-xs text-slate-400">ยังไม่มีรายการ</li>
        <li x-show="items.length && tagFilter.length && !shownCount" class="px-2 py-2 text-xs text-slate-600">ไม่มีรายการที่ติดสถานะที่เลือก · <button type="button" @click="tagFilter = []" class="font-semibold text-blue-700 hover:underline">ดูทั้งหมด</button></li>
        {{-- add: type one, or paste many (from Excel: name | remark | date) --}}
        <li x-show="editable" class="flex items-center gap-2 px-2 py-1.5">
            <span class="text-slate-300">＋</span>
            <input x-ref="draft" type="text" x-model="draft" aria-label="เพิ่มรายการ Checklist" @keydown.enter.prevent="addDraft()" @paste="onPaste($event)" maxlength="2000"
                   placeholder="พิมพ์เพื่อเพิ่มรายการ แล้วกด Enter — วางจาก Excel ได้หลายแถว" class="min-w-0 flex-1 border-0 px-0 py-0.5 text-sm placeholder:text-slate-400 focus:ring-0">
            <button type="button" @click="openDialog('copyFrom')" class="shrink-0 text-xs font-medium text-blue-600 hover:underline" x-text="kind === 'subtask' ? 'คัดลอกจาก Sub Task อื่น' : 'ใส่ชุดจาก Sub Task อื่น'"></button>
        </li>
    </ul>

    {{-- "ยกเลิก" right after a change --}}
    <div x-show="undo" x-cloak class="mt-2 flex items-center gap-3 rounded-lg bg-slate-800 px-3 py-1.5 text-xs text-white">
        <span x-text="undo && undo.text"></span>
        <button type="button" @click="doUndo()" class="ml-auto font-semibold text-amber-300 hover:underline">ยกเลิก</button>
    </div>

    {{-- pasted rows: say what each column is, check, then add (teleported: a closed <details> would hide it) --}}
    <template x-teleport="body">
        <div>
            <template x-if="paste">
                <div class="fixed inset-0 z-[70] flex items-center justify-center bg-slate-900/40 p-4" @click.self="paste = null" @keydown.escape.window="paste = null">
                    <div class="flex max-h-[85vh] w-full max-w-3xl flex-col rounded-xl bg-white p-4 shadow-2xl" role="dialog" aria-label="เพิ่มรายการที่วาง">
                        <h3 class="font-semibold text-slate-900" x-text="'เพิ่ม ' + pasteRows().length + ' รายการ'"></h3>
                        <p class="mb-2 text-xs text-slate-500">เลือกว่าแต่ละคอลัมน์จาก Excel คืออะไร — "รวมกับชื่อ" ต่อท้ายชื่อ (เช่น จำนวน / หน่วย)</p>
                        <div class="min-h-0 flex-1 overflow-auto rounded-lg border border-slate-200">
                            <table class="w-full text-xs">
                                <thead class="sticky top-0 bg-slate-50">
                                    <tr>
                                        <template x-for="(use, c) in paste.map" :key="'h' + c">
                                            <th class="p-1 text-left font-normal">
                                                <select x-model="paste.map[c]" class="h-7 w-full min-w-[7rem] rounded border-slate-300 py-0 text-xs">
                                                    <option value="name">ชื่อ</option>
                                                    <option value="join">รวมกับชื่อ</option>
                                                    <option value="remark">หมายเหตุ</option>
                                                    <option value="date" x-show="dateLabel" x-text="dateLabel || 'วันที่'"></option>
                                                    <option value="skip">ไม่ใช้</option>
                                                </select>
                                            </th>
                                        </template>
                                        <th class="w-6"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <template x-for="(row, r) in paste.cells" :key="'r' + r">
                                        <tr class="border-t border-slate-100">
                                            <template x-for="(use, c) in paste.map" :key="'c' + r + '-' + c">
                                                <td class="px-2 py-1 align-top" :class="use === 'skip' ? 'text-slate-300 line-through' : (use === 'name' || use === 'join' ? 'text-slate-800' : 'text-slate-500')" x-text="row[c] || ''"></td>
                                            </template>
                                            <td class="px-1 text-right"><button type="button" @click="paste.cells.splice(r, 1)" class="text-red-500" aria-label="ไม่เอาแถวนี้">✕</button></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                        <p class="mt-2 truncate text-xs text-slate-500" x-show="pasteRows()[0]" x-text="'ตัวอย่างแถวแรก: ' + (pasteRows()[0] ? pasteRows()[0].name + (pasteRows()[0].remark ? ' · 📝 ' + pasteRows()[0].remark : '') + (pasteRows()[0].date ? ' · 📦 ' + pasteRows()[0].date : '') : '')"></p>
                        <div class="mt-3 flex justify-end gap-2">
                            <button type="button" @click="paste = null" class="btn btn-ghost btn-sm text-slate-600">ยกเลิก</button>
                            <button type="button" @click="addPasted()" :disabled="!pasteRows().length" class="btn btn-primary btn-sm" x-text="'เพิ่ม ' + pasteRows().length + ' รายการ'"></button>
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </template>

    {{-- move to / copy to / copy in from --}}
    <template x-teleport="body"><div>
    <template x-if="dialog && targets">
        <div class="fixed inset-0 z-[70] flex items-center justify-center bg-slate-900/40 p-4" @click.self="dialog = null">
            <div class="flex max-h-[80vh] w-full max-w-lg flex-col rounded-xl bg-white p-4 shadow-2xl" role="dialog">
                <h3 class="mb-2 font-semibold text-slate-900"
                    x-text="{ move: 'ย้าย ' + selected.length + ' รายการไป…', copyTo: 'คัดลอก ' + selected.length + ' รายการไป…', copyFrom: 'เพิ่มรายการทั้งหมดจาก…' }[dialog]"></h3>
                <p class="mb-2 text-xs text-slate-500"
                   x-text="{ move: kind === 'subtask' ? 'Sub Task อื่นในตู้นี้' : 'Sub Task อื่นในเทมเพลตนี้', copyTo: kind === 'subtask' ? 'Sub Task เดียวกันในตู้อื่นของโครงการนี้ — รายการที่มีอยู่แล้วจะข้าม' : 'Sub Task ของเทมเพลตใดก็ได้ — รายการที่มีอยู่แล้วจะข้าม', copyFrom: 'รายการที่มีอยู่แล้ว (ชื่อเดียวกัน) จะข้าม' }[dialog]"></p>
                <div class="min-h-0 flex-1 space-y-0.5 overflow-y-auto rounded-lg border border-slate-200 p-1">
                    <template x-for="t in targets[dialog]" :key="t.id">
                        <label class="flex cursor-pointer items-center gap-2 rounded px-2 py-1 text-sm hover:bg-slate-50">
                            <input :type="dialog === 'copyTo' ? 'checkbox' : 'radio'" name="ck-target" :value="t.id"
                                   @change="dialogPick = dialog === 'copyTo' ? ($event.target.checked ? [...dialogPick, t.id] : dialogPick.filter((x) => x !== t.id)) : [t.id]">
                            <span x-text="t.label"></span>
                        </label>
                    </template>
                    <p x-show="!targets[dialog].length" class="px-2 py-3 text-center text-xs text-slate-400">ไม่มีปลายทางให้เลือก</p>
                </div>
                <div class="mt-3 flex justify-end gap-2">
                    <button type="button" @click="dialog = null" class="btn btn-ghost btn-sm text-slate-600">ยกเลิก</button>
                    <button type="button" @click="runDialog()" :disabled="!dialogPick.length" class="btn btn-primary btn-sm">ตกลง</button>
                </div>
            </div>
        </div>
    </template>
    </div></template>
</template>
@endonce
<div x-data="checklistEditor(@js(['kind' => $kind, 'ownerId' => $owner->id, 'url' => route('checklist-editor.apply', [$kind, $owner->id]), 'items' => $items, 'editable' => (bool) $editable, 'tickable' => (bool) $tickable, 'dateLabel' => $dateLabel, 'linked' => $linked, 'receivers' => $receivers, 'deptId' => $kind === 'subtask' ? $owner->department_id : null]))"
     {{ $attributes->merge(['class' => 'text-sm']) }} @keydown.escape.stop="paste = null; dialog = null; cancelEdit()"
     x-html="document.getElementById('checklist-editor-markup').innerHTML"></div>
