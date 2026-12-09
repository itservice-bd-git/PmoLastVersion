<x-app-layout>
    <x-slot name="header">
        <div class="flex min-w-0 items-center gap-2">
            <x-back-link :href="route('settings.users.index')" label="ผู้ใช้งาน" />
            <div class="min-w-0">
                <h1 class="text-lg font-semibold text-slate-900">เพิ่มผู้ใช้งาน</h1>
                <x-breadcrumb :items="[['ตั้งค่า', route('settings.index')], ['ผู้ใช้งาน', route('settings.users.index')], ['เพิ่มผู้ใช้งาน']]" />
            </div>
        </div>
    </x-slot>

    <x-settings-layout>
        <x-card class="max-w-3xl">
            <form method="POST" action="{{ route('settings.users.store') }}">
                @csrf
                @php $user = null; @endphp
                @include('settings.users._form')
                <div class="mt-6 flex justify-end gap-3">
                    <a href="{{ route('settings.users.index') }}" class="px-4 py-2 text-sm font-medium text-slate-600">ยกเลิก</a>
                    <button type="submit" class="btn btn-primary">เพิ่มผู้ใช้งาน</button>
                </div>
            </form>
        </x-card>
    </x-settings-layout>
</x-app-layout>
