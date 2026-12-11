{{-- สรุปรายปี: the year's projects by the month they are due. Four looks of the same rows
     (App\Services\YearSummary): ภาพรวม (the default: the year as a board, a block a project in its month, then the
     period's x/y figures, the projects to follow up and the teams side by side), การ์ดรายเดือน (a card a month; a tap opens the month in a modal), ตาราง (a row a
     month, the year at the foot), ปฏิทิน (each month's projects, a line each), ยอดขาย (data.finance: a month's SOs by team, in the app's own cards and table). "% ผลิต | มูลค่า" swaps the numbers; มูลค่า
     only with data.finance. Its own CSS (resources/css/year-summary.css, ys-*) and script (resources/js/year-summary.js), both built by Vite. Status
     is a word and a shape as well as a colour. --}}
<x-app-layout>
    <x-slot name="header">
        <h1 class="text-lg font-semibold text-slate-900">สรุปรายปี</h1>
    </x-slot>

    @push('head')
        @vite('resources/css/year-summary.css')
    @endpush

    <div class="ys" id="ys">
        <div class="ys-bar">
            <div class="ys-pick">
                <a class="ys-sq" data-year-step="-1" href="{{ route('reports.year', ['year' => $data['year'] - 1]) }}" aria-label="ปีก่อน"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg></a>
                <span class="ys-yl" id="ys-yl" aria-live="polite">ปี {{ $data['year'] + 543 }}</span>
                <a class="ys-sq" data-year-step="1" href="{{ route('reports.year', ['year' => $data['year'] + 1]) }}" aria-label="ปีถัดไป"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg></a>
            </div>
            <div class="ys-tools">
            {{-- shown: ยอดขาย (first, the page opens on it) and การ์ดรายเดือน; ภาพรวม / ตาราง / ปฏิทิน stay in the code, unshown --}}
            <div class="ys-seg" role="group" aria-label="รูปแบบ" id="ys-view" @if (! $data['money']) hidden @endif>
                @if ($data['money'])<button type="button" data-view="sales" aria-pressed="true">ยอดขาย</button>@endif
                <button type="button" data-view="cards" aria-pressed="{{ $data['money'] ? 'false' : 'true' }}">การ์ดรายเดือน</button>
            </div>
            <label class="ys-sr" for="ys-team">ทีมขาย</label>
            <select class="ys-sel" id="ys-team"><option value="">ทุกทีม</option></select>
            @if ($data['money'])
                <div class="ys-seg" role="group" aria-label="ตัวเลขที่แสดง" id="ys-show">
                    <button type="button" data-show="pct" aria-pressed="false">% ผลิต</button>
                    <button type="button" data-show="money" aria-pressed="true">มูลค่า</button>
                </div>
            @endif
            </div>
        </div>
        <section class="ys-sum" id="ys-sum" aria-label="มูลค่าทั้งปี" hidden>
            <div class="ys-money" id="ys-money" hidden></div>
            <p class="ys-note" id="ys-money-note"></p>
        </section>
        <div class="ys-main">
            <div class="ys-chips" role="group" aria-label="กรองตามสถานะ" id="ys-chips"></div>
            <div class="ys-cards" id="ys-cards"></div>
            <div class="ys-tbl" id="ys-tbl" hidden></div>
            <div class="ys-year" id="ys-year" hidden></div>
            <div class="ys-chart" id="ys-chart" hidden></div>
            <div class="ys-sales" id="ys-sales" hidden></div>
        </div>

        <div class="ys-modal" id="ys-modal" hidden>
            <div class="ys-bd" data-close></div>
            <div class="ys-dlg" role="dialog" aria-modal="true" aria-labelledby="ys-dtitle">
                <header class="ys-dh">
                    <button type="button" class="btn btn-secondary" id="ys-mback" hidden><svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg><span id="ys-mback-text">กลับ</span></button>
                    <button type="button" class="ys-ib" id="ys-mprev" aria-label="เดือนก่อน"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg></button>
                    <button type="button" class="ys-ib" id="ys-mnext" aria-label="เดือนถัดไป"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg></button>
                    <h2 id="ys-dtitle"></h2>
                    <button type="button" class="ys-ib" data-close id="ys-mclose" aria-label="ปิด"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg></button>
                </header>
                <div class="ys-db" id="ys-dbody"></div>
                <footer class="ys-df">
                    <button type="button" class="btn btn-secondary" data-close>ปิด</button>
                    <a class="btn btn-primary" id="ys-mopen" href="#">เปิดหน้ารายเดือน</a>
                    <a class="btn btn-primary" id="ys-popen" href="#" hidden>เปิดหน้าโครงการ</a>
                </footer>
            </div>
        </div>
    </div>

    <script type="application/json" id="ys-data">@json($data)</script>
    @vite('resources/js/year-summary.js')
</x-app-layout>
