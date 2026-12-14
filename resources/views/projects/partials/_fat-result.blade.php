{{-- ผล FAT of the latest round (ProjectFatController::result): QC and anyone with edit.fat_result, from its first day. On the project
     page (_fat) and fetched into Planning's project window (resultForm, saved there as JSON). Needs $project and $fat. --}}
@php($bag = $errors->getBag('fatResult'))
<div>
<x-modal panel name="project-fat-result" maxWidth="md">
    <form method="POST" action="{{ route('project-fats.result', $fat) }}" class="space-y-4 p-6"
          x-data="{ status: @js(old('status', $fat->status === 'scheduled' ? '' : $fat->status)) }">
        @csrf
        <h3 class="text-base font-semibold text-slate-900">ผล FAT{{ $fat->round > 1 ? ' รอบที่ '.$fat->round : '' }} · {{ $project->project_no }}</h3>
        <p class="text-sm tabular-nums text-slate-700">{{ $fat->when() }}</p>
        @if ($bag->any())
            <p class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">{{ $bag->first() }}</p>
        @endif
        <fieldset>
            <legend class="text-sm font-semibold text-slate-800">ผล *</legend>
            <div class="mt-1 grid grid-cols-2 gap-2">
                <label class="flex h-11 cursor-pointer items-center justify-center gap-2 rounded-lg border text-sm font-semibold"
                       :class="status === 'passed' ? 'border-emerald-600 bg-emerald-50 text-emerald-800' : 'border-slate-300 text-slate-700 hover:border-slate-400'">
                    <input type="radio" name="status" value="passed" x-model="status" class="sr-only" required>ผ่าน
                </label>
                <label class="flex h-11 cursor-pointer items-center justify-center gap-2 rounded-lg border text-sm font-semibold"
                       :class="status === 'failed' ? 'border-red-600 bg-red-50 text-red-800' : 'border-slate-300 text-slate-700 hover:border-slate-400'">
                    <input type="radio" name="status" value="failed" x-model="status" class="sr-only">ไม่ผ่าน
                </label>
            </div>
        </fieldset>
        <label class="block text-sm font-semibold text-slate-800">หมายเหตุ
            <textarea name="note" rows="3" maxlength="500" placeholder="เช่น เหตุผลที่ไม่ผ่าน" class="mt-1 block w-full rounded-lg border-slate-300 text-sm font-normal">{{ old('note', $fat->note) }}</textarea>
        </label>
        <div class="panel-foot flex items-center gap-2">
            <button type="button" @click="$dispatch('close-modal', 'project-fat-result')" class="btn btn-ghost ml-auto text-slate-600">ยกเลิก</button>
            <button type="submit" class="btn btn-primary" :disabled="! status">บันทึกผล</button>
        </div>
    </form>
</x-modal>
</div>
