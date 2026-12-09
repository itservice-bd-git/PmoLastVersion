{{-- "Are you sure?" of the whole app (2026-12-04, layouts/app + x-embed-layout): on a phone a sheet rising from the bottom,
     big buttons for the factory; from sm up a small box in the middle, "ยกเลิก" and the action side by side at the right
     (the sheet was awkward with a mouse, 2026-12-04). Asked through window.pmoConfirm() or data-confirm on a form / button
     (resources/js/confirm-sheet.js). The button names the action; red for deleting / cancelling, blue otherwise; "ยกเลิก"
     takes the focus first on a red one, so a stray Enter keeps things as they were. With `type` (deleting a project) the
     button waits for that word to be typed. --}}
<div x-data="{
        open: false, o: {}, typed: '', resolve: null, back: null,
        ask(d) {
            if (this.resolve) this.resolve(false);
            this.o = d; this.typed = ''; this.resolve = d.resolve; this.back = document.activeElement; this.open = true;
            this.$nextTick(() => setTimeout(() => (this.o.type ? this.$refs.typed : (this.o.tone === 'danger' ? this.$refs.no : this.$refs.ok)).focus(), 60));
        },
        get ready() { return !this.o.type || this.typed.trim() === this.o.type; },
        finish(yes) {
            if (!this.open) return;
            if (yes && !this.ready) return;
            this.open = false;
            const r = this.resolve; this.resolve = null;
            if (this.back && this.back.isConnected) this.back.focus({ preventScroll: true });
            r && r(yes);
        },
        trap(e) {
            const f = [...this.$refs.sheet.querySelectorAll('input, button:not([disabled])')];
            if (!f.length) return;
            const i = f.indexOf(document.activeElement);
            if (e.shiftKey && i <= 0) { e.preventDefault(); f[f.length - 1].focus(); }
            else if (!e.shiftKey && i === f.length - 1) { e.preventDefault(); f[0].focus(); }
        },
     }"
     x-on:pmo-confirm.window="ask($event.detail)"
     x-on:keydown.escape.window.capture="if (open) { $event.stopImmediatePropagation(); finish(false); }"
     x-show="open" x-cloak
     class="fixed inset-0 z-[90] flex items-end justify-center sm:items-center sm:p-4">
    <div x-show="open" x-transition.opacity.duration.200ms class="absolute inset-0 bg-ae-navy/60" @click="finish(false)"></div>

    <form x-ref="sheet" @submit.prevent="finish(true)" @keydown.tab="trap($event)" x-show="open"
          x-transition:enter="transition ease-out duration-200 motion-reduce:transition-none" x-transition:enter-start="translate-y-full sm:translate-y-0 sm:scale-95 sm:opacity-0" x-transition:enter-end="translate-y-0 sm:scale-100 sm:opacity-100"
          x-transition:leave="transition ease-in duration-150 motion-reduce:transition-none" x-transition:leave-start="translate-y-0 sm:opacity-100" x-transition:leave-end="translate-y-full sm:translate-y-0 sm:opacity-0"
          role="alertdialog" aria-modal="true" aria-labelledby="confirm-sheet-title" aria-describedby="confirm-sheet-body"
          class="relative w-full max-w-lg rounded-t-2xl bg-white px-5 pb-[max(1.25rem,env(safe-area-inset-bottom))] pt-3 shadow-2xl sm:max-w-md sm:rounded-2xl sm:p-6">
        <span class="mx-auto mb-4 block h-1.5 w-11 rounded-full bg-slate-300 sm:hidden" aria-hidden="true"></span>

        <div class="flex items-start gap-3">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full"
                  :class="o.tone === 'danger' ? 'bg-red-50 text-red-700' : 'bg-blue-50 text-blue-700'" aria-hidden="true">
                <svg x-show="o.tone === 'danger'" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M10 11v6M14 11v6M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2l1-12M9 7V4h6v3"/></svg>
                <svg x-show="o.tone !== 'danger'" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" stroke-linejoin="round" d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6v.6M12 17.2h.01"/></svg>
            </span>
            <div class="min-w-0 flex-1 pt-0.5">
                <h2 id="confirm-sheet-title" class="break-words text-lg font-semibold leading-snug text-slate-900" x-text="o.title"></h2>
                <p id="confirm-sheet-body" x-show="o.body" class="mt-1 whitespace-pre-line break-words text-sm leading-relaxed text-slate-700" x-text="o.body"></p>
            </div>
        </div>

        <label x-show="o.type" class="mt-4 block text-sm text-slate-700">
            พิมพ์ <b class="font-semibold text-slate-900" x-text="o.type"></b> เพื่อยืนยัน
            <input x-ref="typed" x-model="typed" type="text" autocomplete="off" autocapitalize="off" spellcheck="false" class="field mt-1.5 w-full">
        </label>

        {{-- phone: the action on top, both full width and 48px; from sm: "ยกเลิก" then the action, at the right, 40px --}}
        <div class="mt-5 grid gap-2 sm:mt-6 sm:flex sm:flex-row-reverse sm:justify-start">
            <button x-ref="ok" type="submit" :disabled="!ready" class="btn min-h-12 w-full text-base sm:min-h-10 sm:w-auto sm:min-w-[7rem] sm:text-sm" :class="o.tone === 'danger' ? 'btn-danger' : 'btn-primary'" x-text="o.ok"></button>
            <button x-ref="no" type="button" @click="finish(false)" class="btn btn-secondary min-h-12 w-full text-base sm:min-h-10 sm:w-auto sm:text-sm" x-text="o.cancel || 'ยกเลิก'"></button>
        </div>
    </form>
</div>
