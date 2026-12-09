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
                <div class="tabs" role="tablist" aria-label="ส่วนของโครงการ">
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
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <x-input-label value="เลข MO" />
                        <x-text-input name="mo_no" class="mt-1 block w-full" required />
                    </div>
                    <div>
                        <x-input-label value="ชื่อตู้" />
                        <x-text-input name="cabinet_name" class="mt-1 block w-full" required />
                    </div>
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

    <!-- Modals: Copy Cabinet -->
    @foreach ($project->cabinets as $cabinet)
        <x-modal panel :name="'copy-cabinet-'.$cabinet->id" :show="old('source_cabinet_id') == $cabinet->id">
            <form method="POST" action="{{ route('cabinets.copy', $cabinet) }}" class="p-6">
                @csrf
                <input type="hidden" name="source_cabinet_id" value="{{ $cabinet->id }}">
                <h3 class="text-base font-semibold text-slate-900 mb-1">คัดลอกตู้ — {{ $cabinet->mo_no }}</h3>
                <p class="text-xs text-slate-500 mb-4">ระบบจะคัดลอก Task/Sub Task/Checklist ทั้งหมดของตู้นี้ไปเป็นตู้ใหม่ (ไม่รวมวันที่ ความคืบหน้า และไฟล์แนบ)</p>
                <div class="space-y-4">
                    <div>
                        <x-input-label value="เลข MO ใหม่" />
                        <x-text-input name="mo_no"
                                      value="{{ old('source_cabinet_id') == $cabinet->id ? old('mo_no') : '' }}"
                                      class="mt-1 block w-full" required />
                        @if (old('source_cabinet_id') == $cabinet->id)
                            <x-input-error :messages="$errors->get('mo_no')" class="mt-1" />
                        @endif
                    </div>
                    <div>
                        <x-input-label value="ชื่อตู้" />
                        <x-text-input name="cabinet_name"
                                      value="{{ old('source_cabinet_id') == $cabinet->id ? old('cabinet_name') : $cabinet->cabinet_name }}"
                                      class="mt-1 block w-full" required />
                    </div>
                </div>
                <div class="panel-foot mt-6 flex justify-end gap-3">
                    <button type="button" x-data @click="$dispatch('close-modal', 'copy-cabinet-{{ $cabinet->id }}')" class="px-4 py-2 text-sm font-medium text-slate-600">ยกเลิก</button>
                    <button type="submit" class="btn btn-primary">คัดลอกตู้</button>
                </div>
            </form>
        </x-modal>
    @endforeach

</x-app-layout>
