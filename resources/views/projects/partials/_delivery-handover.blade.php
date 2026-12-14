{{-- ส่งมอบเสร็จสิ้น of a round PM runs alone (ProjectDeliveryController@handover): when, who received it, the delivery
     note, the IV, a note and files; again = a correction. Needs an x-data holding `h` (ProjectPage::delivery's handovers). --}}
@php $hb = $errors->handover; @endphp
<x-modal panel name="delivery-handover" maxWidth="lg">
    <template x-if="h">
        <form method="POST" :action="h.url" enctype="multipart/form-data" class="space-y-4 p-6">
            @csrf
            <input type="hidden" name="_handover" :value="h.id">
            <h3 class="text-base font-semibold text-slate-900" x-text="h.title + ' · {{ $project->project_no }}'"></h3>
            @if ($hb->any())
                <p class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">{{ $hb->first() }}</p>
            @endif
            <div class="grid grid-cols-2 gap-3">
                <label class="block text-sm font-semibold text-slate-800">ส่งมอบวันที่ / เวลา *
                    <input type="text" name="delivered_at" required autocomplete="off" placeholder="วว/ดด/ปปปป ชช:นน"
                           x-init="window.thaiDateTime($el, h.at, (v) => { h.at = v; })"
                           class="mt-1 block h-11 w-full rounded-lg border-slate-300 text-sm font-normal tabular-nums">
                </label>
                <label class="block text-sm font-semibold text-slate-800">ผู้รับ
                    <input type="text" name="receiver" x-model="h.receiver" maxlength="100" autocomplete="off" class="mt-1 block h-11 w-full rounded-lg border-slate-300 text-sm font-normal">
                </label>
                <label class="block text-sm font-semibold text-slate-800">เลขใบส่งของ
                    <input type="text" name="doc_no" x-model="h.doc_no" maxlength="50" autocomplete="off" class="mt-1 block h-11 w-full rounded-lg border-slate-300 text-sm font-normal tabular-nums">
                </label>
                <label class="block text-sm font-semibold text-slate-800">เลข IV
                    <input type="text" name="invoice_no" x-model="h.invoice_no" maxlength="50" autocomplete="off" placeholder="เช่น IV2611-0012" class="mt-1 block h-11 w-full rounded-lg border-slate-300 text-sm font-normal tabular-nums">
                </label>
            </div>
            <label class="block text-sm font-semibold text-slate-800">หมายเหตุ
                <textarea name="issue" x-model="h.issue" maxlength="500" rows="2" class="mt-1 block w-full rounded-lg border-slate-300 text-sm font-normal"></textarea>
            </label>
            <label class="block text-sm font-semibold text-slate-800">ไฟล์
                <input type="file" name="files[]" multiple accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.dwg,.dxf,image/jpeg,image/png"
                       class="mt-1 block w-full text-sm text-slate-700 file:mr-3 file:h-10 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:text-sm file:font-semibold file:text-slate-800 hover:file:bg-slate-200">
            </label>
            <div class="panel-foot flex items-center gap-2">
                <button type="button" @click="$dispatch('close-modal', 'delivery-handover')" class="btn btn-ghost ml-auto text-slate-600">ปิด</button>
                <button type="submit" class="btn btn-primary" x-text="h.again ? 'บันทึก' : 'ส่งมอบเสร็จสิ้น'"></button>
            </div>
        </form>
    </template>
</x-modal>
@if ($hb->any() && ($handovers[(int) old('_handover')] ?? null))
    <div hidden x-init="h = { ...@js($handovers[(int) old('_handover')]), ...@js(\Illuminate\Support\Arr::only(session()->getOldInput(), ['receiver', 'doc_no', 'invoice_no', 'issue'])), at: @js(old('delivered_at', '')) }; $nextTick(() => $dispatch('open-modal', 'delivery-handover'))"></div>
@endif
