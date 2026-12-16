{{-- "สร้างตู้จาก MO" (MoImportController): Odoo's MO export → the project's cabinets and their parts lists.
     Behaviour: resources/js/mo-import.js --}}
<x-app-layout>
    <x-slot name="header">
        <div class="flex min-w-0 items-center gap-2">
            <x-back-link :href="route('projects.show', [$project, 'tab' => 'cabinets'])" :label="$project->project_no" />
            <div class="min-w-0">
                <h2 class="truncate whitespace-nowrap text-lg font-semibold text-slate-900">สร้างตู้จาก MO</h2>
                <x-breadcrumb :items="[['โครงการ', route('projects.index')], [$project->project_no, route('projects.show', $project)], ['สร้างตู้จาก MO']]" />
            </div>
        </div>
    </x-slot>

    <div class="mx-auto max-w-5xl space-y-5"
         x-data="moImport(@js(['previewUrl' => route('projects.mo-import.preview', $project), 'applyUrl' => route('projects.mo-import.apply', $project), 'backUrl' => route('projects.show', [$project, 'tab' => 'cabinets'])]))">

        <div>
            <p class="text-sm text-slate-500">{{ $project->project_no }}</p>
            <h1 class="text-xl font-semibold text-ae-navy">{{ $project->project_name }}</h1>
        </div>

        {{-- the file --}}
        <div class="card p-4" x-show="!result">
            <label class="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed border-blue-200 bg-blue-50/40 px-4 py-8 text-center hover:border-blue-400"
                   @dragover.prevent @drop.prevent="drop($event)">
                <svg class="h-8 w-8 text-blue-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0l-4 4m4-4l4 4M4 16v3a1 1 0 001 1h14a1 1 0 001-1v-3"/></svg>
                <span class="text-sm font-semibold text-slate-800" x-text="fileName || 'ไฟล์คำสั่งผลิต (mrp.production) .xlsx'"></span>
                <span class="text-xs text-slate-500" x-show="loading">กำลังอ่าน…</span>
                <input type="file" accept=".xlsx" class="sr-only" @change="pick($event)">
            </label>
            <div class="mt-3">
                <button type="button" class="btn btn-ghost btn-sm" @click="pasting = !pasting" :aria-expanded="pasting.toString()">วางจาก Excel / Odoo</button>
                <div x-show="pasting" x-cloak class="mt-2 space-y-2">
                    <label for="mo-text" class="sr-only">แถวจาก Excel</label>
                    <textarea id="mo-text" x-model="text" rows="6" class="field font-mono text-xs"></textarea>
                    <button type="button" class="btn btn-secondary btn-sm" @click="readText()" :disabled="loading || !text.trim()">อ่าน</button>
                </div>
            </div>
        </div>

        <p x-show="error" x-cloak class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700" x-text="error" role="alert"></p>

        <div x-show="plan && plan.length > 1" x-cloak class="flex items-center justify-between gap-2">
            <span class="text-sm font-semibold text-slate-700" x-text="(plan || []).length + ' MO'"></span>
            <button type="button" @click="openAll(!allOpen())" class="text-sm font-medium text-blue-700 hover:underline" x-text="allOpen() ? 'หุบทั้งหมด' : 'แสดงรายการทั้งหมด'"></button>
        </div>

        {{-- what it would do, MO by MO --}}
        <template x-for="m in plan || []" :key="m.mo">
            <section class="card overflow-hidden" :aria-label="m.mo">
                <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 px-4 py-3">
                    <button type="button" @click="m.open = !m.open || blocked(m)" :aria-expanded="m.open.toString()" :aria-controls="'mo-lines-' + m.mo"
                            class="-my-1 -ml-2 inline-flex items-center gap-1.5 rounded-md px-2 py-1 hover:bg-slate-100">
                        <svg class="h-4 w-4 text-slate-500 transition-transform" :class="m.open && 'rotate-90'" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M7 5l6 5-6 5V5z"/></svg>
                        <span class="font-mono text-sm font-bold text-slate-900" x-text="m.mo"></span>
                        <span class="text-sm text-slate-600" x-text="m.lines.length + ' รายการ'"></span>
                    </button>
                    <span x-show="m.state === 'new'" class="badge bg-blue-100 text-blue-700" x-text="units(m) > 1 ? 'ตู้ใหม่ ' + units(m) + ' ตู้' : 'ตู้ใหม่'"></span>
                    {{-- an MO with cabinets already: new ones here (the default), or change theirs --}}
                    <div x-show="m.state === 'update'" class="inline-flex rounded-full bg-slate-100 p-0.5" role="group" :aria-label="m.mo">
                        <button type="button" @click="setMode(m, 'new')" :aria-pressed="isNew(m).toString()" class="rounded-full px-3 py-1 text-sm" :class="isNew(m) ? 'bg-white font-semibold text-slate-900 shadow-sm' : 'text-slate-600'">สร้างตู้ใหม่</button>
                        <button type="button" @click="setMode(m, 'update')" :aria-pressed="(!isNew(m)).toString()" class="rounded-full px-3 py-1 text-sm" :class="!isNew(m) ? 'bg-white font-semibold text-slate-900 shadow-sm' : 'text-slate-600'"
                                x-text="'อัปเดตตู้เดิม' + (m.cabinets && m.cabinets.length > 1 ? ' ' + m.cabinets.length + ' ตู้' : '') + (m.project ? ' · ' + m.project : '')"></button>
                    </div>
                    <div class="ml-auto flex flex-wrap gap-1.5 text-xs">
                        <span x-show="count(m, 'add')" class="badge bg-blue-100 text-blue-700" x-text="'เพิ่ม ' + count(m, 'add')"></span>
                        <span x-show="count(m, 'update')" class="badge bg-amber-100 text-amber-800" x-text="'แก้ ' + count(m, 'update')"></span>
                        <span x-show="count(m, 'delete')" class="badge bg-red-100 text-red-700" x-text="'ลบ ' + count(m, 'delete')"></span>
                        <span x-show="fractions(m)" class="badge bg-amber-100 text-amber-800" x-text="'ทศนิยม ' + fractions(m)"></span>
                        <span x-show="count(m, 'same')" class="badge bg-slate-100 text-slate-600" x-text="'ตรงกัน ' + count(m, 'same')"></span>
                    </div>
                </div>

                {{-- new: name, how many, template, due date --}}
                <div x-show="isNew(m)" class="grid gap-3 border-b border-slate-100 px-4 py-3 sm:grid-cols-[1.4fr_7rem_1fr_1fr]">
                    <label class="block"><span class="field-label">ชื่อตู้</span><input type="text" x-model="m.name" class="field" maxlength="255"></label>
                    <label class="block"><span class="field-label">จำนวนตู้</span><input type="number" min="1" max="50" step="1" x-model="m.count" class="field text-right font-semibold"></label>
                    <label class="block"><span class="field-label">แม่แบบตู้</span>
                        <select x-model.number="m.templateId" class="field">
                            <template x-for="t in templates" :key="t.id"><option :value="t.id" x-text="t.name" :selected="t.id === m.templateId"></option></template>
                        </select>
                    </label>
                    <label class="block"><span class="field-label">กำหนดส่ง</span><input type="date" x-model="m.dueDate" class="field"></label>
                </div>

                {{-- the cabinets of an MO there already, and where its lines go --}}
                <div x-show="!isNew(m)" class="grid gap-3 border-b border-slate-100 px-4 py-3 sm:grid-cols-2">
                    <div class="flex flex-wrap gap-1.5 sm:col-span-2">
                        <template x-for="c in m.cabinets || []" :key="c.id">
                            <a :href="c.url" class="rounded-full border border-slate-300 bg-white px-3 py-1 text-sm text-blue-700 hover:bg-slate-50" x-text="c.mo + (c.name ? ' · ' + c.name : '')"></a>
                        </template>
                    </div>
                    <label class="block"><span class="field-label">อุปกรณ์</span>
                        <select x-model.number="m.partsSubtask" class="field">
                            <template x-for="s in m.subtasks || []" :key="s.id"><option :value="s.id" x-text="s.label" :selected="s.id === m.partsSubtask"></option></template>
                        </select>
                    </label>
                    <label class="block"><span class="field-label">ตัวตู้</span>
                        <select x-model.number="m.bodySubtask" class="field">
                            <template x-for="s in m.subtasks || []" :key="s.id"><option :value="s.id" x-text="s.label" :selected="s.id === m.bodySubtask"></option></template>
                        </select>
                    </label>
                </div>

                <div class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-slate-100 px-4 py-2.5 text-sm">
                    <div x-show="units(m) > 1" class="flex items-center gap-2">
                        <span class="text-xs font-semibold text-slate-600">จำนวนใน MO</span>
                        <div class="inline-flex rounded-full bg-slate-100 p-0.5" role="group" aria-label="จำนวนใน MO">
                            <button type="button" @click="m.total = true" :aria-pressed="m.total.toString()" class="rounded-full px-3 py-1 text-sm" :class="m.total ? 'bg-white font-semibold text-slate-900 shadow-sm' : 'text-slate-600'">รวมทุกตู้</button>
                            <button type="button" @click="m.total = false" :aria-pressed="(!m.total).toString()" class="rounded-full px-3 py-1 text-sm" :class="!m.total ? 'bg-white font-semibold text-slate-900 shadow-sm' : 'text-slate-600'">ต่อ 1 ตู้</button>
                        </div>
                    </div>
                    <div x-show="isNew(m) && units(m) > 1" class="flex flex-wrap gap-1">
                        <template x-for="n in (units(m) > 6 ? [] : unitList(m))" :key="n"><span class="rounded-md bg-indigo-100 px-2 py-0.5 text-xs font-semibold text-indigo-800" x-text="'#' + n + '/' + units(m)"></span></template>
                        <span x-show="units(m) > 6" class="rounded-md bg-indigo-100 px-2 py-0.5 text-xs font-semibold text-indigo-800" x-text="'#1 – #' + units(m)"></span>
                    </div>
                    <span x-show="isNew(m)" class="text-slate-600">อุปกรณ์ → <b class="font-medium" x-text="template(m).parts || '–'"></b></span>
                    <span x-show="isNew(m)" class="text-slate-600">ตัวตู้ → <b class="font-medium" x-text="template(m).body || template(m).parts || '–'"></b></span>
                </div>

                <div x-show="m.open" :id="'mo-lines-' + m.mo" class="overflow-x-auto">
                    <table class="data-table min-w-[56rem]">
                        <thead>
                            <tr>
                                <th scope="col" class="w-10 px-4 py-2"><span class="sr-only">ใช้</span></th>
                                <th scope="col" class="px-2 py-2 text-left">รหัส</th>
                                <th scope="col" class="px-2 py-2 text-left">รายละเอียด</th>
                                <th scope="col" class="num px-2 py-2">ใน MO</th>
                                <th scope="col" class="num px-2 py-2 text-blue-700" x-show="units(m) > 1">ต่อตู้</th>
                                <th scope="col" class="px-2 py-2 text-left">ประเภท</th>
                                <th scope="col" class="px-4 py-2 text-left">สถานะ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="l in visible(m)" :key="l.key">
                                <tr :class="l.editing ? 'bg-blue-50' : (fraction(m, l) ? 'bg-amber-50' : (['skip', 'gone', 'same'].includes(state(m, l)) ? 'text-slate-500' : ''))">
                                    <td class="px-4 py-2">
                                        <input type="checkbox" :checked="l.use" @change="toggle(m, l)" x-show="!l.manual" :disabled="l.locked || l.editing"
                                               :aria-label="(l.status === 'gone' ? 'ลบ ' : 'ใช้ ') + (l.code || 'รายการ')" class="h-4 w-4 rounded border-slate-300">
                                    </td>
                                    {{-- reading --}}
                                    <th scope="row" x-show="!l.editing" class="whitespace-nowrap px-2 py-2 text-left font-mono text-xs font-semibold" :class="state(m, l) === 'skip' ? 'line-through' : ''" x-text="l.code || '–'"></th>
                                    <td x-show="!l.editing" class="px-2 py-2" :class="state(m, l) === 'skip' ? 'line-through' : ''">
                                        <span x-text="l.name"></span>
                                        <span x-show="state(m, l) === 'update' && l.have" class="block text-xs text-slate-500 line-through" x-text="l.have ? '[' + l.have.code + '] ' + l.have.name + ' ' + qty(l.have.qty) : ''"></span>
                                    </td>
                                    <td x-show="!l.editing" class="num px-2 py-2" x-text="qty(l.qty)"></td>
                                    <td x-show="!l.editing && units(m) > 1" class="num px-2 py-2 font-semibold">
                                        <span x-show="!fraction(m, l) && l.per === ''" x-text="l.status === 'gone' ? '' : qty(perCab(m, l))"></span>
                                        {{-- divided into a fraction: it goes in as shown (the placeholder) unless another number is typed --}}
                                        <input x-show="fraction(m, l) || l.per !== ''" type="number" min="0" step="any" x-model="l.per" :placeholder="qty(perCab(m, { ...l, per: '' }))"
                                               class="w-20 rounded-md border-amber-400 bg-amber-50 py-1 text-right text-sm font-semibold placeholder:text-amber-900" :aria-label="'ต่อตู้ ' + l.code">
                                    </td>
                                    <td x-show="!l.editing" class="px-2 py-2 text-xs" x-text="l.kind === 'body' ? 'ตัวตู้' : 'อุปกรณ์'"></td>
                                    {{-- editing --}}
                                    <td x-show="l.editing" class="px-2 py-1.5"><label class="sr-only" :for="'mo-edit-code-' + l.key">รหัส</label>
                                        <input :id="'mo-edit-code-' + l.key" type="text" :value="l.draft ? l.draft.code : ''" @input="l.draft.code = $event.target.value" @keydown.enter.prevent="keep(m, l)" maxlength="120" class="w-36 rounded-md border-blue-300 py-1 font-mono text-xs"></td>
                                    <td x-show="l.editing" class="px-2 py-1.5"><label class="sr-only" :for="'mo-edit-name-' + l.key">รายละเอียด</label>
                                        <input :id="'mo-edit-name-' + l.key" type="text" :value="l.draft ? l.draft.name : ''" @input="l.draft.name = $event.target.value" @keydown.enter.prevent="keep(m, l)" maxlength="200" class="w-full rounded-md border-blue-300 py-1 text-sm"></td>
                                    <td x-show="l.editing" class="px-2 py-1.5"><label class="sr-only" :for="'mo-edit-qty-' + l.key">จำนวนใน MO</label>
                                        <input :id="'mo-edit-qty-' + l.key" type="number" min="0" step="any" :value="l.draft ? l.draft.qty : ''" @input="l.draft.qty = $event.target.value" class="w-20 rounded-md border-blue-300 py-1 text-right text-sm"></td>
                                    <td x-show="l.editing && units(m) > 1" class="num px-2 py-1.5 text-slate-500" x-text="l.draft ? qty(perCab(m, { ...l, qty: l.draft.qty, per: '' })) : ''"></td>
                                    <td x-show="l.editing" class="px-2 py-1.5">
                                        <select :value="l.draft ? l.draft.kind : 'part'" @change="l.draft.kind = $event.target.value" class="rounded-md border-blue-300 py-1 text-xs" :aria-label="'ประเภท ' + l.code">
                                            <option value="part">อุปกรณ์</option><option value="body">ตัวตู้</option>
                                        </select>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-2">
                                        <template x-if="!l.editing">
                                            <span class="inline-flex items-center gap-1.5">
                                                <span class="badge" :class="badge(m, l)[1]" x-text="badge(m, l)[0]"></span>
                                                <button type="button" x-show="l.status !== 'gone'" @click="edit(l)" class="rounded-md border border-slate-200 bg-white px-1.5 py-1 text-xs text-slate-600 hover:bg-slate-50" :aria-label="'แก้ ' + (l.code || 'รายการ')">✎</button>
                                                <button type="button" x-show="l.status !== 'gone' && (l.use || l.manual)" @click="toggle(m, l)" class="rounded-md border border-slate-200 bg-white px-1.5 py-1 text-xs text-slate-600 hover:border-red-200 hover:bg-red-50 hover:text-red-700" :aria-label="'ลบ ' + (l.code || 'รายการ')">🗑</button>
                                                <button type="button" x-show="l.status !== 'gone' && !l.use && !l.manual" @click="toggle(m, l)" class="rounded-md border border-slate-200 bg-white px-2 py-1 text-xs font-medium text-blue-700 hover:bg-slate-50" :aria-label="'เอากลับ ' + (l.code || 'รายการ')">เอากลับ</button>
                                                <button type="button" x-show="l.status === 'gone' && !l.locked" @click="toggle(m, l)" class="rounded-md border border-slate-200 bg-white px-2 py-1 text-xs font-medium hover:bg-slate-50" :class="l.use ? 'text-blue-700' : 'text-red-700'" x-text="l.use ? 'ไม่ลบ' : 'ลบออกจากตู้'"></button>
                                            </span>
                                        </template>
                                        <template x-if="l.editing">
                                            <span class="inline-flex gap-1.5">
                                                <button type="button" @click="keep(m, l)" class="btn btn-primary btn-sm">ตกลง</button>
                                                <button type="button" @click="cancel(m, l)" class="btn btn-secondary btn-sm">ยกเลิก</button>
                                            </span>
                                        </template>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                    <div class="flex flex-wrap items-center gap-3 border-t border-dashed border-slate-200 px-4 py-3">
                        <button type="button" @click="addLine(m)" class="btn btn-secondary btn-sm">+ เพิ่มรายการ</button>
                        <button type="button" x-show="count(m, 'same')" @click="m.showSame = !m.showSame" class="text-sm font-medium text-blue-700 hover:underline"
                                x-text="(m.showSame ? 'ซ่อนที่ตรงกัน ' : 'แสดงที่ตรงกัน ') + count(m, 'same')"></button>
                    </div>
                </div>
            </section>
        </template>

        <div x-show="plan && plan.length" x-cloak class="flex justify-end gap-2">
            <a href="{{ route('projects.show', [$project, 'tab' => 'cabinets']) }}" class="btn btn-secondary">ยกเลิก</a>
            <button type="button" class="btn btn-primary" @click="save()" :disabled="saving || (!idle && !ready)" x-text="saving ? 'กำลังบันทึก…' : label"></button>
        </div>

        {{-- done --}}
        <div x-show="result" x-cloak class="card p-4">
            <h2 class="text-base font-semibold text-slate-900">บันทึกแล้ว</h2>
            <p class="mt-1 text-sm text-slate-700" x-text="result && ['สร้าง ' + result.made + ' ตู้', 'เพิ่ม ' + result.added, 'แก้ ' + result.updated, 'ลบ ' + result.deleted].join(' · ')"></p>
            <ul class="mt-3 space-y-1 text-sm">
                <template x-for="c in result ? result.cabinets : []" :key="c.url">
                    <li><a :href="c.url + '?tab=parts'" class="text-blue-700 hover:underline" x-text="c.mo + (c.name ? ' · ' + c.name : '')"></a></li>
                </template>
            </ul>
            <ul x-show="result && result.warnings.length" class="mt-3 list-disc space-y-1 pl-5 text-sm text-amber-800">
                <template x-for="w in result ? result.warnings : []" :key="w"><li x-text="w"></li></template>
            </ul>
            <div class="mt-4 flex gap-2">
                <a href="{{ route('projects.show', [$project, 'tab' => 'cabinets']) }}" class="btn btn-secondary btn-sm">กลับไปโครงการ</a>
                <button type="button" class="btn btn-ghost btn-sm" @click="result = null; fileName = ''">นำเข้าไฟล์อื่น</button>
            </div>
        </div>
    </div>
</x-app-layout>
