{{-- The page's own message after a save (session success / error) as the same capsule window.showToast() makes
     (2026-12-04): under the top bar, in the middle; resources/js/app.js lets it go after a few seconds (an error stays
     longer, with ×). Drawn here so it shows even before the script runs. --}}
<div id="app-toast-container">
    @foreach (['success' => session('success'), 'error' => session('error')] as $type => $message)
        @if ($message)
            <div class="app-toast app-toast-{{ $type }} app-toast-show" data-type="{{ $type }}" role="{{ $type === 'error' ? 'alert' : 'status' }}">
                <span class="app-toast-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6">
                    @if ($type === 'error')<path stroke-linecap="round" d="M12 7v6.5M12 17h.01"/>@else<path stroke-linecap="round" stroke-linejoin="round" d="m5 12.5 4.5 4.5L19 7.5"/>@endif
                </svg></span>
                <span class="app-toast-text">{{ $message }}</span>
                <button type="button" class="app-toast-close" aria-label="ปิด"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg></button>
            </div>
        @endif
    @endforeach
</div>
