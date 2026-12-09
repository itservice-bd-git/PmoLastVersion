<x-guest-layout>
    {{-- the system's name, as the side menu has it --}}
    <h1 class="mb-6 text-center" style="text-wrap: balance">
        <span class="block text-sm font-medium text-slate-600">เข้าสู่ระบบ</span>
        <span class="mt-1 block text-xl font-semibold leading-snug text-ae-navy">Project &amp; Production Tracking</span>
    </h1>
    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />
    {{-- shown by resources/js/session-expiry.js when a page was sent here because its login ran out --}}
    @unless (session('status'))
        <p id="session-expired-note" hidden class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm font-medium text-amber-900">หมดเวลาเข้าสู่ระบบ กรุณาเข้าสู่ระบบใหม่ แล้วระบบจะพากลับไปหน้าเดิม</p>
    @endunless

    <form method="POST" action="{{ route('login') }}">
        @csrf

        <!-- Username -->
        <div>
            <x-input-label for="email" :value="__('Username')" />
            <x-text-input id="email" class="block mt-1.5 w-full" type="text" name="email" :value="old('email')" required autofocus autocomplete="username" placeholder="ชื่อผู้ใช้งาน" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Password -->
        <div class="mt-4">
            <x-input-label for="password" :value="__('Password')" />

            <x-text-input id="password" class="block mt-1.5 w-full"
                            type="password" placeholder="รหัสผ่าน"
                            name="password"
                            required autocomplete="current-password" />

            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Remember Me -->
        <div class="block mt-4">
            <label for="remember_me" class="inline-flex items-center">
                <input id="remember_me" type="checkbox" class="rounded border-slate-300 text-[#C93A00] shadow-sm focus:ring-[#C93A00]" name="remember">
                <span class="ms-2 text-sm text-slate-600">{{ __('Remember me') }}</span>
            </label>
        </div>

        {{--
            "Forgot your password?" intentionally omitted here - that flow
            emails a reset link, and accounts are plain usernames (not real
            email addresses) for now (2026-09-30), so it wouldn't have
            anywhere real to send to. An Admin can set a new password for
            anyone directly via Settings > Users instead - no email needed.
            The routes/views for it still exist if email login comes back.
        --}}
        {{-- the button the width of the card, in the sidebar's lamp orange (its dark shade: white reads on it), สมัครสมาชิก under it --}}
        <div class="mt-7 flex flex-col items-center gap-3">
            <x-primary-button class="min-h-[2.75rem] w-full justify-center rounded-md bg-[#C93A00] text-sm font-semibold hover:bg-[#A83000] active:bg-[#8F2900] focus-visible:ring-[#C93A00]">
                {{ __('Log in') }}
            </x-primary-button>

            @if (Route::has('register'))
                <a class="text-sm text-slate-600 underline hover:text-slate-900 rounded-md focus:outline-none focus-visible:ring-2 focus-visible:ring-[#C93A00]" href="{{ route('register') }}">
                    {{ __('Register') }}
                </a>
            @endif
        </div>
    </form>
</x-guest-layout>
