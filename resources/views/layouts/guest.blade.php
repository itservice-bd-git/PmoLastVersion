<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Avatar Electric PMO') }}</title>
        <link rel="icon" type="image/png" href="{{ asset('images/logo.png') }}">
        <link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}">

        <!-- Fonts -->
        <link rel="stylesheet" href="{{ asset('fonts/anuphan/anuphan.css') }}">

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-slate-800 antialiased bg-[#16181d]">
        {{-- the sign-in pages (2026-12-02): the company's building at dusk (public/images/login-factory.webp) whole and sharp,
             on the same photo blurred to fill the rest of the screen; the form on a white card - on the right of a wide screen
             (the building stays in view on the left), under the photo on a phone or tablet - the logo at its top, a thin
             orange line on its top edge like the light under the sign; its fields filled grey (app.css .auth-filled). --}}
        <div class="pointer-events-none fixed inset-0 select-none overflow-hidden" aria-hidden="true">
            <img src="{{ asset('images/login-factory.webp') }}" alt="" class="absolute inset-0 h-full w-full scale-110 object-cover blur-2xl brightness-[.7]">
            <img src="{{ asset('images/login-factory.webp') }}" alt="" class="absolute inset-0 h-full w-full object-contain object-top lg:object-left">
        </div>

        <main class="relative flex min-h-screen items-start justify-center px-4 pb-8 pt-[min(calc(80vw-1.5rem),60vh)] lg:items-center lg:justify-end lg:pr-[6vw] lg:pt-8">
            <div class="auth-filled w-full max-w-sm overflow-hidden rounded-2xl bg-white shadow-[0_30px_70px_-20px_rgba(0,0,0,0.7)]">
                <div class="h-1.5 bg-gradient-to-r from-[#f6a25c] via-[#e8590c] to-[#f6a25c]" aria-hidden="true"></div>
                <div class="px-6 py-8 sm:px-8">
                    <a href="/" class="mx-auto mb-3 block h-14 w-14 rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-[#C93A00]">
                        <img src="{{ asset('images/logo.png') }}" alt="Avatar Electric" class="h-full w-full object-contain">
                    </a>
                    {{ $slot }}
                </div>
            </div>
        </main>
    </body>
</html>
