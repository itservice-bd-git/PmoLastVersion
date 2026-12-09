<x-app-layout>
    <x-slot name="header">
        <div class="flex min-w-0 items-center gap-2">
            <x-back-link :href="route('settings.users.index')" label="ผู้ใช้งาน" />
            <div class="min-w-0">
                <h1 class="text-lg font-semibold text-slate-900">แก้ไขผู้ใช้งาน · {{ $user->name }}</h1>
                <x-breadcrumb :items="[['ตั้งค่า', route('settings.index')], ['ผู้ใช้งาน', route('settings.users.index')], [$user->name]]" />
            </div>
        </div>
    </x-slot>

    <x-settings-layout>
        <x-card class="max-w-3xl">
            <form method="POST" action="{{ route('settings.users.update', $user) }}">
                @csrf @method('PUT')
                @include('settings.users._form')
                <div class="mt-6 flex justify-end gap-3">
                    <a href="{{ route('settings.users.index') }}" class="btn btn-ghost">ยกเลิก</a>
                    <button type="submit" class="btn btn-primary">บันทึก</button>
                </div>
            </form>
        </x-card>

        {{-- deleting the person: here, apart from saving, with what it means (it was a red ลบ on every row of the list) --}}
        @unless ($user->id === auth()->id())
            <x-card class="mt-4 max-w-3xl">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0">
                        <h3 class="text-sm font-semibold text-slate-900">ลบผู้ใช้งานนี้</h3>
                        <p class="text-sm text-slate-600">ลบแล้วกู้คืนไม่ได้ ถ้าแค่ไม่ให้เข้าใช้ชั่วคราว ให้ปิดใช้งานแทน</p>
                    </div>
                    <form method="POST" action="{{ route('settings.users.destroy', $user) }}" data-confirm="ลบผู้ใช้งาน {{ $user->name }}? ลบแล้วกู้คืนไม่ได้" data-confirm-ok="ลบผู้ใช้งาน">
                        @csrf @method('DELETE')
                        <button class="btn btn-danger-outline">ลบผู้ใช้งาน</button>
                    </form>
                </div>
            </x-card>
        @endunless
    </x-settings-layout>
</x-app-layout>
