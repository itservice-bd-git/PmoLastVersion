<x-app-layout>
    <x-slot name="header">
        <div class="flex min-w-0 items-center gap-2">
            <x-back-link :href="route('projects.index')" label="รายการโครงการ" />
            <div class="min-w-0">
                <h2 class="truncate whitespace-nowrap text-lg font-semibold text-slate-900">{{ $project->project_no }}</h2>
                <x-breadcrumb :items="[['โครงการ', route('projects.index')], [$project->project_no]]" />
            </div>
            {{-- the project's status is shown once, by its name below (2026-12-03): the bar keeps its room for the number --}}
        </div>
    </x-slot>

    @php
        $tabs = array_merge(['info'], auth()->user()->allows('data.comments') ? ['comment', 'activity'] : []);
        // "ข้อมูลโครงการ" holds what the older "โปรเจ็ค", "ใบสั่งผลิต/MO" and "ภาพรวม" tabs showed; links that still name them land there
        $asked = in_array(request('tab'), ['project', 'cabinets', 'overview'], true) ? 'info' : request('tab');
        $initialTab = in_array($asked, $tabs, true) ? $asked : 'info';
    @endphp
    <div data-touch class="pmo-project -mx-2 sm:-mx-3 lg:-mx-4 space-y-4" x-data="{ tab: '{{ $initialTab }}' }" x-init="$watch('tab', (t) => keepTabInUrl(t, 'info'))">

        <x-closed-project-banner :project="$project" />

        {{-- แบบแฟ้ม (2026-12-03): the project's head and every field on the left, kept in sight (_spine); on the right the tabs -
             ภาพรวม (สถานะ / FAT / การจัดส่ง, what to follow up, the cabinets), ความคิดเห็น with how many are new, ประวัติการแก้ไข --}}
        <div class="grid items-start gap-4 lg:grid-cols-[19rem_minmax(0,1fr)] 2xl:grid-cols-[21rem_minmax(0,1fr)]">
            @include('projects.partials._spine')

            <div class="min-w-0 space-y-4">
                @php $canComments = auth()->user()->allows('data.comments'); @endphp
                {{-- the tabs, and at their right แก้ไขโครงการ + ··· (as แก้ไขตู้ on the cabinet page, 2026-12-15) --}}
                <div class="flex items-center gap-2">
                <div class="tabs min-w-0 flex-1" role="tablist" aria-label="ส่วนของโครงการ">
                    <button type="button" @click="tab = 'info'" role="tab" :aria-selected="(tab === 'info').toString()" class="tab">ภาพรวม</button>
                    @if ($canComments)
                    {{-- the number: comments others wrote since this person last opened the tab (CommentReads); opening it reads them --}}
                    <button type="button" role="tab" :aria-selected="(tab === 'comment').toString()" class="tab inline-flex items-center gap-1.5"
                            x-data="{ unread: {{ (int) $unreadComments }} }"
                            @click="tab = 'comment'; if (unread) { unread = 0; fetch(@js(route('projects.comments.seen', $project)), { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' } }) }">
                        ความคิดเห็น
                        <span x-show="unread" x-cloak class="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-red-600 px-1.5 text-xs font-semibold tabular-nums text-white"
                              x-text="unread" :title="'ความคิดเห็นใหม่ที่ยังไม่ได้อ่าน ' + unread + ' รายการ'">{{ $unreadComments ?: '' }}</span>
                    </button>
                    <button type="button" @click="tab = 'activity'" role="tab" :aria-selected="(tab === 'activity').toString()" class="tab">ประวัติการแก้ไข</button>
                    @endif
                </div>
                    @editplan
                    <a href="{{ route('projects.edit', $project) }}" class="btn btn-secondary">แก้ไขโครงการ</a>
                    {{-- the rest of the actions; deleting moves the whole project to the trash, so it sits last --}}
                    <div class="relative" x-data="{ menu: false }" @click.outside="menu = false" @keydown.escape="menu = false">
                        <button type="button" @click="menu = ! menu" :aria-expanded="menu" aria-haspopup="true" aria-label="เมนูเพิ่มเติม"
                                class="flex h-10 w-10 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-50">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg>
                        </button>
                        <div x-show="menu" x-cloak x-transition.opacity class="absolute right-0 z-30 mt-1 w-52 overflow-hidden rounded-xl border border-slate-200 bg-white p-1 text-sm shadow-xl">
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

                <div x-show="tab === 'info'" role="tabpanel">
                    @include('projects.partials._info')
                </div>

                @if ($canComments)
                <div x-show="tab === 'comment'" x-cloak>
                    <x-comment-thread :comments="$comments" note-route="projects.notes.store" :note-model="$project"
                                       title="ความคิดเห็น" subtitle="ความคิดเห็น/บันทึกของโครงการนี้ เรียงล่าสุดก่อน" />
                </div>

                <div x-show="tab === 'activity'" x-cloak>
                    <x-activity-tree :url="route('projects.activity-tree', $project)" :export-url="auth()->user()->allows('page.export') ? route('projects.activity-export', $project) : null" subtitle="ประวัติการเปลี่ยนแปลงทั้งหมดของโครงการนี้ จัดกลุ่มตามตู้/งาน เรียงล่าสุดก่อน" />
                </div>
                @endif
            </div>
        </div>

    </div>

    @editplan
        @include('projects.partials._checklist-bulk')
    @endeditplan

    <!-- Modal: Add Cabinet -->
    <x-modal panel name="add-cabinet">
        <form method="POST" action="{{ route('cabinets.store', $project) }}" class="p-6">
            @csrf
            <h3 class="text-base font-semibold text-slate-900 mb-4">เพิ่มตู้</h3>
            <div class="space-y-4">
                <div class="grid grid-cols-[1fr_6rem] gap-3">
                    <div>
                        <x-input-label for="add-cab-mo" value="เลข MO" />
                        <x-text-input id="add-cab-mo" name="mo_no" class="mt-1 block w-full" required />
                    </div>
                    <div>
                        <x-input-label for="add-cab-count" value="จำนวนตู้" />
                        <x-text-input id="add-cab-count" type="number" name="unit_count" value="1" min="1" max="50" step="1" class="mt-1 block w-full text-right" required />
                    </div>
                </div>
                <div>
                    <x-input-label for="add-cab-name" value="ชื่อตู้" />
                    <x-text-input id="add-cab-name" name="cabinet_name" class="mt-1 block w-full" required />
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <x-input-label value="ประเภทตู้" />
                        <x-text-input name="cabinet_type" class="mt-1 block w-full" placeholder="เช่น MDB, DB, MCC" />
                    </div>
                    <div>
                        <x-input-label value="ขนาดตู้" />
                        <x-text-input name="size" class="mt-1 block w-full" placeholder="เช่น 600x800x2000 มม." />
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <x-input-label value="วันเริ่ม" />
                        <x-text-input type="date" name="start_date" class="mt-1 block w-full" />
                    </div>
                    <div>
                        <x-input-label value="วันครบกำหนด" />
                        <x-text-input type="date" name="due_date" class="mt-1 block w-full" />
                    </div>
                </div>
                <div>
                    <x-input-label value="วันคาดว่าจะเสร็จ" />
                    <x-text-input type="date" name="expected_completion_date" class="mt-1 block w-full" />
                    <p class="text-xs text-slate-400 mt-1">ต้องไม่เกินวัน Due Date (ไม่บังคับ ใส่ทีหลังได้)</p>
                </div>
                <div>
                    <x-input-label value="เทมเพลตการผลิต" />
                    <select name="cabinet_template_id" class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                        @foreach ($cabinetTemplates as $template)
                            <option value="{{ $template->id }}" @selected($template->is_default)>{{ $template->name }}</option>
                        @endforeach
                    </select>
                    <p class="text-xs text-slate-400 mt-1">ระบบจะคัดลอก Task/Sub Task/Checklist จากเทมเพลตนี้มาเป็นของตู้นี้โดยเฉพาะ</p>
                </div>
            </div>
            <div class="panel-foot mt-6 flex justify-end gap-3">
                <button type="button" x-data @click="$dispatch('close-modal', 'add-cabinet')" class="px-4 py-2 text-sm font-medium text-slate-600">ยกเลิก</button>
                <button type="submit" class="btn btn-primary">เพิ่มตู้</button>
            </div>
        </form>
    </x-modal>

    <!-- Modal: Copy Cabinet - one window for every cabinet; the row's menu sends its id (pmo-copy-cabinet) -->
    @php
        $copyCabs = $project->cabinets->mapWithKeys(fn ($c) => [$c->id => ['id' => $c->id, 'mo' => $c->mo_no, 'name' => $c->cabinet_name]]);
        $copyOld = old('source_cabinet_id') ? $copyCabs->get((int) old('source_cabinet_id')) : null;
    @endphp
    <x-modal panel name="copy-cabinet" :show="(bool) $copyOld">
        <form method="POST" :action="url.replace('__C__', c.id)" class="p-6"
              x-data="{ cabs: @js($copyCabs), c: @js($copyOld ?? ['id' => 0, 'mo' => '', 'name' => '']), url: @js(route('cabinets.copy', ['cabinet' => '__C__'])), mo: @js($copyOld ? old('mo_no') : ''), name: @js($copyOld ? old('cabinet_name') : '') }"
              @pmo-copy-cabinet.window="c = cabs[$event.detail]; mo = ''; name = c.name; $dispatch('open-modal', 'copy-cabinet')">
            @csrf
            <input type="hidden" name="source_cabinet_id" :value="c.id">
            <h3 class="text-base font-semibold text-slate-900 mb-1">คัดลอกตู้ — <span x-text="c.mo"></span></h3>
            <p class="text-xs text-slate-500 mb-4">ระบบจะคัดลอก Task/Sub Task/Checklist ทั้งหมดของตู้นี้ไปเป็นตู้ใหม่ (ไม่รวมวันที่ ความคืบหน้า และไฟล์แนบ)</p>
            <div class="space-y-4">
                <div>
                    <x-input-label value="เลข MO ใหม่" />
                    <x-text-input name="mo_no" x-model="mo" class="mt-1 block w-full" required />
                    @if ($copyOld)
                        <x-input-error :messages="$errors->get('mo_no')" class="mt-1" />
                    @endif
                </div>
                <div>
                    <x-input-label value="ชื่อตู้" />
                    <x-text-input name="cabinet_name" x-model="name" class="mt-1 block w-full" required />
                </div>
            </div>
            <div class="panel-foot mt-6 flex justify-end gap-3">
                <button type="button" @click="$dispatch('close-modal', 'copy-cabinet')" class="px-4 py-2 text-sm font-medium text-slate-600">ยกเลิก</button>
                <button type="submit" class="btn btn-primary">คัดลอกตู้</button>
            </div>
        </form>
    </x-modal>

</x-app-layout>
