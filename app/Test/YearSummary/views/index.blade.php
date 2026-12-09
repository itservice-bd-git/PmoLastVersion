{{-- สรุปรายปี (ทดลอง, app/Test/YearSummary): the year's projects by the month they are due. Four looks of the same rows
     (App\Test\YearSummary\YearSummary): ภาพรวม (the default: the year as a board, a block a project in its month, then the
     period's x/y figures, the projects to follow up and the teams side by side), การ์ดรายเดือน (a card a month; a tap opens the month in a modal), ตาราง (a row a
     month, the year at the foot), ปฏิทิน (each month's projects, a line each), ยอดขาย (data.finance: a month's SOs by team, in the app's own cards and table). "% ผลิต | มูลค่า" swaps the numbers; มูลค่า
     only with data.finance. Self-contained while it is a trial: its own CSS (ys-*) and script here, no Vite build. Status
     is a word and a shape as well as a colour. --}}
<x-app-layout>
    <x-slot name="header">
        <h1 class="text-lg font-semibold text-slate-900">สรุปรายปี <span class="text-sm font-medium text-amber-700">(หน้าทดลอง)</span></h1>
    </x-slot>

    <style>
        .ys { --ys-ink: #1e293b; --ys-mute: #64748b; --ys-line: #e2e8f0; --ys-steel: #0B1F3A; --ys-copper: #1479D7;   /* the app's navy (selected, plan) and electric blue (links, now) */
              --ys-done: #16a34a; --ys-behind: #e8930c; --ys-late: #b91c1c; --ys-ok: #94a3b8;
              display: grid; gap: 20px; color: var(--ys-ink); font-size: 14px;
              --ys-lift: 0 1px 2px rgba(15, 23, 42, .05); }
        .ys-sum, .ys-main { display: grid; gap: 10px; }
        .ys * { min-width: 0; }
        .ys [hidden] { display: none !important; }
        .ys button { font: inherit; color: inherit; }
        .ys .ys-sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
        .ys-bar { display: flex; flex-wrap: wrap; gap: 10px 16px; align-items: center; }
        .ys-tools { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-left: auto; }
        @media (max-width: 860px) { .ys-tools { margin-left: 0; } }
        .ys-seg { display: inline-flex; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; padding: 2px; }
        .ys-seg button { border: 0; background: none; height: 38px; padding: 0 14px; border-radius: 6px; font-weight: 600; cursor: pointer; }
        .ys-seg button[aria-pressed=true] { background: var(--ys-steel); color: #fff; }
        .ys-seg button:disabled { opacity: .45; cursor: not-allowed; }
        .ys-pick { display: flex; align-items: center; gap: 6px; }
        .ys-sq { width: 44px; height: 44px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; display: grid; place-items: center; }
        .ys-sq svg { width: 20px; height: 20px; }
        .ys-yl { font-size: 18px; font-weight: 600; height: 44px; display: grid; place-items: center; background: #fff; border: 1px solid #cbd5e1; border-radius: 8px; padding: 0 18px; }
        .ys-sel { height: 44px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; padding: 0 32px 0 12px; font-size: 14px; }
        .ys-chips { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; background: #fff; border: 1px solid var(--ys-line); border-radius: 12px; padding: 6px 8px; box-shadow: var(--ys-lift); }
        .ys-chip { display: inline-flex; align-items: center; gap: 7px; height: 36px; border: 0; background: none; border-radius: 8px; padding: 0 12px; cursor: pointer; }
        .ys-chip:hover:not(:disabled) { background: #f8fafc; }
        .ys-chip[aria-pressed=true] { background: #f1f5f9; box-shadow: inset 0 0 0 1px #cbd5e1; }
        .ys-chip:disabled { opacity: .45; cursor: default; }
        .ys-chip b { font-variant-numeric: tabular-nums; }
        .ys-chip .ys-cm { color: var(--ys-mute); }
        .ys-lead { color: var(--ys-mute); padding: 0 14px 0 8px; margin-right: 4px; border-right: 1px solid var(--ys-line); line-height: 28px; }
        .ys-lamp { flex: none; width: 18px; height: 18px; border-radius: 99px; display: inline-grid; place-items: center; color: #fff; }
        .ys-lamp svg { width: 12px; height: 12px; }
        .ys-lamp.done { background: var(--ys-done); } .ys-lamp.late { background: var(--ys-late); } .ys-lamp.behind { background: var(--ys-behind); }
        .ys-lamp.ok { background: #fff; box-shadow: inset 0 0 0 2px var(--ys-ok); }
        .ys-split { display: flex; height: 8px; border-radius: 99px; overflow: hidden; background: #e2e8f0; }
        .ys-split i { display: block; height: 100%; }
        /* the year in money */
        .ys-money { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); background: #fff; border: 1px solid var(--ys-line); border-radius: 12px; overflow: hidden; box-shadow: var(--ys-lift); }
        .ys-money > div { padding: 12px 16px; gap: 2px; border-left: 1px solid var(--ys-line); display: grid; }
        .ys-money > div:first-child { border-left: 0; }
        .ys-k { font-size: 13px; color: var(--ys-mute); display: flex; align-items: center; gap: 6px; }
        .ys-v { font-size: 20px; font-weight: 600; font-variant-numeric: tabular-nums; line-height: 1.3; }
        .ys-v small { font-size: 13px; font-weight: 500; color: var(--ys-mute); }
        .ys-s { font-size: 13px; color: #475569; font-variant-numeric: tabular-nums; }
        @media (max-width: 860px) { .ys-money { grid-template-columns: repeat(2, minmax(0, 1fr)); } .ys-money > div:nth-child(3) { border-left: 0; } .ys-money > div:nth-child(n+3) { border-top: 1px solid var(--ys-line); } }
        .ys-note { font-size: 13px; color: var(--ys-mute); margin: 0 4px; }
        /* cards */
        .ys-cards, .ys-year { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; align-items: start; }
        .ys-cards { align-items: stretch; }
        @media (max-width: 1180px) { .ys-cards, .ys-year { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        @media (max-width: 860px) { .ys-cards, .ys-year { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 560px) { .ys-cards, .ys-year { grid-template-columns: 1fr; } }
        .ys-mc { display: flex; flex-direction: column; text-align: left; background: #fff; border: 1px solid var(--ys-line); border-radius: 12px; padding: 16px; cursor: pointer; box-shadow: var(--ys-lift); transition: border-color .15s, box-shadow .15s; }
        .ys-mc:hover { border-color: #cbd5e1; box-shadow: 0 6px 16px -10px rgba(15, 23, 42, .35); }
        .ys-mc.now { border-color: var(--ys-steel); box-shadow: 0 0 0 1px var(--ys-steel); }
        .ys-mc.none { background: #f8fafc; cursor: default; box-shadow: none; border-style: dashed; }
        .ys-mc .ys-t { display: flex; justify-content: space-between; align-items: baseline; gap: 8px; }
        .ys-mc .ys-t b { font-size: 16px; font-weight: 600; }
        .ys-mc .ys-t span { font-size: 13px; color: var(--ys-mute); }
        .ys-mc.now .ys-t span { color: var(--ys-ink); font-weight: 600; }
        .ys-big { font-size: 24px; font-weight: 600; font-variant-numeric: tabular-nums; line-height: 1.25; margin-top: 4px; }
        .ys-big small { font-size: 14px; font-weight: 500; color: var(--ys-mute); }
        .ys-mc.none .ys-big { font-size: 14px; color: #94a3b8; font-weight: 500; }
        .ys-mc dl { margin: 12px 0 0; padding-top: 10px; border-top: 1px solid #f1f5f9; display: grid; grid-template-columns: 1fr auto; gap: 4px 12px; font-size: 13px; }
        .ys-mc dt { color: var(--ys-mute); } .ys-mc dd { margin: 0; text-align: right; font-variant-numeric: tabular-nums; font-weight: 600; }
        .ys-lt { color: var(--ys-late) !important; font-weight: 600; }
        .ys-go { margin-top: auto; padding-top: 12px; font-size: 13px; font-weight: 600; color: var(--ys-copper); }
        /* table */
        .ys-tbl { background: #fff; border: 1px solid var(--ys-line); border-radius: 12px; overflow-x: auto; box-shadow: var(--ys-lift); }
        .ys-tbl table { width: 100%; border-collapse: collapse; min-width: 980px; }
        .ys-tbl th { font-size: 13px; font-weight: 500; color: var(--ys-mute); text-align: right; padding: 10px 12px; border-bottom: 1px solid var(--ys-line); white-space: nowrap; vertical-align: bottom; }
        .ys-tbl th:first-child, .ys-tbl td:first-child { text-align: left; }
        .ys-tbl td { padding: 9px 12px; border-bottom: 1px solid #f1f5f9; text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .ys-tbl tbody tr[data-month] { cursor: pointer; }
        .ys-tbl tbody tr[data-month]:hover td { background: #f8fafc; }
        .ys-tbl tr.now td { background: #EAF4FF; }
        .ys-tbl tr.none td { color: #94a3b8; }
        .ys-tbl td small { display: block; font-size: 13px; color: var(--ys-mute); }
        .ys-tbl tfoot td { font-weight: 700; border-top: 2px solid var(--ys-ink); border-bottom: 0; background: #f8fafc; }
        .ys-tbl .ys-split { width: 120px; display: inline-flex; vertical-align: middle; height: 6px; }
        /* calendar */
        .ys-mo { background: #fff; border: 1px solid var(--ys-line); border-radius: 12px; display: flex; flex-direction: column; box-shadow: var(--ys-lift); }
        .ys-mo.past { background: #f8fafc; }
        .ys-mo.now { border-color: var(--ys-steel); box-shadow: 0 0 0 1px var(--ys-steel); }
        .ys-mh { display: flex; align-items: center; gap: 8px; padding: 9px 12px; border-bottom: 1px solid var(--ys-line); border-radius: 12px 12px 0 0; }
        .ys-mo.now .ys-mh { background: var(--ys-steel); color: #fff; border-color: var(--ys-steel); }
        .ys-mh h3 { margin: 0; font-size: 16px; font-weight: 600; flex: 1; }
        .ys-mh h3 small { font-weight: 500; font-size: 13px; color: var(--ys-mute); margin-left: 6px; }
        .ys-mo.now .ys-mh h3 small { color: #cbd5e1; }
        .ys-mv { font-size: 13px; font-weight: 600; font-variant-numeric: tabular-nums; }
        .ys-mo .ys-split { margin: 8px 12px 0; height: 6px; }
        .ys-tally { display: flex; gap: 10px; padding: 8px 12px 2px; font-size: 13px; color: #334155; font-variant-numeric: tabular-nums; }
        .ys-tally span { display: flex; align-items: center; gap: 4px; }
        .ys-tally .ys-lamp { width: 14px; height: 14px; } .ys-tally .ys-lamp svg { width: 9px; height: 9px; }
        .ys-mo ul { list-style: none; margin: 0; padding: 4px 6px 6px; }
        .ys-row { width: 100%; display: grid; grid-template-columns: 22px 18px minmax(0, 1fr) auto; gap: 6px; align-items: center; border: 0; background: none; text-align: left; padding: 5px 6px; border-radius: 8px; cursor: pointer; font-size: 13px; }
        .ys-row:hover { background: #f1f5f9; }
        .ys-row[aria-expanded=true] { background: #EAF4FF; }
        .ys-row .ys-d { font-variant-numeric: tabular-nums; color: var(--ys-mute); text-align: right; }
        .ys-row .ys-nm { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; font-weight: 500; }
        .ys-row .ys-pc { font-variant-numeric: tabular-nums; color: #334155; font-weight: 600; }
        .ys-row.late .ys-pc { color: var(--ys-late); }
        .ys-dim .ys-row { opacity: .3; } .ys-dim .ys-row.hit { opacity: 1; }
        .ys-more { border: 0; background: none; width: 100%; text-align: left; padding: 6px 10px 8px 40px; font-size: 13px; font-weight: 600; color: var(--ys-copper); cursor: pointer; }
        .ys-empty { padding: 10px 12px 12px; font-size: 13px; color: #94a3b8; margin: 0; }
        .ys-det { margin: 2px 4px 6px 30px; padding: 8px 10px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; font-size: 13px; color: #334155; display: grid; gap: 2px; }
        .ys-det b { color: var(--ys-ink); font-weight: 600; }
        .ys-det a, .ys-link { color: var(--ys-copper); font-weight: 600; }
        .ys-det a:hover, .ys-link:hover, .ys-more:hover { text-decoration: underline; }
        /* the month, a project, a cabinet, a department: one panel from the right, the same size at every level (as the
           project panel of reports / the dashboard: full height, 560px on a tablet, up to 880px on a laptop) */
        .ys-modal { position: fixed; inset: 0; z-index: 70; display: flex; justify-content: flex-end; align-items: stretch; }
        .ys-bd { position: absolute; inset: 0; background: rgba(15, 23, 42, .25); }
        .ys-dlg { position: relative; width: 100%; height: 100vh; height: 100dvh; display: flex; flex-direction: column; background: #fff; border-left: 1px solid var(--ys-line);
                  box-shadow: -12px 0 32px -12px rgba(15, 23, 42, .22); animation: ys-in .3s ease-out; container-type: inline-size; }
        @media (min-width: 640px) { .ys-dlg { max-width: 560px; } }
        @media (min-width: 1024px) { .ys-dlg { max-width: min(880px, calc(100vw - 5rem)); } }
        @keyframes ys-in { from { transform: translateX(100%); } to { transform: none; } }
        @media (prefers-reduced-motion: reduce) { .ys-dlg { animation: none; } .ys-mc { transition: none; } }
        .ys-dh { display: flex; align-items: center; gap: 8px; padding: 14px 20px; border-bottom: 1px solid var(--ys-line); }
        .ys-dh h2 { margin: 0; font-size: 18px; font-weight: 600; flex: 1; line-height: 1.35; overflow-wrap: anywhere; }
        .ys-dh h2 small { font-size: 14px; color: var(--ys-mute); font-weight: 500; margin-left: 8px; }
        .ys-ib { width: 40px; height: 40px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; display: grid; place-items: center; cursor: pointer; }
        .ys-ib:disabled { opacity: .35; cursor: default; }
        .ys-ib svg { width: 18px; height: 18px; }
        .ys-db { flex: 1; min-height: 0; overflow-y: auto; overscroll-behavior: contain; padding: 16px 20px 20px; display: grid; gap: 16px; align-content: start; }
        .ys-figs { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); border: 1px solid var(--ys-line); border-radius: 12px; overflow: hidden; }
        .ys-figs > div { padding: 10px 12px; border-left: 1px solid var(--ys-line); display: grid; }
        .ys-figs > div:first-child { border-left: 0; }
        .ys-figs .ys-v { font-size: 18px; }
        /* inside the panel its width decides, not the screen's */
        @container (max-width: 700px) { .ys-figs { grid-template-columns: repeat(2, minmax(0, 1fr)); } .ys-figs > div { border-left: 0; border-top: 1px solid var(--ys-line); } }
        .ys-dchips { display: flex; flex-wrap: wrap; gap: 6px; }
        .ys-dchips .ys-chip { border: 1px solid var(--ys-line); }
        /* the month's projects as cards (a tap: the project, down to its deliveries) */
        .ys-pcards { display: grid; grid-template-columns: repeat(auto-fill, minmax(15rem, 1fr)); gap: 12px; }
        .ys-pcard { display: grid; gap: 4px; text-align: left; background: #fff; border: 1px solid var(--ys-line); border-radius: 12px; padding: 12px; cursor: pointer; box-shadow: var(--ys-lift); }
        .ys-pcard:hover { border-color: #cbd5e1; box-shadow: 0 6px 16px -10px rgba(15, 23, 42, .35); }
        .ys-pcard.late { border-color: #fecaca; }
        .ys-r1 { display: flex; justify-content: space-between; align-items: center; gap: 6px; font-size: 13px; }
        .ys-pname { font-weight: 600; line-height: 1.35; overflow-wrap: anywhere; }
        .ys-one { font-size: 13px; color: var(--ys-mute); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ys-r3 { display: flex; align-items: center; gap: 8px; font-size: 13px; margin-top: 2px; }
        .ys-pbar { flex: 1; height: 6px; border-radius: 99px; background: #e2e8f0; overflow: hidden; position: relative; }
        .ys-pbar i { display: block; height: 100%; background: #1479D7; border-radius: 99px; }
        .ys-pbar.done i { background: var(--ys-done); }
        .ys-r4 { display: flex; justify-content: space-between; gap: 8px; font-size: 13px; color: #334155; }
        .ys-pill { display: inline-flex; align-items: center; gap: 6px; border-radius: 2px; padding: 2px 8px 2px 4px; font-size: 13px; font-weight: 600; white-space: nowrap; }
        .ys-pill.late { background: #fef2f2; color: #b91c1c; } .ys-pill.behind { background: #fff7ed; color: #9a3412; }
        .ys-pill.done { background: #f0fdf4; color: #166534; } .ys-pill.ok { background: #f1f5f9; color: #334155; }
        .ys-tag { display: inline-flex; align-items: center; gap: 4px; border-radius: 2px; padding: 2px 8px; background: #f1f5f9; color: #334155; font-size: 13px; }
        .ys-tag.hot { background: #fef2f2; color: #991b1b; font-weight: 600; } .ys-tag.wait { background: #fff7ed; color: #9a3412; } .ys-tag.flag { background: #eef2ff; color: #3730a3; font-weight: 600; }
        .ys-pd { display: grid; gap: 20px; }
        .ys-pd > section { padding-top: 18px; border-top: 1px solid var(--ys-line); }
        .ys-pd h3 { margin: 0 0 12px; font-size: 16px; font-weight: 600; display: flex; gap: 8px; align-items: baseline; }
        .ys-pd h3 small { font-weight: 500; color: var(--ys-mute); font-size: 13px; }
        .ys-kv { display: grid; grid-template-columns: repeat(auto-fill, minmax(12rem, 1fr)); gap: 12px 20px; margin: 0; }
        .ys-kv > div { display: grid; gap: 2px; align-content: start; }
        .ys-kv dt { font-size: 13px; color: var(--ys-mute); }
        .ys-kv dd { margin: 0; font-size: 14px; font-weight: 600; overflow-wrap: anywhere; display: flex; flex-wrap: wrap; gap: 4px 8px; align-items: center; }
        .ys-kv dd small { font-size: 13px; font-weight: 500; color: var(--ys-mute); }
        .ys-prog { display: grid; gap: 8px; background: #f8fafc; border-radius: 12px; padding: 14px 16px; }
        .ys-prog .ys-pbar { height: 12px; overflow: visible; background: #e2e8f0; }
        .ys-prog .ys-plan { position: absolute; top: -4px; width: 3px; height: 20px; background: var(--ys-steel); border-radius: 2px; transform: translateX(-50%); }
        .ys-prog .ys-pt { display: flex; justify-content: space-between; font-size: 13px; color: #475569; }
        .ys-prog .ys-pt b { font-size: 18px; color: var(--ys-ink); }
        .ys-cabs { display: grid; grid-template-columns: repeat(auto-fill, minmax(15rem, 1fr)); gap: 6px 16px; }
        .ys-cab { display: grid; grid-template-columns: minmax(0, 1fr) 7rem 3rem; gap: 8px; align-items: center; font-size: 13px; }
        .ys-cab span:first-child { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ys-round { border: 1px solid var(--ys-line); border-radius: 10px; padding: 10px 12px; display: grid; gap: 8px; }
        .ys-round + .ys-round { margin-top: 8px; }
        .ys-round.late { border-color: #fecaca; }
        .ys-rh { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 12px; }
        .ys-rh { font-size: 13px; } .ys-rh b { font-size: 14px; }
        .ys-dot { display: inline-flex; align-items: center; gap: 6px; font-weight: 600; font-size: 13px; }
        .ys-dot i { width: 10px; height: 10px; border-radius: 99px; display: inline-block; }
        .ys-steps { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 0; list-style: none; margin: 0; padding: 0; }
        .ys-steps li { position: relative; padding: 18px 4px 0; font-size: 13px; line-height: 1.35; color: #94a3b8; text-align: center; }
        .ys-steps li::before { content: ""; position: absolute; top: 6px; left: 0; right: 0; height: 3px; background: #e2e8f0; }
        .ys-steps li:first-child::before { left: 50%; } .ys-steps li:last-child::before { right: 50%; }
        .ys-steps li::after { content: ""; position: absolute; top: 1px; left: 50%; width: 13px; height: 13px; margin-left: -6.5px; border-radius: 99px; background: #fff; box-shadow: inset 0 0 0 2px #cbd5e1; }
        .ys-steps li.on { color: var(--ys-ink); } .ys-steps li.on::before { background: var(--ys-done); } .ys-steps li.on::after { background: var(--ys-done); box-shadow: none; }
        .ys-steps li b { display: block; font-weight: 600; }
        @container (max-width: 520px) { .ys-steps { grid-template-columns: repeat(2, minmax(0, 1fr)); row-gap: 8px; } }
        .ys-rd { display: grid; grid-template-columns: 6.5rem minmax(0, 1fr); gap: 2px 10px; margin: 0; font-size: 12px; line-height: 1.45; }
        .ys-rd dt { color: var(--ys-mute); } .ys-rd dd { margin: 0; overflow-wrap: anywhere; }
        .ys-rd dd.ys-issue { color: #b91c1c; font-weight: 600; }
        .ys-files { display: flex; flex-wrap: wrap; gap: 6px; }
        .ys-files a { display: inline-flex; align-items: center; gap: 6px; border: 1px solid var(--ys-line); border-radius: 6px; padding: 2px 8px; font-size: 13px; color: var(--ys-copper); font-weight: 600; }
        .ys-files img { width: 28px; height: 28px; object-fit: cover; border-radius: 6px; }
        .ys-wait { padding: 30px; text-align: center; color: var(--ys-mute); }
        /* a project card with a photo from the site puts it on the left; without one the card is text only */
        .ys-pcard.has-pic { grid-template-columns: 3.5rem minmax(0, 1fr); column-gap: 12px; align-items: start; }
        .ys-pcard > .ys-pic { grid-row: span 5; width: 3.5rem; height: 4.75rem; border-radius: 8px; background: #f1f5f9; overflow: hidden; }
        .ys-pcard > .ys-pic img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .ys-pcard.has-pic > :not(.ys-pic) { grid-column: 2; }
        .ys-cablist { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; }
        /* zooming in past the project: a cabinet, its tasks and subtasks */
        .ys-cablist button { display: grid; grid-template-columns: minmax(0, 1fr) minmax(4rem, 8rem) 3rem 16px; align-items: center; gap: 12px; width: 100%; font: inherit; font-size: 14px; color: inherit; text-align: left; background: #fff; border: 1px solid var(--ys-line); border-radius: 8px; padding: 8px 10px; cursor: pointer; }
        .ys-cablist button:hover, .ys-cablist button:focus-visible { border-color: var(--ys-steel); }
        .ys-cablist button > span:first-child { overflow-wrap: anywhere; }
        .ys-cablist b { text-align: right; font-variant-numeric: tabular-nums; }
        .ys-chev { width: 16px; height: 16px; color: var(--ys-mute); flex: none; }
        .ys-task { border: 1px solid var(--ys-line); border-radius: 10px; padding: 12px; background: #fff; }
        .ys-task + .ys-task { margin-top: 10px; }
        .ys-th { display: grid; grid-template-columns: minmax(0, 1fr) minmax(4rem, 8rem) 3rem; align-items: center; gap: 12px; font-size: 14px; }
        .ys-th > b:first-child { font-weight: 600; overflow-wrap: anywhere; }
        .ys-th > b:last-child { text-align: right; font-variant-numeric: tabular-nums; }
        .ys-subs { list-style: none; margin: 8px 0 0; padding: 0; }
        .ys-subs li { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 4px 12px; align-items: start; padding: 9px 0; border-top: 1px solid #f1f5f9; font-size: 14px; }
        .ys-subs li > div:first-child { display: grid; gap: 2px; min-width: 0; overflow-wrap: anywhere; }
        .ys-subs .ys-se { display: grid; justify-items: end; gap: 2px; text-align: right; }
        .ys-st { display: inline-block; border-radius: 2px; padding: 2px 8px; font-size: 13px; background: #f1f5f9; color: #334155; white-space: nowrap; }
        .ys-st.done { background: #f0fdf4; color: #166534; } .ys-st.late { background: #fef2f2; color: #991b1b; font-weight: 600; }
        .ys-st.wait { background: #fff7ed; color: #9a3412; } .ys-st.held { background: #fefce8; color: #854d0e; }
        @container (max-width: 480px) { .ys-subs li { grid-template-columns: minmax(0, 1fr); } .ys-subs .ys-se { justify-items: start; text-align: left; } }
        .ys-steps li { padding-top: 30px; } .ys-steps li .ys-sub { font-size: 11px; }
        .ys-steps li::before { top: 11px; height: 2px; }
        .ys-steps li::after { display: none; }
        .ys-steps .ys-si { position: absolute; top: 0; left: 50%; width: 24px; height: 24px; margin-left: -12px; border-radius: 99px; background: #fff; box-shadow: inset 0 0 0 2px #cbd5e1; color: #94a3b8; display: grid; place-items: center; z-index: 1; }
        .ys-steps .ys-si svg { width: 14px; height: 14px; }
        .ys-steps li.on .ys-si { background: var(--ys-done); box-shadow: none; color: #fff; }
        .ys-photos { display: grid; grid-template-columns: repeat(auto-fill, minmax(9rem, 1fr)); gap: 8px; }
        .ys-photos a { display: block; border-radius: 8px; overflow: hidden; background: #f1f5f9; aspect-ratio: 4 / 3; position: relative; }
        .ys-photos img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .ys-photos span { position: absolute; left: 0; right: 0; bottom: 0; padding: 14px 8px 5px; font-size: 13px; color: #fff; background: linear-gradient(transparent, rgba(0, 0, 0, .6)); }
        .ys-photos a.ys-gone { display: none; }
        .ys-sub { font-size: 13px; color: var(--ys-mute); }
        .ys-st { display: flex; gap: 6px; align-items: center; white-space: nowrap; }
        .ys-df { display: flex; justify-content: flex-end; gap: 8px; padding: 12px 20px; border-top: 1px solid var(--ys-line); }
        .ys :focus-visible { outline: 2px solid var(--ys-copper); outline-offset: 2px; }
        /* ภาพรวม (for the CEO): the year's figures, the company's plan against what is done (cumulative, by month), then the
           same for each team. Everything leads somewhere: a figure to its projects, a month to its projects, a team to the
           page for that team */
        .ys-chart { display: grid; gap: 16px; position: relative; }
        .ys-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); background: #fff; border: 1px solid var(--ys-line); border-radius: 14px; box-shadow: var(--ys-lift); overflow: hidden; }
        @media (max-width: 860px) { .ys-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        .ys-kpi { display: grid; gap: 2px; align-content: start; text-align: left; border: 0; border-left: 1px solid var(--ys-line); background: none; padding: 14px 18px; cursor: pointer; }
        .ys-kpi:first-child { border-left: 0; }
        .ys-kpi:hover, .ys-kpi:focus-visible { background: #f8fafc; }
        .ys-kpi span { font-size: 13px; color: var(--ys-mute); }
        .ys-kpi b { font-size: 28px; font-weight: 700; line-height: 1.15; font-variant-numeric: tabular-nums; }
        .ys-kpi b small { font-size: 16px; font-weight: 500; color: var(--ys-mute); }
        .ys-kpi b.red { color: var(--ys-late); }
        .ys-kpi em { font-style: normal; font-size: 13px; color: #475569; }
        .ys-kpi u { text-decoration: none; font-size: 13px; font-weight: 600; color: var(--ys-copper); margin-top: 4px; }
        .ys-kpi:hover u { text-decoration: underline; }
        .ys-pane { background: #fff; border: 1px solid var(--ys-line); border-radius: 14px; padding: 16px 20px; box-shadow: var(--ys-lift); display: grid; gap: 10px; }
        .ys-pane > header { display: flex; flex-wrap: wrap; gap: 4px 20px; align-items: baseline; justify-content: space-between; }
        .ys-pane h2 { margin: 0; font-size: 17px; font-weight: 700; }
        .ys-pane h2 small { font-size: 13px; font-weight: 500; color: var(--ys-mute); margin-left: 8px; }
        .ys-key { display: flex; flex-wrap: wrap; gap: 4px 16px; font-size: 13px; color: #475569; }
        .ys-key i { display: inline-block; width: 14px; height: 4px; border-radius: 2px; margin-right: 6px; vertical-align: middle; }
        .ys-key i.plan { background: var(--ys-steel); } .ys-key i.done { background: var(--ys-done); }
        .ys-key i.made { background: repeating-linear-gradient(90deg, var(--ys-done) 0 4px, transparent 4px 7px); }
        .ys-key i.gap { height: 10px; background: rgba(185, 28, 28, .12); }
        .ys-svg { width: 100%; height: auto; display: block; overflow: visible; }
        .ys-svg text { font-family: inherit; }
        .ys-svg .ax { font-size: 13px; fill: var(--ys-mute); } .ys-svg .ax.now { fill: var(--ys-copper); font-weight: 700; }
        .ys-svg .lb { font-size: 13px; font-weight: 600; fill: var(--ys-ink); } .ys-svg .lb.g { fill: #15803d; }
        .ys-svg .hit { fill: transparent; cursor: pointer; } .ys-svg .hit:hover, .ys-svg .hit:focus-visible { fill: rgba(38, 42, 48, .05); outline: none; }
        .ys-svg .hit.none { cursor: default; } .ys-svg .hit.none:hover { fill: transparent; }
        .ys-teams { display: grid; grid-template-columns: repeat(auto-fill, minmax(19rem, 1fr)); gap: 12px; }
        .ys-team { display: grid; gap: 4px; text-align: left; border: 1px solid var(--ys-line); border-radius: 12px; background: #fff; padding: 12px 14px 6px; cursor: pointer; }
        .ys-team:hover, .ys-team:focus-visible { border-color: #94a3b8; }
        .ys-team.on { box-shadow: inset 0 0 0 2px var(--ys-steel); }
        .ys-team .th { display: flex; justify-content: space-between; gap: 8px; align-items: baseline; }
        .ys-team .th b { font-size: 15px; display: inline-flex; align-items: center; gap: 8px; }
        .ys-team .th b i { width: 10px; height: 10px; border-radius: 3px; display: inline-block; }
        .ys-team .th span { font-size: 13px; color: var(--ys-mute); white-space: nowrap; }
        .ys-team .tf { font-size: 13px; color: #475569; } .ys-team .tf b { color: var(--ys-ink); font-variant-numeric: tabular-nums; }
        .ys-team .tf em { font-style: normal; font-weight: 700; margin-left: 4px; }
        /* ยอดขาย: a month's sales by team, in the app's own parts (.card, .data-table, .field, DESIGN.md): the month picked,
           the side column (the month / year box, room for more, then its figures), the teams as bubbles and as shares, the table (a team opens its SOs). Text 13px at least; navy figures, electric blue for the line */
        /* ยอดขาย: the SO list is the page's middle; the cards stand beside it. Wide (>= 1700px): ตัวเลือก + figures on the left,
           the two charts on the right. A computer: every card in one column on the left, the list beside it. Narrow: one column
           - the choices and figures, the list, then the charts */
        .ys-sales { display: grid; gap: 16px; position: relative; align-items: start;
                    grid-template-columns: 20rem minmax(0, 1fr); grid-template-areas: "side list" "rail list"; grid-template-rows: auto 1fr; }
        .ys-sales > .ys-sside { grid-area: side; display: grid; gap: 16px; }
        .ys-sales > .ys-srail { grid-area: rail; display: grid; gap: 16px; align-content: start; }
        .ys-sales > .ys-stbl, .ys-sales > .ys-sempty { grid-area: list; }
        @media (min-width: 1700px) { .ys-sales { grid-template-columns: 16rem minmax(0, 1fr) 24rem; grid-template-areas: "side list rail"; grid-template-rows: auto; }
            .ys-sales > .ys-sside { position: sticky; top: 5rem; } }
        @media (max-width: 1024px) { .ys-sales { grid-template-columns: minmax(0, 1fr); grid-template-areas: "side" "list" "rail"; grid-template-rows: auto; }
            .ys-sales > .ys-srail { grid-template-columns: repeat(auto-fit, minmax(18rem, 1fr)); } }
        .ys-sfilter { display: grid; gap: 12px; }
        .ys-sfilter label { display: grid; gap: 4px; }
        .ys-sfilter p { margin: 0; font-size: 13px; color: #64748b; }
        .ys-sfig { display: grid; margin: 0; }
        .ys-sfig > div { padding: 14px 20px; display: grid; gap: 2px; border-top: 1px solid #f1f5f9; }
        .ys-sfig > div:first-child { border-top: 0; }
        @media (max-width: 760px) { .ys-sfig { grid-template-columns: repeat(2, minmax(0, 1fr)); } .ys-sfig > div:nth-child(2) { border-top: 0; } .ys-sfig > div:nth-child(even) { border-left: 1px solid #f1f5f9; } }
        .ys-sfig dt { font-size: 13px; color: #64748b; }
        .ys-sfig dd { margin: 0; font-size: 20px; font-weight: 600; color: #0B1F3A; font-variant-numeric: tabular-nums; line-height: 1.3; display: flex; align-items: center; gap: 6px; }
        .ys-sfig dd + dd { font-size: 13px; font-weight: 400; color: #475569; }
        .ys-trend { display: inline-flex; align-items: center; gap: 4px; font-variant-numeric: tabular-nums; }
        .ys-trend svg { width: 14px; height: 14px; flex: none; }
        .ys-trend.up { color: #15803d; } .ys-trend.down { color: #b91c1c; } .ys-trend.flat { color: #64748b; }
        .ys-sfig dd .ys-trend { padding: 2px 10px 2px 6px; border-radius: 2px; } .ys-sfig dd .ys-trend.up { background: #ecfdf3; } .ys-sfig dd .ys-trend.down { background: #fef2f2; }
        .ys-sfig > div:first-child dd:first-of-type { font-size: 24px; color: #1479D7; }
        /* the figures: the sidebar's navy (DESIGN.md: #0f2747 -> #0b1f3a) under a thin line of its busbar copper, so the month's
           numbers are the first thing the eye lands on; the text is tinted from the navy, the main figure a light electric blue */
        .ys-sfigcard { background: linear-gradient(165deg, #173864 0%, #0f2747 48%, #0b1f3a 100%); border-color: #0b1f3a;
                       box-shadow: inset 0 2px 0 #d9956a, 0 1px 2px rgba(11, 31, 58, .25); }
        .ys-sfigcard .ys-sfig > div { border-color: rgba(255, 255, 255, .09); }
        .ys-sfigcard .ys-sfig dt { color: #a9bdd6; }
        .ys-sfigcard .ys-sfig dd { color: #fff; }
        .ys-sfigcard .ys-sfig dd + dd { color: #c3d1e3; }
        .ys-sfigcard .ys-sfig > div:first-child dd:first-of-type { color: #7EB8FF; font-size: 26px; }
        .ys-sfigcard .ys-trend.up { color: #86efac; } .ys-sfigcard .ys-trend.down { color: #fca5a5; } .ys-sfigcard .ys-trend.flat { color: #a9bdd6; }
        .ys-sfigcard .ys-sfig dd .ys-trend.up { background: rgba(74, 222, 128, .14); } .ys-sfigcard .ys-sfig dd .ys-trend.down { background: rgba(248, 113, 113, .16); }
        @media (max-width: 760px) { .ys-sfigcard .ys-sfig > div:nth-child(even) { border-left-color: rgba(255, 255, 255, .09); } }
        .ys-tdot { display: inline-block; width: 10px; height: 10px; border-radius: 2px; margin-right: 8px; vertical-align: baseline; }
        /* motion: one short entrance when the month or the team changes - bubbles grow from their centre one after another,
           the ring sweeps round, the total counts up; a row opening slides its SOs down. Nothing moves on a resize, nothing
           at all with reduced motion */
        @keyframes ys-pop { from { transform: scale(0); opacity: 0; } to { transform: none; opacity: 1; } }
        @keyframes ys-sweep { from { transform: rotate(-120deg) scale(.7); opacity: 0; } to { transform: none; opacity: 1; } }
        @keyframes ys-drop { from { opacity: 0; transform: translateY(-6px); } to { opacity: 1; transform: none; } }
        @keyframes ys-grow { from { transform: scaleX(0); } to { transform: none; } }
        .ys-grow { transform-origin: left center; animation: ys-grow .6s cubic-bezier(.16, 1, .3, 1) both; animation-delay: var(--d, 0ms); }
        .ys-sbars { list-style: none; margin: 0; padding: 0; display: grid; gap: 14px; }
        .ys-sbars li { display: grid; gap: 4px; }
        .ys-sbars .t { display: grid; grid-template-columns: 10px minmax(0, 1fr) auto; gap: 8px; align-items: center; font-size: 14px; }
        .ys-sbars .t i { width: 10px; height: 10px; border-radius: 2px; } .ys-sbars .t span { color: #0B1F3A; font-weight: 500; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ys-sbars .t b { font-weight: 600; color: #0B1F3A; font-variant-numeric: tabular-nums; }
        .ys-sbars .bar { height: 10px; border-radius: 2px; background: color-mix(in srgb, var(--c, #94a3b8) 14%, #fff); overflow: hidden; }   /* each team's own colour, faint, as its track */
        .ys-sbars .fill { height: 100%; border-radius: 2px; }
        .ys-sbars .f { font-size: 13px; color: #64748b; font-variant-numeric: tabular-nums; }
        .ys-pop { transform-box: fill-box; transform-origin: center; animation: ys-pop .55s cubic-bezier(.2, .9, .3, 1.25) both; animation-delay: var(--d, 0ms); }
        .ys-ring { animation: ys-sweep .7s cubic-bezier(.16, 1, .3, 1) both; }
        .ys-stable tr.sos .ys-solist { animation: ys-drop .25s cubic-bezier(.16, 1, .3, 1) both; }
        .ys-still .ys-pop, .ys-still .ys-ring, .ys-still .ys-grow { animation: none !important; }
        @media (prefers-reduced-motion: reduce) { .ys-pop, .ys-ring, .ys-grow, .ys-stable tr.sos .ys-solist, .ys-stbl > .card-body > .ys-solist { animation: none !important; } }
        .ys-svg .ys-mid { font-size: 13px; fill: #64748b; } .ys-svg .ys-midv { font-size: 18px; font-weight: 600; fill: #0B1F3A; }
        .ys-sfig dd .ys-trend svg { width: 20px; height: 20px; }
        .ys-sales [data-plot], .ys-chart [data-plot] { min-width: 0; }
        .ys-sales .ys-svg .ax { font-size: 13px; fill: #64748b; }
        .ys-sales .ys-svg .lb { font-size: 13px; font-weight: 600; fill: #0B1F3A; }
        .ys-stable { container-type: inline-size; margin: -20px; }
        @container (max-width: 560px) { .ys-stable .c-prev { display: none; } }
        .ys-stable tbody tr.row { cursor: pointer; }
        .ys-stable tbody tr.row:focus-visible { outline: 2px solid #1479D7; outline-offset: -2px; }
        .ys-stable td:first-child { font-weight: 500; color: #0B1F3A; }
        .ys-stable .sw { display: inline-block; width: 10px; height: 10px; border-radius: 2px; margin-right: 8px; vertical-align: baseline; }
        .ys-stable .ys-chev { display: inline-block; width: 14px; height: 14px; margin-left: 6px; color: #94a3b8; transition: transform .2s; vertical-align: -2px; }
        .ys-stable tr.row[aria-expanded=true] .ys-chev { transform: rotate(90deg); }
        .ys-stable tfoot td { font-weight: 600; color: #0B1F3A; border-top: 1px solid #e2e8f0; padding: 0.625rem 0.75rem; font-variant-numeric: tabular-nums; }
        .ys-stable tr.sos > td { background: #f8fafc; padding: 4px 12px 8px 36px; }
        .ys-sales .ys-solist td.no { font-weight: 400; color: #64748b; }
        .ys-solist { container-type: inline-size; margin: 0 -20px -20px; }
        .ys-solist .data-table { table-layout: fixed; width: 100%; }
        .ys-solist tbody tr { cursor: pointer; }
        .ys-solist th.no { width: 3.5rem; } .ys-solist .no { color: #64748b; }
        .ys-solist th.c-so { width: 7.5rem; } .ys-solist th.c-type { width: 8rem; } .ys-solist th.c-cab { width: 6.5rem; white-space: normal; }
        .ys-solist th.c-st { width: 9rem; } .ys-solist th.c-day { width: 5.5rem; } .ys-solist th.c-val { width: 8rem; }
        .ys-solist td { overflow: hidden; text-overflow: ellipsis; }
        .ys-solist .nm span:not(.badge) { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: #0B1F3A; }
        .ys-solist .nm small { display: block; font-size: 13px; color: #64748b; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ys-solist .ys-nst { display: none; font-style: normal; margin-top: 4px; }
        .ys-solist .c-type { white-space: nowrap; } .ys-solist .c-day, .ys-solist .num { white-space: nowrap; } .ys-none { color: #94a3b8; }
        @container (max-width: 1000px) { .ys-solist .c-type, .ys-solist .c-day { display: none; } }
        @container (max-width: 760px) { .ys-solist .c-st { display: none; } .ys-solist .ys-nst { display: block; } .ys-solist th.no { width: 2.5rem; } .ys-solist th.c-so { width: 6.5rem; } }
        /* a phone: each SO a small block - SO and its sales, the name and status, the cabinets */
        @container (max-width: 480px) {
            .ys-solist thead { display: none; } .ys-solist table, .ys-solist tbody { display: block; }
            .ys-solist tbody tr { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 2px 12px; padding: 10px 16px; border-top: 1px solid #f1f5f9; }
            .ys-solist tbody tr:first-child { border-top: 0; }
            .ys-solist tbody td { display: block; padding: 0; border: 0; }
            .ys-solist td.no, .ys-solist td.c-type, .ys-solist td.c-day, .ys-solist td.c-st { display: none; }
            .ys-solist td.nm { grid-column: 1 / -1; } .ys-solist td.c-cab { grid-column: 1 / -1; text-align: left; color: #64748b; } }
        .ys-sso { font: inherit; font-weight: 600; color: #1479D7; background: none; border: 0; padding: 0; text-align: left; cursor: pointer; white-space: nowrap; }
        .ys-sso:hover { text-decoration: underline; text-underline-offset: 3px; } .ys-sso:focus-visible { outline: 2px solid #1479D7; outline-offset: 2px; border-radius: 2px; }
        .ys-stable tr.sos > td { background: #f8fafc; padding: 12px 16px 16px; } .ys-stable tr.sos .ys-solist { margin: 0; background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; }
        .ys-stable tr.sos:hover { background: none; }
        .ys-slegend { list-style: none; margin: 12px 0 0; padding: 0; display: grid; gap: 6px; }
        .ys-slegend li { display: grid; grid-template-columns: 10px minmax(0, 1fr) auto 4.5rem; gap: 8px; align-items: center; font-size: 13px; color: #334155; }
        .ys-slegend i { width: 10px; height: 10px; border-radius: 2px; } .ys-slegend span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ys-slegend b { font-weight: 600; color: #0B1F3A; font-variant-numeric: tabular-nums; } .ys-slegend em { font-style: normal; color: #64748b; text-align: right; font-variant-numeric: tabular-nums; }
        .ys-scount { margin: 0 0 8px; font-size: 13px; font-weight: 600; color: #0B1F3A; }
        .ys[aria-busy=true] > :not(.ys-bar) { opacity: .45; pointer-events: none; transition: opacity .15s; }
        .ys-snote { margin: 12px 0 0; font-size: 13px; color: #64748b; }
    </style>

    <div class="ys" id="ys">
        <div class="ys-bar">
            <div class="ys-pick">
                <a class="ys-sq" data-year-step="-1" href="{{ route('test.year-summary', ['year' => $data['year'] - 1]) }}" aria-label="ปีก่อน"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg></a>
                <span class="ys-yl" id="ys-yl" aria-live="polite">ปี {{ $data['year'] + 543 }}</span>
                <a class="ys-sq" data-year-step="1" href="{{ route('test.year-summary', ['year' => $data['year'] + 1]) }}" aria-label="ปีถัดไป"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg></a>
            </div>
            <div class="ys-tools">
            {{-- on the server trial: ยอดขาย (first, the page opens on it) and การ์ดรายเดือน; ภาพรวม / ตาราง / ปฏิทิน stay in the code, unshown --}}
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

    <script>
    (() => {
        let DATA = @js($data);   // one year's data; another year replaces it in place (loadYear)
        let TODAY = DATA.today, YEAR = DATA.year;
        const MON = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
        const MONL = ['มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];
        const ICON = {
            done: '<svg fill="none" stroke="currentColor" stroke-width="3.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12.5l4.5 4.5L19 7.5"/></svg>',
            late: '<svg fill="none" stroke="currentColor" stroke-width="3.4" viewBox="0 0 24 24"><path stroke-linecap="round" d="M12 6v8M12 18.5h.01"/></svg>',
            behind: '<svg fill="none" stroke="currentColor" stroke-width="3.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v11M7 12.5l5 5 5-5"/></svg>',
            ok: '',
        };
        const STATUS = [['ok', 'ตามแผน'], ['behind', 'ช้ากว่าแผน'], ['late', 'เลยวันส่ง'], ['done', 'ผลิตครบ']];
        const WORD = Object.fromEntries(STATUS);
        const TONE = { done: 'var(--ys-done)', ok: 'var(--ys-ok)', behind: 'var(--ys-behind)', late: 'var(--ys-late)' };
        const NO_TEAM = 'ไม่มีทีม';
        const CAP = 8;
        const $ = (id) => document.getElementById(id);
        const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
        const lamp = (k) => `<span class="ys-lamp ${k}" aria-hidden="true">${ICON[k]}</span>`;
        const fmt = (iso) => iso ? (+iso.slice(8, 10)) + ' ' + MON[+iso.slice(5, 7) - 1] : '–';
        // baht before VAT: "16.15 ล้าน" from a million up, "453,680" below
        const baht = (v) => v >= 1e6 ? (v / 1e6).toFixed(2) + ' ล้าน' : Math.round(v).toLocaleString('en-US');
        const sumV = (l) => l.reduce((a, r) => a + (r.value || 0), 0);
        const madeV = (l) => l.reduce((a, r) => a + (r.value || 0) * r.progress / 100, 0);
        const avgPct = (l) => l.length ? Math.round(l.reduce((a, r) => a + r.progress, 0) / l.length) : 0;
        const cabsOf = (l) => l.reduce((a, r) => a + r.cabinetsDone, 0) + '/' + l.reduce((a, r) => a + r.cabinets, 0) + ' ตู้';   // "27/78 ตู้" finished of all
        const pct1 = (a, b) => b ? (a / b * 100).toFixed(1) + '%' : '';

        const rowsOf = (d) => d.rows.map((r) => ({ ...r, team: r.team || NO_TEAM }));
        let rows = rowsOf(DATA);
        const state = { team: '', status: null, open: null, full: {}, show: DATA.money ? 'money' : 'pct', view: DATA.money && new URLSearchParams(location.search).get('view') !== 'cards' ? 'sales' : 'cards', salesMonth: 0, salesOpen: null, modal: null, mStatus: null, detail: null, zoom: null };
        const nowMonthOf = () => +TODAY.slice(0, 4) === YEAR ? +TODAY.slice(5, 7) : null;
        let nowMonth = nowMonthOf();
        const isPast = (m) => YEAR < +TODAY.slice(0, 4) || (nowMonth !== null && m < nowMonth);
        const shown = () => rows.filter((r) => !state.team || r.team === state.team);
        const monthUrl = (m) => {   // สรุปงานรายโครงการ reads a month from its days: the first to the last (this month: to today)
            const key = YEAR + '-' + String(m).padStart(2, '0');
            const last = key + '-' + String(new Date(YEAR, m, 0).getDate()).padStart(2, '0');
            const from = key + '-01' > TODAY ? TODAY : key + '-01';
            return DATA.monthUrl + '?from=' + from + '&to=' + (last > TODAY ? TODAY : last);
        };
        const splitBar = (l) => {
            const all = sumV(l) || (state.show === 'money' ? 0 : l.length);
            if (!all) return '<div class="ys-split"></div>';
            const part = (k) => state.show === 'money' ? sumV(l.filter((r) => r.key === k)) : l.filter((r) => r.key === k).length;
            const label = STATUS.map(([k, w]) => w + ' ' + (state.show === 'money' ? baht(part(k)) : part(k))).join(', ');
            return `<div class="ys-split" role="img" aria-label="${label}">`
                + ['done', 'ok', 'behind', 'late'].map((k) => part(k) ? `<i style="width:${part(k) / all * 100}%;background:${TONE[k]}"></i>` : '').join('') + '</div>';
        };

        function drawMoney(list) {
            const money = state.show === 'money';
            $('ys-sum').hidden = !money;
            $('ys-money').hidden = !money || ['table', 'chart', 'sales'].includes(state.view);   // ภาพรวม has its own figures
            if (!money) return;
            const all = sumV(list), late = list.filter((r) => r.key === 'late'), done = list.filter((r) => r.key === 'done');
            const billed = sumV(list.filter((r) => r.rounds && r.billed === r.rounds)), margin = list.reduce((a, r) => a + (r.margin || 0), 0);
            const fig = (k, v, sub, icon) => `<div><span class="ys-k">${icon || ''}${k}</span><span class="ys-v">${v ? baht(v) : '–'} <small>บาท</small></span><span class="ys-s">${sub}</span></div>`;
            $('ys-money').innerHTML = fig('มูลค่างานครบกำหนดในปี', all, 'Margin ' + (margin ? baht(margin) + ' · ' + pct1(margin, all) : '–'))
                + fig('ผลิตไปแล้ว (ตาม % ผลิต)', madeV(list), (all ? Math.round(madeV(list) / all * 100) + '% ของมูลค่า · ' : '') + 'ตู้เสร็จ ' + cabsOf(list))
                + fig('ผลิตครบ', sumV(done), done.length + ' โครงการ · แจ้งเปิดบิลครบทุกรอบ ' + baht(billed), lamp('done'))
                + fig('เลยวันส่ง ยังผลิตไม่ครบ', sumV(late), late.length + ' โครงการ', lamp('late'));
            const none = list.filter((r) => r.value === null).length;
            $('ys-money-note').textContent = 'มูลค่าทั้งหมดเป็นก่อน VAT' + (none ? ` · ${none} โครงการยังไม่ได้กรอกมูลค่างาน` : '');
        }

        function drawChips(list) {
            const money = state.show === 'money';
            const count = (k) => list.filter((r) => r.key === k);
            $('ys-chips').innerHTML = `<span class="ys-lead">โครงการทั้งปี <b>${list.length}</b></span>`
                + `<button type="button" class="ys-chip" data-s="" aria-pressed="${state.status === null}">ทั้งหมด</button>`
                + STATUS.map(([k, w]) => { const l = count(k);
                    return `<button type="button" class="ys-chip" data-s="${k}" aria-pressed="${state.status === k}" ${l.length ? '' : 'disabled'}>${lamp(k)}${w} <b>${l.length}</b>${money && sumV(l) ? ' <span class="ys-cm">· ' + baht(sumV(l)) + '</span>' : ''}</button>`; }).join('');
        }

        function drawCards(list) {
            const money = state.show === 'money';
            const pick = state.status ? list.filter((r) => r.key === state.status) : list;
            $('ys-cards').innerHTML = MONL.map((name, i) => {
                const m = i + 1, l = pick.filter((r) => r.month === m), now = m === nowMonth;
                if (!l.length) return `<div class="ys-mc none"><div class="ys-t"><b>${name}</b></div><div class="ys-big">ไม่มีโครงการครบกำหนด</div></div>`;
                const v = sumV(l), done = l.filter((r) => r.key === 'done'), late = l.filter((r) => r.key === 'late'), behind = l.filter((r) => r.key === 'behind');
                const cab = l.reduce((a, r) => a + r.cabinets, 0), cabDone = l.reduce((a, r) => a + r.cabinetsDone, 0), mg = l.reduce((a, r) => a + (r.margin || 0), 0);
                const dl = money
                    ? `<dt>ผลิตไปแล้ว</dt><dd>${v ? Math.round(madeV(l) / v * 100) + '% · ' : ''}${cabsOf(l)}</dd>
                       <dt>ผลิตครบ ${done.length} โครงการ</dt><dd>${sumV(done) ? baht(sumV(done)) : '–'}</dd>
                       <dt>เลยวันส่ง ${late.length} โครงการ</dt><dd class="${late.length ? 'ys-lt' : ''}">${sumV(late) ? baht(sumV(late)) : '–'}</dd>
                       <dt>Margin</dt><dd>${v && mg ? pct1(mg, v) : '–'}</dd>`
                    : `<dt>ผลิตครบ</dt><dd>${done.length} โครงการ</dd><dt>ช้ากว่าแผน</dt><dd>${behind.length} โครงการ</dd>
                       <dt>เลยวันส่ง</dt><dd class="${late.length ? 'ys-lt' : ''}">${late.length} โครงการ</dd><dt>ตู้เสร็จ</dt><dd>${cabDone}/${cab}</dd>`;
                return `<button type="button" class="ys-mc ${now ? 'now' : ''}" data-card="${m}" aria-label="${name} ${l.length} โครงการ ดูรายละเอียด">
                    <span class="ys-t"><b>${name}</b><span>${l.length} โครงการ${now ? ' · เดือนนี้' : ''}</span></span>
                    <span class="ys-big">${money ? (v ? baht(v) : '–') + ' <small>บาท</small>' : avgPct(l) + '% <small>ผลิตเฉลี่ย</small>'}</span>
                    <dl>${dl}</dl><span class="ys-go">ดูรายละเอียด</span></button>`;
            }).join('');
        }

        function drawTable(list) {
            const money = state.show === 'money';
            const pick = state.status ? list.filter((r) => r.key === state.status) : list;
            const cells = (l) => {
                const v = sumV(l), done = l.filter((r) => r.key === 'done'), late = l.filter((r) => r.key === 'late');
                const cab = l.reduce((a, r) => a + r.cabinets, 0), cabDone = l.reduce((a, r) => a + r.cabinetsDone, 0);
                const billed = sumV(l.filter((r) => r.rounds && r.billed === r.rounds)), mg = l.reduce((a, r) => a + (r.margin || 0), 0);
                const base = `<td>${l.length}<small>ผลิตครบ ${done.length}</small></td><td>${cabDone}/${cab}</td><td class="${late.length ? 'ys-lt' : ''}">${late.length || '–'}</td>`;
                if (!money) return base + `<td>${l.length ? avgPct(l) + '%' : '–'}</td><td>${splitBar(l)}</td>`;
                return base + `<td><b>${v ? baht(v) : '–'}</b></td>`
                    + `<td>${v ? baht(madeV(l)) + '<small>' + Math.round(madeV(l) / v * 100) + '%</small>' : '–'}</td>`
                    + `<td>${sumV(done) ? baht(sumV(done)) : '–'}</td><td>${billed ? baht(billed) : '–'}</td>`
                    + `<td class="${sumV(late) ? 'ys-lt' : ''}">${sumV(late) ? baht(sumV(late)) : '–'}</td>`
                    + `<td>${mg ? baht(mg) + '<small>' + pct1(mg, v) + '</small>' : '–'}</td><td>${splitBar(l)}</td>`;
            };
            const cols = money ? 11 : 6;
            const head = '<tr><th>เดือนที่ครบกำหนด</th><th>โครงการ</th><th>ตู้เสร็จ</th><th>เลยวันส่ง<br>(โครงการ)</th>'
                + (money ? '<th>มูลค่างาน</th><th>ผลิตไปแล้ว</th><th>ผลิตครบ</th><th>เปิดบิลครบ</th><th>เลยวันส่ง<br>(บาท)</th><th>Margin</th>' : '<th>% ผลิตเฉลี่ย</th>')
                + '<th>แบ่งตามสถานะ</th></tr>';
            const body = MONL.map((name, i) => {
                const m = i + 1, l = pick.filter((r) => r.month === m);
                if (!l.length) return `<tr class="none"><td>${name}</td><td colspan="${cols - 1}" style="text-align:left">ไม่มีโครงการครบกำหนด</td></tr>`;
                return `<tr class="${m === nowMonth ? 'now' : ''}" data-month="${m}" tabindex="0"><td><b>${name}</b>${m === nowMonth ? '<small>เดือนนี้</small>' : ''}</td>${cells(l)}</tr>`;
            }).join('');
            $('ys-tbl').innerHTML = `<table><thead>${head}</thead><tbody>${body}</tbody><tfoot><tr><td>ทั้งปี ${YEAR + 543}</td>${cells(pick)}</tr></tfoot></table>`;
        }

        function drawCalendar(list) {
            const money = state.show === 'money', filtered = state.status !== null;
            $('ys-year').innerHTML = MONL.map((name, i) => {
                const m = i + 1, l = list.filter((r) => r.month === m);
                const tally = STATUS.map(([k]) => [k, l.filter((r) => r.key === k).length]).filter(([, n]) => n)
                    .map(([k, n]) => `<span title="${WORD[k]} ${n}">${lamp(k)}${n}<span class="ys-sr">${WORD[k]}</span></span>`).join('');
                const ordered = filtered ? [...l.filter((r) => r.key === state.status), ...l.filter((r) => r.key !== state.status)] : l;
                const all = state.full[m] || ordered.length <= CAP + 1;
                const items = (all ? ordered : ordered.slice(0, CAP)).map((r) => {
                    const open = state.open === r.id;
                    return `<li><button type="button" class="ys-row ${r.key} ${!filtered || r.key === state.status ? 'hit' : ''}" data-id="${r.id}" aria-expanded="${open}" title="${esc(r.name)}">
                        <span class="ys-d">${r.day}</span>${lamp(r.key)}<span class="ys-nm">${esc(r.name)}</span>
                        <span class="ys-pc">${money ? (r.value !== null ? baht(r.value) : '–') : (r.key === 'late' ? 'เลย ' + r.lateDays + ' วัน' : r.progress + '%')}</span>
                        <span class="ys-sr">${WORD[r.key]}</span></button>
                        ${open ? `<div class="ys-det"><span><b>${esc(r.so)}</b>${r.job ? ' · ' + esc(r.job) : ''} · ${esc(r.team)}</span>
                            ${r.customer ? `<span>${esc(r.customer)}</span>` : ''}
                            <span>เริ่ม ${fmt(r.start)} · ส่ง ${fmt(r.due)}${r.delivered ? ' · ส่งถึงจริง ' + fmt(r.delivered) : ''}</span>
                            <span>ผลิต ${r.progress}%${r.cabinets ? ' · ตู้เสร็จ ' + r.cabinetsDone + '/' + r.cabinets : ''}</span>
                            ${money ? `<span>มูลค่า ${r.value !== null ? baht(r.value) + ' · รวม VAT ' + baht(r.value * 1.07) : 'ยังไม่ได้กรอก'}${r.margin ? ' · Margin ' + pct1(r.margin, r.value) : ''}</span>` : ''}
                            <a href="${r.url}">เปิดโครงการ</a></div>` : ''}</li>`;
                }).join('');
                const more = ordered.length - (all ? ordered.length : CAP);
                return `<section class="ys-mo ${m === nowMonth ? 'now' : ''} ${isPast(m) ? 'past' : ''} ${filtered ? 'ys-dim' : ''}" aria-labelledby="ys-m${m}">
                    <header class="ys-mh"><h3 id="ys-m${m}">${name}<small>${l.length ? l.length + ' โครงการ' : ''}${m === nowMonth ? ' · เดือนนี้' : ''}</small></h3>
                        ${money && sumV(l) ? `<span class="ys-mv">${baht(sumV(l))}</span>` : ''}</header>
                    ${l.length ? (money ? splitBar(l) : '') + `<div class="ys-tally">${tally}</div><ul>${items}</ul>`
                        + (more > 0 ? `<button type="button" class="ys-more" data-more="${m}">อีก ${more} โครงการ</button>` : (state.full[m] && ordered.length > CAP + 1 ? `<button type="button" class="ys-more" data-less="${m}">ย่อ</button>` : ''))
                        : '<p class="ys-empty">ไม่มีโครงการครบกำหนด</p>'}
                </section>`;
            }).join('');
        }

        const STEP_ICON = [
            '<path d="M4 8l8-4 8 4v8l-8 4-8-4V8z"/><path d="M4 8l8 4 8-4M12 12v8"/>',
            '<path d="M7 3h10v18l-2.5-1.5L12 21l-2.5-1.5L7 21V3z"/><path d="M10 8h4M10 12h4"/>',
            '<path d="M2 7h11v9H2zM13 10h4l3 3v3h-7"/><circle cx="6" cy="17.5" r="1.8"/><circle cx="16.5" cy="17.5" r="1.8"/>',
            '<path d="M12 21s-6-5.5-6-10a6 6 0 1112 0c0 4.5-6 10-6 10z"/><path d="M9.5 11l2 2 3.5-3.5"/>',
        ].map((d) => `<svg fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">${d}</svg>`);
        const pill = (k, late) => `<span class="ys-pill ${k}">${lamp(k)}${WORD[k]}${late ? ' ' + late + ' วัน' : ''}</span>`;
        const when = (at) => at ? fmt(at.slice(0, 10)) + ' ' + (+at.slice(0, 4) + 543) + (at.length > 10 ? ' · ' + at.slice(11, 16) + ' น.' : '') : '';   // "9 พ.ย. 2569 · 14:20 น."
        const details = {};   // project id => its detail (fetched once a visit)

        // one project, from its plan to the last delivery round
        function drawDetail() {
            const r = rows.find((x) => x.id === state.detail), d = details[state.detail];
            $('ys-dtitle').innerHTML = `${esc(r ? r.name : '')}<small>${esc(r ? r.so : '')}</small>`;
            $('ys-popen').href = r ? r.url : '#';
            if (!d) { $('ys-dbody').innerHTML = '<p class="ys-wait">กำลังโหลด…</p>'; return; }
            if (d.error) { $('ys-dbody').innerHTML = '<p class="ys-wait">โหลดรายละเอียดไม่ได้ ลองปิดแล้วเปิดใหม่</p>'; return; }
            const money = state.show === 'money';
            const left = d.due ? Math.round((Date.parse(d.due) - Date.parse(TODAY)) / 864e5) : null;
            const kv = [
                ['สถานะ', pill(d.key, d.lateDays)],
                ['วันส่ง', (d.due ? fmt(d.due) + ' ' + (+d.due.slice(0, 4) + 543) : '–') + (left !== null && left >= 0 && d.key !== 'done' ? ` <small>อีก ${left} วัน</small>` : '') + (d.duePending ? '<span class="ys-tag flag">ขอเลื่อนวันส่งอยู่</span>' : '')],
                ['ลูกค้า', esc(d.customer || '–')],
                ['ประเภทงาน', esc(d.job || '')],
                ['PM', esc(d.pm || '')],
                ['ทีม', esc(d.team || '')],
                ['มูลค่า (ก่อน VAT)', money && d.value !== null ? baht(d.value) + ` <small>รวม VAT ${baht(d.value * 1.07)}</small>` : ''],
                ['Margin', money && d.margin ? pct1(d.margin, d.value) + ` <small>${baht(d.margin)}</small>` : ''],
            ].filter(([, v]) => v);
            const facts = `<dl class="ys-kv">${kv.map(([k, v]) => `<div><dt>${k}</dt><dd>${v}</dd></div>`).join('')}</dl>`;
            const prog = `<div class="ys-prog"><div class="ys-pt"><span>ผลิตแล้ว <b>${d.progress}%</b></span><span>${d.plan !== null && d.key !== 'done' ? 'ตามแผนวันนี้ควรได้ ' + d.plan + '%' : ''}</span></div>
                <div class="ys-pbar ${d.key === 'done' ? 'done' : ''}"><i style="width:${d.progress}%"></i>${d.plan !== null && d.key !== 'done' ? `<span class="ys-plan" style="left:${d.plan}%" title="แผน ${d.plan}%"></span>` : ''}</div></div>`;
            const cabs = `<section><h3>ตู้ <small>${d.cabinets.filter((c) => c.done).length}/${d.cabinets.length} เสร็จ</small></h3>${d.cabinets.length ? `<ul class="ys-cablist">${d.cabinets.map((c) =>
                `<li><button type="button" data-cab="${c.id}" aria-label="ตู้ ${esc(c.name)} ${c.progress}% ดูงานย่อย"><span>${esc(c.name)}${c.mo ? ' <span class="ys-sub">' + esc(c.mo) + '</span>' : ''}</span><span class="ys-pbar ${c.done ? 'done' : ''}" aria-hidden="true"><i style="width:${c.progress}%"></i></span><b>${c.progress}%</b>${CHEV}</button></li>`).join('')}</ul>` :'<span class="ys-sub">ยังไม่มีตู้</span>'}</section>`;
            const photos = d.photos.length ? `<section><h3>รูปจากหน้างาน <small>${d.photos.length} รูปล่าสุด จากคอมเมนต์และการส่งถึง</small></h3><div class="ys-photos">${d.photos.map((f) =>
                `<a href="${esc(f.url)}" target="_blank" rel="noopener"><img src="${esc(f.url)}" alt="${esc(f.name)}" loading="lazy" data-gone><span>${f.at ? fmt(f.at) : ''}</span></a>`).join('')}</div></section>` : '';
            const STEPS = ['ห่อตู้', 'แจ้งเปิดบิล', 'ออกจากโรงงาน', 'ส่งถึง'];
            const rounds = d.rounds.map((x) => {
                const at = [x.packed, when(x.billedAt) + (x.billedBy ? ' · ' + esc(x.billedBy) : ''), when(x.departedAt), when(x.deliveredAt)];
                const rowsOf = [['ตู้', x.cabinets.map(esc).join(', ')], ['ไปกับ', esc(x.transport || '')], ['คนไป', esc(x.people)],
                    ['สถานที่', x.site ? esc(x.site) + (x.mapUrl ? ` · <a class="ys-link" href="${esc(x.mapUrl)}" target="_blank" rel="noopener">แผนที่</a>` : '') : ''],
                    ['ผู้รับของ', esc(x.receiver || '')], ['เลขใบส่งของ', esc(x.docNo || '')], ['เลข IV', esc(x.invoiceNo || '')],
                    ['ไม่รับงาน', esc(x.rejected || '')], ['หมายเหตุ', esc(x.note || '')]].filter(([, v]) => v);
                const issue = x.issue ? `<dt>ปัญหาที่หน้างาน</dt><dd class="ys-issue">${esc(x.issue)}</dd>` : '';
                const files = x.files.length ? `<div class="ys-files">${x.files.map((f) => `<a href="${esc(f.url)}" target="_blank" rel="noopener">${f.kind === 'image' ? `<img src="${esc(f.url)}" alt="">` : esc(f.ext || 'ไฟล์')} ${esc(f.name)}</a>`).join('')}</div>` : '';
                return `<article class="ys-round ${x.late ? 'late' : ''}">
                    <div class="ys-rh"><b>รอบ ${x.round}</b><span class="ys-dot"><i style="background:${esc(x.color)}"></i>${esc(x.state)}</span><span>${esc(x.when)}</span>${x.late ? '<span class="ys-tag hot">เลยวันนัดส่ง</span>' : ''}</div>
                    <ol class="ys-steps">${STEPS.map((t, i) => `<li class="${x.step > i ? 'on' : ''}"><span class="ys-si">${STEP_ICON[i]}</span><b>${t}</b>${at[i] || (x.step > i ? '<span class="ys-sub">ไม่ได้บันทึก</span>' : '')}</li>`).join('')}</ol>
                    <dl class="ys-rd">${rowsOf.map(([k, v]) => `<dt>${k}</dt><dd>${v}</dd>`).join('')}${issue}</dl>${files}</article>`;
            }).join('');
            const deliv = `<section><h3>การจัดส่ง <small>${d.rounds.length ? d.rounds.filter((x) => x.step >= 4).length + '/' + d.rounds.length + ' รอบส่งถึงแล้ว' : ''}</small></h3>${rounds || '<span class="ys-sub">ยังไม่ได้ส่งเรื่องจัดส่ง</span>'}</section>`;
            $('ys-dbody').innerHTML = `<div class="ys-pd">${facts}${prog}${cabs}${deliv}${photos}</div>`;
        }
        // one level further in: a cabinet down to its subtasks
        const CHEV = '<svg class="ys-chev" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>';
        const cabData = {};   // cabinet id => its tasks and subtasks (fetched once a visit)
        const subRow = (s, where) => `<li><div><b>${esc(s.name)}</b><span class="ys-sub">${[where, s.dept || 'ยังไม่ระบุแผนก', s.owner].filter(Boolean).map(esc).join(' · ')}</span></div>
            <div class="ys-se"><span class="ys-st ${s.key}">${esc(s.state)}</span><span class="ys-sub">${s.doneAt ? 'เสร็จ ' + fmt(s.doneAt)
                : s.due ? 'กำหนด ' + fmt(s.due) + (s.lateDays ? ` · <b class="ys-lt">เลย ${s.lateDays} วัน</b>` : '') : 'ไม่มีกำหนด'}</span></div></li>`;
        function drawZoom() {
            const z = state.zoom, d = details[state.detail];
            const base = d.cabinets.find((x) => x.id === z.id), c = cabData[z.id];
            $('ys-dtitle').innerHTML = `ตู้ ${esc(base ? base.name : '')}<small>${esc(base && base.mo ? base.mo : '')}</small>`;
            if (!c) { $('ys-dbody').innerHTML = '<p class="ys-wait">กำลังโหลด…</p>'; return; }
            if (c.error) { $('ys-dbody').innerHTML = '<p class="ys-wait">โหลดงานของตู้นี้ไม่ได้ ลองกดกลับแล้วเปิดใหม่</p>'; return; }
            const prog = `<div class="ys-prog"><div class="ys-pt"><span>ผลิตแล้ว <b>${c.progress}%</b></span><span>งานย่อยเสร็จ ${c.count.done}/${c.count.all}${c.count.late ? ` · <b class="ys-lt">เลยกำหนด ${c.count.late}</b>` : ''}</span></div>
                <div class="ys-pbar ${c.done ? 'done' : ''}"><i style="width:${c.progress}%"></i></div></div>`;
            const tasks = c.tasks.map((t) => `<article class="ys-task"><div class="ys-th"><b>${esc(t.name)}</b><span class="ys-pbar ${t.progress >= 100 ? 'done' : ''}" aria-hidden="true"><i style="width:${t.progress}%"></i></span><b>${t.progress}%</b></div>
                ${t.subtasks.length ? `<ul class="ys-subs">${t.subtasks.map((s) => subRow(s)).join('')}</ul>` : '<span class="ys-sub">ไม่มีงานย่อย</span>'}</article>`).join('');
            $('ys-dbody').innerHTML = `<div class="ys-pd">${prog}<section><h3>งาน <small>${c.tasks.length} งาน</small></h3>${tasks || '<span class="ys-sub">ยังไม่มีงาน</span>'}</section></div>`;
        }
        async function openCab(id) {
            state.zoom = { kind: 'cab', id }; drawModal(); $('ys-mback').focus();
            if (cabData[id] && !cabData[id].error) return;
            try {
                const res = await fetch(DATA.cabinetUrl.replace('__ID__', id), { headers: { Accept: 'application/json' } });
                cabData[id] = res.ok ? await res.json() : { error: true };
            } catch (e) { cabData[id] = { error: true }; }
            if (state.zoom && state.zoom.id === id) drawModal();
        }

        async function openDetail(id) {
            state.detail = id; state.zoom = null; drawModal(); $('ys-mback').focus();
            if (details[id] && !details[id].error) return;
            try {
                const res = await fetch(DATA.detailUrl.replace('__ID__', id), { headers: { Accept: 'application/json' } });
                details[id] = res.ok ? await res.json() : { error: true };
            } catch (e) { details[id] = { error: true }; }
            if (state.detail === id) drawModal();
        }

        function drawModal() {
            if (state.modal === null) { $('ys-modal').hidden = true; return; }
            const inDetail = state.detail !== null;
            $('ys-mback').hidden = !inDetail; $('ys-mprev').hidden = inDetail; $('ys-mnext').hidden = inDetail;
            $('ys-mopen').hidden = inDetail; $('ys-popen').hidden = !inDetail;
            $('ys-mback-text').textContent = state.zoom ? 'กลับโครงการ' : state.fromSales ? 'กลับยอดขาย' : 'กลับ ' + MONL[state.modal - 1];
            $('ys-modal').hidden = false;
            if (inDetail) { state.zoom ? drawZoom() : drawDetail(); $('ys-dbody').scrollTop = 0; return; }
            const money = state.show === 'money', m = state.modal, all = shown().filter((r) => r.month === m);
            const l = state.mStatus ? all.filter((r) => r.key === state.mStatus) : all;
            const months = [...new Set(shown().map((r) => r.month))];
            $('ys-mprev').disabled = !months.some((x) => x < m);
            $('ys-mnext').disabled = !months.some((x) => x > m);
            $('ys-mopen').href = monthUrl(m);
            $('ys-dtitle').innerHTML = `${MONL[m - 1]} ${YEAR + 543}<small>${all.length} โครงการครบกำหนด</small>`;
            const v = sumV(all), done = all.filter((r) => r.key === 'done'), late = all.filter((r) => r.key === 'late');
            const cab = all.reduce((a, r) => a + r.cabinets, 0), cabDone = all.reduce((a, r) => a + r.cabinetsDone, 0), mg = all.reduce((a, r) => a + (r.margin || 0), 0);
            const billed = sumV(all.filter((r) => r.rounds && r.billed === r.rounds));
            const fig = (k, val, sub, icon) => `<div><span class="ys-k">${icon || ''}${k}</span><span class="ys-v">${val}</span><span class="ys-s">${sub || ''}</span></div>`;
            const figs = money
                ? fig('มูลค่างาน', v ? baht(v) : '–', 'Margin ' + (mg ? baht(mg) + ' · ' + pct1(mg, v) : '–'))
                  + fig('ผลิตไปแล้ว', v ? baht(madeV(all)) : '–', (v ? Math.round(madeV(all) / v * 100) + '% ของมูลค่า · ' : '') + 'ตู้เสร็จ ' + cabsOf(all))
                  + fig('ผลิตครบ', sumV(done) ? baht(sumV(done)) : '–', done.length + ' โครงการ', lamp('done'))
                  + fig('เปิดบิลครบ', billed ? baht(billed) : '–', 'ครบทุกรอบส่ง')
                  + fig('เลยวันส่ง', sumV(late) ? baht(sumV(late)) : '–', late.length + ' โครงการ', lamp('late'))
                : fig('ผลิตเฉลี่ย', avgPct(all) + '%') + fig('ตู้เสร็จ', cabDone + '/' + cab)
                  + fig('ผลิตครบ', done.length, 'โครงการ', lamp('done')) + fig('ช้ากว่าแผน', all.filter((r) => r.key === 'behind').length, 'โครงการ', lamp('behind'))
                  + fig('เลยวันส่ง', late.length, 'โครงการ', lamp('late'));
            const chips = `<div class="ys-dchips" role="group" aria-label="กรองตามสถานะ"><button type="button" class="ys-chip" data-ms="" aria-pressed="${state.mStatus === null}">ทั้งหมด <b>${all.length}</b></button>`
                + STATUS.map(([k, w]) => { const n = all.filter((r) => r.key === k).length;
                    return `<button type="button" class="ys-chip" data-ms="${k}" aria-pressed="${state.mStatus === k}" ${n ? '' : 'disabled'}>${lamp(k)}${w} <b>${n}</b></button>`; }).join('') + '</div>';
            const cards = l.length ? `<div class="ys-pcards">${l.map((r) => `<button type="button" class="ys-pcard ${r.key} ${r.photo ? 'has-pic' : ''}" data-pid="${r.id}" aria-label="${esc(r.name)} ดูรายละเอียดถึงการจัดส่ง">
                ${r.photo ? `<span class="ys-pic"><img src="${esc(r.photo)}" alt="" loading="lazy" data-pic></span>` : ''}
                <span class="ys-r1">${pill(r.key, r.lateDays)}<span class="ys-sub">ส่ง ${fmt(r.due)}</span></span>
                <span class="ys-pname">${esc(r.name)}</span>
                <span class="ys-one" title="${esc(r.customer)}">${esc(r.so)}${r.customer ? ' · ' + esc(r.customer) : ''}</span>
                <span class="ys-r3"><span class="ys-pbar ${r.key === 'done' ? 'done' : ''}" aria-hidden="true"><i style="width:${r.progress}%"></i></span><b>${r.progress}%</b><span class="ys-sub">ตู้ ${r.cabinetsDone}/${r.cabinets}</span></span>
                <span class="ys-r4"><span>${r.rounds ? 'ส่งถึงแล้ว ' + r.deliveredRounds + '/' + r.rounds + ' รอบ' : 'ยังไม่มีรอบส่ง'}</span><b>${money && r.value !== null ? baht(r.value) : esc(r.team)}</b></span>
            </button>`).join('')}</div>` : '<p class="ys-wait">ไม่มีโครงการในสถานะนี้</p>';
            $('ys-dbody').innerHTML = `<div class="ys-figs">${figs}</div>${chips}${cards}`;
            $('ys-modal').hidden = false;
        }

        // กราฟ: how much (projects, or baht with มูลค่า) by status - the month it is due, the team, the kind of work
        const ORDER = ['done', 'ok', 'behind', 'late'];   // foot to top / left to right
        const short = (v) => state.show !== 'money' ? String(Math.round(v)) : v >= 1e6 ? (+(v / 1e6).toFixed(v >= 1e7 ? 0 : 1)) + ' ล.' : v >= 1e3 ? Math.round(v / 1e3) + ' K' : String(Math.round(v));
        const tips = {};

        const facts = (l) => ({ n: l.length, done: l.filter((r) => r.key === 'done').length, late: l.filter((r) => r.key === 'late').length,
            cab: l.reduce((a, r) => a + r.cabinets, 0), cabDone: l.reduce((a, r) => a + r.cabinetsDone, 0),
            rounds: l.reduce((a, r) => a + r.rounds, 0), got: l.reduce((a, r) => a + r.deliveredRounds, 0), value: sumV(l), made: madeV(l) });

        // ภาพรวม (for the CEO). The measure: baht with มูลค่า, else projects. แผน = what falls due, added up month by month;
        // ผลิตครบ = of that, the projects finished (counted in the month they fall due - the day they finished is not kept);
        // ผลิตแล้วตาม % = each project's measure times its % ผลิต
        // charts are drawn at the width their box really has (1 unit = 1px), so their text stays 13px whatever the card's
        // width; a box is <div data-plot="key">, plots[key](width) draws it; again when the window changes size
        const plots = {};
        const clamp = (v, a, b) => Math.min(b, Math.max(a, v));
        function fillPlots(root, still = false) {
            $(root).classList.toggle('ys-still', still);
            $(root).querySelectorAll('[data-plot]').forEach((el) => { const f = plots[el.dataset.plot]; if (f) el.innerHTML = f(Math.max(260, Math.floor(el.clientWidth))); });
        }
        // a figure counts up to its value (data-count) once, quickly; reduced motion: it is just there
        function countUp(root) {
            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            $(root).querySelectorAll('[data-count]').forEach((el) => { const to = +el.dataset.count, t0 = performance.now(), dur = 700;
                const step = (now) => { const k = Math.min(1, (now - t0) / dur), e = 1 - Math.pow(2, -10 * k);
                    el.textContent = full(to * (k === 1 ? 1 : e)); if (k < 1) requestAnimationFrame(step); };
                requestAnimationFrame(step); });
        }
        let resizing = null;
        window.addEventListener('resize', () => { clearTimeout(resizing); resizing = setTimeout(() => {
            if (state.view === 'chart') fillPlots('ys-chart', true); if (state.view === 'sales') fillPlots('ys-sales', true); }, 150); });
        const TEAM_PAL = ['#1479D7', '#C8692E', '#0F9D8A', '#6A4CE2', '#D9467A'];   // electric blue, the sidebar's busbar copper, teal, violet, rose: validated as neighbours (CVD and normal vision); always beside the team's name   // by the team's name, never its rank
        const teamColorOf = () => { const names = [...new Set([...rows.map((r) => r.team), ...(DATA.sales || []).map((r) => r.team).filter(Boolean)])].filter((t) => t !== NO_TEAM).sort((a, b) => a.localeCompare(b, 'th'));
            const c = Object.fromEntries(names.map((t, i) => [t, TEAM_PAL[i] || '#94a3b8'])); c[NO_TEAM] = '#64748b'; return c; };
        let teamColor = teamColorOf();
        const uptoOf = () => YEAR < +TODAY.slice(0, 4) ? 12 : YEAR > +TODAY.slice(0, 4) ? 0 : nowMonth;
        let upto = uptoOf();
        const big = (v) => state.show === 'money' ? baht(v) : String(Math.round(v));
        const niceTop = (v) => { if (v <= 0) return 1; const st = Math.pow(10, Math.floor(Math.log10(v))); return [1, 1.2, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10].find((k) => k * st >= v) * st; };
        function cumOf(l) {
            const val = (r) => state.show === 'money' ? (r.value || 0) : 1;
            let p = 0, d = 0, m = 0;
            return MON.map((_, i) => { const x = l.filter((r) => r.month === i + 1);
                p += x.reduce((a, r) => a + val(r), 0); d += x.filter((r) => r.key === 'done').reduce((a, r) => a + val(r), 0); m += x.reduce((a, r) => a + val(r) * r.progress / 100, 0);
                return { p, d, m, n: x.length }; });
        }
        // plan against done, cumulative; a month's column opens its projects
        function planChart(l, { w = 960, h = 300, small = false, id = 'all', name = 'ทั้งบริษัท' } = {}) {
            const pl = small ? 50 : 70, pr = small ? 12 : 24, pt = small ? 12 : 22, pb = small ? 24 : 34, iw = w - pl - pr, ih = h - pt - pb;
            const c = cumOf(l), top = niceTop(c[11].p), x = (i) => pl + iw * (i + 0.5) / 12, y = (v) => pt + ih - v / top * ih;
            const path = (k, n = 12) => c.slice(0, n).map((o, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)},${y(o[k]).toFixed(1)}`).join('');
            const gap = upto ? `M${x(0)},${y(c[0].p)}` + c.slice(0, upto).map((o, i) => `L${x(i)},${y(o.p)}`).join('')
                + c.slice(0, upto).map((o, i) => [i, o.d]).reverse().map(([i, v]) => `L${x(i)},${y(v)}`).join('') + 'Z' : '';
            const ticks = small ? [0, .5, 1] : [0, .25, .5, .75, 1], last = c[upto - 1];
            const hits = c.map((o, i) => { const k = id + '-' + (i + 1);
                tips[k] = `<b>${esc(name)} · ${MONL[i]}</b><span><em>ครบกำหนดเดือนนี้</em>${o.n} โครงการ</span><span><em>ครบกำหนดสะสม</em>${big(o.p)}</span>`
                    + (i < upto ? `<span><em>ผลิตครบสะสม</em>${big(o.d)} · ${o.p ? Math.round(o.d / o.p * 100) : 0}%</span><span><em>ผลิตแล้วตาม %</em>${big(o.m)}</span>` : '')
                    + (o.n ? '<span><em>กดเพื่อดูรายการโครงการ</em></span>' : '');
                return `<rect class="hit ${o.n ? '' : 'none'}" x="${x(i) - iw / 24}" y="${pt}" width="${iw / 12}" height="${ih}" rx="6" data-tip="${k}" ${o.n ? `data-month-open="${i + 1}" data-team-of="${id === 'all' ? '' : esc(name)}" tabindex="0" role="button" aria-label="${esc(name)} ${MONL[i]} ${o.n} โครงการ"` : ''}/>`; }).join('');
            return `<svg viewBox="0 0 ${w} ${h}" class="ys-svg" role="img" aria-label="${esc(name)}: ครบกำหนดสะสม ${big(c[11].p)}${last ? ', ผลิตครบสะสมถึงตอนนี้ ' + big(last.d) : ''}">
                ${ticks.map((t) => `<line x1="${pl}" x2="${w - pr}" y1="${y(t * top)}" y2="${y(t * top)}" stroke="#eef2f6"/><text x="${pl - 8}" y="${y(t * top) + 4}" text-anchor="end" class="ax">${short(t * top)}</text>`).join('')}
                ${MON.map((m, i) => small && (i % 3 !== 2) && i + 1 !== nowMonth ? '' : `<text x="${x(i)}" y="${h - (small ? 6 : 10)}" text-anchor="middle" class="ax ${i + 1 === nowMonth ? 'now' : ''}">${m}</text>`).join('')}
                ${upto && upto < 12 ? `<line x1="${x(upto - 1)}" x2="${x(upto - 1)}" y1="${pt}" y2="${pt + ih}" stroke="#1479D7" stroke-dasharray="3 4"/>` : ''}
                <path d="${gap}" fill="#b91c1c" opacity=".09"/>
                <path d="${path('p')}" fill="none" stroke="#0B1F3A" stroke-width="2"/>
                ${upto ? `<path d="${path('m', upto)}" fill="none" stroke="#16a34a" stroke-width="1.5" stroke-dasharray="5 4"/><path d="${path('d', upto)}" fill="none" stroke="#16a34a" stroke-width="2.5"/>` : ''}
                ${small ? '' : c.map((o, i) => `<circle cx="${x(i)}" cy="${y(o.p)}" r="4" fill="#0B1F3A" stroke="#fff" stroke-width="2"/>`).join('')
                    + c.slice(0, upto).map((o, i) => `<circle cx="${x(i)}" cy="${y(o.d)}" r="4" fill="#16a34a" stroke="#fff" stroke-width="2"/>`).join('')
                    + `<text x="${x(11)}" y="${y(c[11].p) - 12}" text-anchor="end" class="lb">ครบกำหนดทั้งปี ${big(c[11].p)}</text>`
                    + (last ? `<text x="${x(upto - 1) + 10}" y="${y(last.d) + 18}" class="lb g">ผลิตครบ ${big(last.d)}</text>` : '')}
                ${hits}</svg>`;
        }

        function drawChart(list) {
            Object.keys(tips).forEach((k) => delete tips[k]);
            const money = state.show === 'money', f = facts(list), late = list.filter((r) => r.key === 'late');
            const kpi = (go, k, v, foot, link, cls = '') => `<button type="button" class="ys-kpi" data-go="${go}"><span>${k}</span><b class="${cls}">${v}</b><em>${foot}</em><u>${link}</u></button>`;
            const kpis = `<div class="ys-kpis">`
                + kpi('', money ? 'มูลค่างานครบกำหนดปีนี้' : 'งานครบกำหนดปีนี้', money ? baht(f.value) : f.n + ' <small>โครงการ</small>', money ? f.n + ' โครงการ · ก่อน VAT' : 'ผลิตเฉลี่ย ' + avgPct(list) + '%', 'ดูรายการ')
                + kpi('', 'ผลิตไปแล้ว', money ? baht(f.made) : avgPct(list) + '%', money ? (f.value ? Math.round(f.made / f.value * 100) : 0) + '% ของมูลค่า' : 'เฉลี่ยทุกโครงการ', 'ดูรายการ')
                + kpi('done', 'ผลิตครบ', `${f.done}<small> / ${f.n}</small>`, money ? baht(sumV(list.filter((r) => r.key === 'done'))) : 'โครงการ', 'ดูโครงการที่ครบ')
                + kpi('late', 'เลยวันส่ง ยังผลิตไม่ครบ', String(late.length), money ? baht(sumV(late)) : 'โครงการ', 'ดูโครงการที่เลย', late.length ? 'red' : '') + '</div>';
            const key = '<div class="ys-key"><span><i class="plan"></i>ครบกำหนดสะสม (แผน)</span><span><i class="done"></i>ผลิตครบสะสม</span><span><i class="made"></i>ผลิตแล้วตาม %</span><span><i class="gap"></i>ส่วนที่ตามหลัง</span></div>';
            Object.keys(plots).forEach((k) => delete plots[k]);
            plots.main = (w) => planChart(list, { w, h: Math.round(clamp(w * .3, 240, 340)), name: state.team || 'ทั้งบริษัท' });
            const main = `<section class="ys-pane"><header><h2>แผน vs ทำได้ ปี ${YEAR + 543}<small>${state.team ? esc(state.team) : 'ทั้งบริษัท'} · ${money ? 'มูลค่า' : 'จำนวนโครงการ'} สะสมรายเดือน · กดเดือนเพื่อดูโครงการ</small></h2>${key}</header><div data-plot="main"></div></section>`;
            const teams = [...new Set(rows.map((r) => r.team))].sort((a, b) => a === NO_TEAM ? 1 : b === NO_TEAM ? -1 : a.localeCompare(b, 'th'))
                .map((t) => [t, rows.filter((r) => r.team === t)]).filter(([, l]) => l.length);
            teams.forEach(([t, l], i) => { plots['t' + i] = (w) => planChart(l, { w, h: Math.round(clamp(w * .45, 170, 230)), small: true, id: 't' + i, name: t }); });
            const cards = teams.map(([t, l], i) => { const c = cumOf(l), last = c[upto - 1] || { p: 0, d: 0 }, pc = last.p ? Math.round(last.d / last.p * 100) : 0;
                return `<div class="ys-team ${state.team === t ? 'on' : ''}" data-team="${esc(t)}" role="button" tabindex="0" aria-pressed="${state.team === t}">
                    <div class="th"><b><i style="background:${teamColor[t]}"></i>${esc(t)}</b><span>${l.length} โครงการ${DATA.money && sumV(l) ? ' · ' + baht(sumV(l)) : ''}</span></div>
                    <div class="tf">ผลิตครบ <b>${big(last.d)}</b> จากที่ครบกำหนดถึงตอนนี้ <b>${big(last.p)}</b><em style="color:${pc >= 80 ? '#15803d' : pc >= 50 ? '#9a5b06' : 'var(--ys-late)'}">${pc}%</em></div>
                    <div data-plot="t${i}"></div></div>`; }).join('');
            const teamPane = `<section class="ys-pane"><header><h2>แยกทีม<small>แต่ละกราฟใช้สเกลของทีมนั้น · กดการ์ดเพื่อดูทั้งหน้าเฉพาะทีม${state.team ? ' (กดอีกครั้งเพื่อดูทุกทีม)' : ''}</small></h2>${key}</header><div class="ys-teams">${cards}</div></section>`;
            $('ys-chart').innerHTML = kpis + main + teamPane + '<div class="ys-tip" id="ys-tip" hidden role="tooltip"></div>';
            fillPlots('ys-chart');
        }

        // ยอดขาย (data.finance): the projects opened (SO) in a month, by team. No target is kept, so the month is set against
        // the month before and the year so far
        const salesOf = (d) => (d.sales || []).map((r) => ({ ...r, team: r.team || 'ไม่ระบุทีม', month: +r.day.slice(5, 7), y: +r.day.slice(0, 4) }));
        let SALES = salesOf(DATA);
        const full = (v) => (v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const salesColorOf = () => ({ ...teamColor, 'ไม่ระบุทีม': teamColor[NO_TEAM] });   // the same colour as on the other tabs
        let salesColor = salesColorOf();
        const inMonth = (y, m) => SALES.filter((r) => r.y === y && r.month === m);
        const ARROW = {
            up: '<svg fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 19V5M6 11l6-6 6 6"/></svg>',
            down: '<svg fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M6 13l6 6 6-6"/></svg>',
        };
        const trend = (v, pv) => { if (!pv) return '<span class="ys-trend flat">–</span>';
            const d = (v - pv) / pv * 100, up = d >= 0;
            return `<span class="ys-trend ${up ? 'up' : 'down'}">${up ? ARROW.up : ARROW.down}${up ? '+' : ''}${d.toFixed(1)}%<span class="ys-sr">${up ? 'เพิ่มขึ้น' : 'ลดลง'}</span></span>`; };
        const sCard = (title, sub, body, cls = '') => `<section class="card ${cls}"><header class="card-header"><div><h2 class="card-title">${title}</h2>${sub ? `<p class="card-subtitle">${sub}</p>` : ''}</div></header><div class="card-body">${body}</div></section>`;
        const bahtShort = (v) => v >= 1e6 ? (+(v / 1e6).toFixed(v >= 1e7 ? 0 : 1)) + ' ล.' : v >= 1e3 ? Math.round(v / 1e3) + ' K' : String(Math.round(v));   // ยอดขาย is always baht
        let lastSalesKey = null;
        const salesTeams = () => { const names = [...new Set([...rows.map((r) => r.team), ...SALES.map((r) => r.team === 'ไม่ระบุทีม' ? NO_TEAM : r.team)])];
            return names.sort((a, b) => a === NO_TEAM ? 1 : b === NO_TEAM ? -1 : a.localeCompare(b, 'th')); };
        function drawSales() {
            if (!state.salesMonth) {
                const thisYear = YEAR === +TODAY.slice(0, 4);
                const withData = [...new Set(SALES.filter((r) => r.y === YEAR).map((r) => r.month))];
                const upTo = withData.filter((x) => !thisYear || x <= nowMonth);   // the latest month with SOs (this year: up to now)
                state.salesMonth = upTo.length ? Math.max(...upTo) : (thisYear ? nowMonth : 12);
            }
            const ofTeam = (x) => state.team ? x.filter((r) => r.team === (state.team === NO_TEAM ? 'ไม่ระบุทีม' : state.team)) : x;   // the page's ทีม filter
            const m = state.salesMonth, l = ofTeam(inMonth(YEAR, m)), prev = ofTeam(m === 1 ? inMonth(YEAR - 1, 12) : inMonth(YEAR, m - 1));
            const total = sumV(l), before = sumV(prev), ytd = sumV(ofTeam(SALES.filter((r) => r.y === YEAR && r.month <= m)));
            const prevName = MON[(m + 10) % 12];
            const filter = `<section class="card"><header class="card-header"><h2 class="card-title">ตัวเลือก</h2></header><div class="card-body ys-sfilter">
                <label><span class="field-label">เดือน</span><select class="field" id="ys-smonth">${MONL.map((n, i) => `<option value="${i + 1}" ${i + 1 === m ? 'selected' : ''}>${n}</option>`).join('')}</select></label>
                <label><span class="field-label">ปี</span><select class="field" id="ys-syear">${DATA.years.map((y) => `<option value="${y}" ${y === YEAR ? 'selected' : ''}>${y + 543}</option>`).join('')}</select></label>
                <label><span class="field-label">ทีม</span><select class="field" id="ys-steam"><option value="">ทุกทีม</option>${salesTeams().map((t) => `<option value="${esc(t)}" ${t === state.team ? 'selected' : ''}>${esc(t)}</option>`).join('')}</select></label>
                <p>นับตามวันที่เปิด SO · บาท ก่อน VAT</p></div></section>`;
            const noValue = l.filter((r) => r.value === null).length;
            const figs = `<section class="card ys-sfigcard" aria-label="ยอดขาย${MONL[m - 1]}"><dl class="ys-sfig">
                <div><dt>ยอดขายรวม ${MONL[m - 1]}</dt><dd data-count="${total}">${full(total)}</dd><dd>${l.length} SO${noValue ? ` · ${noValue} SO ยังไม่กรอกมูลค่า` : ''}</dd></div>
                <div><dt>เทียบ ${prevName}</dt><dd>${trend(total, before)}</dd><dd>${prevName} ${full(before)}</dd></div>
                <div><dt>ยอดขายสะสม ${YEAR + 543}</dt><dd data-count="${ytd}">${full(ytd)}</dd><dd>ม.ค. ถึง ${MON[m - 1]}</dd></div></dl></section>`;
            const side = `<aside class="ys-sside">${filter}${figs}</aside>`;
            if (!l.length) {
                $('ys-sales').innerHTML = side + `<div class="card ys-sempty"><div class="card-body"><p class="ys-wait">ไม่มี SO ที่เปิดใน${MONL[m - 1]} ${YEAR + 543}${state.team ? 'ของ' + esc(state.team) : ''} เลือกเดือนอื่นจากช่องด้านข้าง</p></div></div>`;
                return;
            }
            const teams = Object.entries(l.reduce((a, r) => { (a[r.team] ||= []).push(r); return a; }, {}))
                .map(([t, x]) => ({ t, x, v: sumV(x), n: x.length, pv: sumV(prev.filter((r) => r.team === t)) })).sort((a, b) => b.v - a.v);

            // teams as bars, most sales first: the bar = its sales against the top team; its SOs and share beside it
            Object.keys(plots).forEach((k) => delete plots[k]);
            const PLOT_H = 290;
            const vTop = Math.max(...teams.map((t) => t.v)) || 1;
            const bars = `<ul class="ys-sbars" aria-label="ยอดขายรายทีม">${teams.map((t, i) => `<li style="--c:${salesColor[t.t]}" title="${esc(t.t)} · ${full(t.v)} บาท · ${t.n} SO">
                <div class="t"><i style="background:${salesColor[t.t]}"></i><span>${esc(t.t)}</span><b>${full(t.v)}</b></div>
                <div class="bar"><div class="fill ys-grow" style="width:${Math.max(t.v / vTop * 100, t.v ? 1.5 : 0).toFixed(1)}%;background:${salesColor[t.t]};--d:${i * 80}ms"></div></div>
                <div class="f">${t.n} SO · ${total ? (t.v / total * 100).toFixed(1) : '0.0'}% ของยอดรวม</div></li>`).join('')}</ul>`;

            // shares
            plots.pie = (w) => { const narrow = w < 440, R = narrow ? Math.round(clamp(w / 2 - 40, 60, 96)) : Math.round(clamp(Math.min(w / 2 - 130, PLOT_H / 2 - 34), 60, 115)),
                h = narrow ? 2 * R + 16 : PLOT_H, r0 = Math.round(R * .6), cx = w / 2, cy = h / 2; let a0 = -Math.PI / 2;
            const slices = teams.map((t) => { const share = total ? t.v / total : 1 / teams.length, a1 = a0 + share * 2 * Math.PI, mid = (a0 + a1) / 2;
                const big = a1 - a0 > Math.PI ? 1 : 0, p = (a) => `${(cx + R * Math.cos(a)).toFixed(2)},${(cy + R * Math.sin(a)).toFixed(2)}`;
                const q = (a) => `${(cx + r0 * Math.cos(a)).toFixed(2)},${(cy + r0 * Math.sin(a)).toFixed(2)}`;
                const out = { t, share, mid, d: `M${p(a0)} A${R},${R} 0 ${big} 1 ${p(a1)} L${q(a1)} A${r0},${r0} 0 ${big} 0 ${q(a0)} Z` }; a0 = a1; return out; });
            const place = (list, side) => { let lastY = -99; return list.sort((a, b) => Math.sin(a.mid) - Math.sin(b.mid)).map((x) => {
                let y = cy + (R + 14) * Math.sin(x.mid); y = Math.min(h - 22, Math.max(y, lastY + 34, 16)); lastY = y; const lx = side > 0 ? cx + R + 30 : cx - R - 30;
                return `<path d="M${cx + R * Math.cos(x.mid)},${cy + R * Math.sin(x.mid)} L${cx + (R + 12) * Math.cos(x.mid)},${y} L${lx},${y}" fill="none" stroke="#cbd5e1"/>
                    <text x="${lx + side * 6}" y="${y - 2}" text-anchor="${side > 0 ? 'start' : 'end'}" class="lb">${esc(x.t.t)}</text><text x="${lx + side * 6}" y="${y + 15}" text-anchor="${side > 0 ? 'start' : 'end'}" class="ax">${(x.share * 100).toFixed(1)}%</text>`; }).join(''); };
            return `<svg viewBox="0 0 ${w} ${h}" class="ys-svg" role="img" aria-label="สัดส่วนยอดขาย: ${slices.map((x) => `${x.t.t} ${(x.share * 100).toFixed(1)}%`).join(', ')}">
                <g class="ys-ring" style="transform-origin:${cx}px ${cy}px">${teams.length === 1 ? `<circle cx="${cx}" cy="${cy}" r="${(R + r0) / 2}" fill="none" stroke="${salesColor[teams[0].t]}" stroke-width="${R - r0}"/>`
                    : slices.map((x) => `<path d="${x.d}" fill="${salesColor[x.t.t]}" stroke="#fff" stroke-width="2"><title>${esc(x.t.t)} ${(x.share * 100).toFixed(1)}% · ${full(x.t.v)} บาท</title></path>`).join('')}</g>
                <text x="${cx}" y="${cy - 4}" text-anchor="middle" class="ys-midv">${baht(total)}</text><text x="${cx}" y="${cy + 16}" text-anchor="middle" class="ys-mid">ยอดรวม</text>
                ${narrow ? '' : place(slices.filter((x) => Math.cos(x.mid) >= 0), 1) + place(slices.filter((x) => Math.cos(x.mid) < 0), -1)}</svg>`
                + (narrow ? `<ul class="ys-slegend">${slices.map((x) => `<li><i style="background:${salesColor[x.t.t]}"></i><span>${esc(x.t.t)}</span><b>${(x.share * 100).toFixed(1)}%</b><em>${bahtShort(x.t.v)}</em></li>`).join('')}</ul>` : ''); };

            // one team chosen: its SOs with their details straight away; every team: the table, a team opens its SOs
            const STATUS_BADGE = { planning: 'bg-indigo-100 text-indigo-700', in_progress: 'bg-blue-100 text-blue-700', on_hold: 'bg-amber-100 text-amber-700',
                completed: 'bg-emerald-100 text-emerald-700' };   // the colours the status-badge component gives a project's status elsewhere
            const soList = (x) => `<p class="ys-scount">ทั้งหมด ${x.length} รายการ · ตู้เสร็จ ${x.reduce((a, r) => a + (r.cabinetsDone || 0), 0)}/${x.reduce((a, r) => a + (r.cabinets || 0), 0)} ตู้</p><div class="ys-solist"><table class="data-table"><thead><tr><th class="num no">ลำดับ</th><th class="c-so">SO</th><th>โครงการ / ลูกค้า</th><th class="c-type">ประเภทงาน</th><th class="num c-cab">ตู้ เสร็จ/ทั้งหมด</th><th class="c-st">สถานะ</th><th class="c-day">วันที่เปิด</th><th class="num c-val">ยอดขาย</th></tr></thead><tbody>
                ${x.slice().sort((a, b) => (b.value || 0) - (a.value || 0)).map((r, i) => `<tr data-spid="${r.id}"><td class="num no">${i + 1}</td><td class="c-so"><button type="button" class="ys-sso" data-spid="${r.id}" title="ดูรายละเอียดโครงการ">${esc(r.so)}</button></td>
                    <td class="nm"><span title="${esc(r.name)}">${esc(r.name)}</span>${r.customer ? `<small>${esc(r.customer)}</small>` : ''}<em class="ys-nst"><span class="badge badge-status ${STATUS_BADGE[r.status] || 'bg-slate-100 text-slate-600'}">${esc(r.statusName || '–')}</span></em></td>
                    <td class="c-type">${r.type ? esc(r.type) : '–'}</td><td class="num c-cab" title="ผลิตเสร็จ ${r.cabinetsDone || 0} จาก ${r.cabinets} ตู้">${r.cabinets ? `${r.cabinetsDone || 0}/${r.cabinets} ตู้` : '<span class="ys-none">–</span>'}</td><td class="c-st"><span class="badge badge-status ${STATUS_BADGE[r.status] || 'bg-slate-100 text-slate-600'}">${esc(r.statusName || '–')}</span></td>
                    <td class="c-day">${fmt(r.day)}</td><td class="num c-val">${r.value !== null ? full(r.value) : '<span class="ys-none">ยังไม่กรอก</span>'}</td></tr>`).join('')}</tbody></table></div>`;

            // the table; a team opens its SOs
            const chev = '<svg class="ys-chev" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>';
            const table = `<div class="ys-stable"><table class="data-table"><thead><tr><th>ทีม</th><th class="num">ยอดขาย</th><th class="num">SO</th><th class="num">สัดส่วน</th><th class="num c-prev">${prevName}</th><th class="num">เทียบ ${prevName}</th></tr></thead><tbody>
                ${teams.map((t) => { const open = state.salesOpen === t.t;
                    return `<tr class="row" tabindex="0" data-steam="${esc(t.t)}" aria-expanded="${open}"><td><span class="sw" style="background:${salesColor[t.t]}"></span>${esc(t.t)}${chev}</td><td class="num">${full(t.v)}</td><td class="num">${t.n}</td><td class="num">${total ? (t.v / total * 100).toFixed(1) : '0.0'}%</td><td class="num c-prev">${t.pv ? full(t.pv) : '–'}</td><td class="num">${trend(t.v, t.pv)}</td></tr>`
                        + (open ? `<tr class="sos"><td colspan="6">${soList(t.x)}</td></tr>` : ''); }).join('')}
                </tbody><tfoot><tr><td>รวม</td><td class="num">${full(total)}</td><td class="num">${l.length}</td><td class="num">100%</td><td class="num c-prev">${before ? full(before) : '–'}</td><td class="num">${trend(total, before)}</td></tr></tfoot></table></div>`;

            $('ys-sales').innerHTML = side
                + `<div class="ys-srail">${sCard('สัดส่วนยอดขายรายทีม', `${MONL[m - 1]} ${YEAR + 543}`, '<div data-plot="pie"></div>', 'ys-spie')}
                    ${sCard('ยอดขายรายทีม', 'เรียงจากยอดขายมากไปน้อย', bars, 'ys-sbub')}</div>`
                + (state.team ? sCard(`<i class="ys-tdot" style="background:${salesColor[state.team] || '#64748b'}"></i>รายการทั้งหมด ${esc(state.team)}`, `${MONL[m - 1]} ${YEAR + 543} · กดเลข SO เพื่อดูรายละเอียดโครงการ`, soList(l), 'ys-stbl')
                    : sCard('ยอดขายแยกทีม', 'กดที่ทีมเพื่อดูรายการ SO · กดเลข SO เพื่อดูรายละเอียดโครงการ', table, 'ys-stbl'));
            // the entrance plays when the month, the year or the team changes - not when a team row opens or closes
            const key = `${YEAR}|${m}|${state.team}`, fresh = key !== lastSalesKey; lastSalesKey = key;
            fillPlots('ys-sales', !fresh); if (fresh) countUp('ys-sales');
        }

        function draw() {
            const list = shown();
            document.querySelectorAll('#ys [data-view]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.view === state.view)));
            document.querySelectorAll('#ys [data-show]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.show === state.show)));
            $('ys-cards').hidden = state.view !== 'cards';
            $('ys-tbl').hidden = state.view !== 'table';
            $('ys-year').hidden = state.view !== 'cal';
            $('ys-chart').hidden = state.view !== 'chart';
            $('ys-sales').hidden = state.view !== 'sales';
            $('ys-chips').hidden = state.view === 'chart' || state.view === 'sales';
            // the filter bar stays on every tab; on ยอดขาย the ทีม filter applies, % ผลิต | มูลค่า has nothing to switch (always baht)
            document.querySelectorAll('#ys-show [data-show]').forEach((b) => { b.disabled = state.view === 'sales'; b.title = state.view === 'sales' ? 'แท็บยอดขายแสดงเป็นมูลค่าเสมอ' : ''; });
            drawMoney(list);
            if (state.view === 'sales') $('ys-sum').hidden = true;
            drawChips(list);
            if (state.view === 'cards') drawCards(list);
            if (state.view === 'table') drawTable(list);
            if (state.view === 'cal') drawCalendar(list);
            if (state.view === 'chart') drawChart(list);   // the whole year, whatever status is picked elsewhere
            if (state.view === 'sales') drawSales();
            drawModal();
        }

        let back = null;
        const openModal = (m) => { back = document.activeElement; state.fromSales = false; state.modal = m; state.mStatus = null; state.detail = null; state.zoom = null; drawModal(); $('ys-mclose').focus(); };
        const openFromSales = (id, m) => { back = document.activeElement; state.fromSales = true; state.modal = m; state.mStatus = null; openDetail(id); };
        const backToMonth = () => { if (state.fromSales) { closeModal(); return; } const id = state.detail; state.detail = null; drawModal(); document.querySelector(`#ys-dbody [data-pid="${id}"]`)?.focus(); };
        const backToProject = () => { const z = state.zoom; state.zoom = null; drawModal();
            document.querySelector(`#ys-dbody [data-cab="${z.id}"]`)?.focus(); };
        const goBack = () => state.zoom ? backToProject() : backToMonth();
        const closeModal = () => { state.fromSales = false; state.modal = null; state.detail = null; state.zoom = null; drawModal(); if (back && back.isConnected) back.focus(); };
        const stepModal = (d) => {
            const months = [...new Set(shown().map((r) => r.month))].sort((a, b) => a - b);
            const next = d > 0 ? months.find((x) => x > state.modal) : months.reverse().find((x) => x < state.modal);
            if (next) { state.modal = next; state.mStatus = null; drawModal(); }
        };

        const fillTeams = () => { const teams = [...new Set(rows.map((r) => r.team))].sort((a, b) => a.localeCompare(b, 'th'));
            if (state.team && !teams.includes(state.team) && SALES.some((r) => (r.team === 'ไม่ระบุทีม' ? NO_TEAM : r.team) === state.team)) teams.push(state.team);
            if (state.team && !teams.includes(state.team)) state.team = '';   // that team has nothing this year
            $('ys-team').innerHTML = '<option value="">ทุกทีม</option>' + teams.map((t) => `<option>${esc(t)}</option>`).join(''); $('ys-team').value = state.team; };
        fillTeams();

        // another year, in place: its data comes as JSON, the page redraws on the same tab with the same team; the address
        // follows (?year=, ?view=) so a reload or a shared link lands on the same view
        let loading = 0;
        async function loadYear(y) {
            if (y === YEAR || y < 2000 || y > 2100) return;
            const ticket = ++loading; $('ys').setAttribute('aria-busy', 'true');
            const url = location.pathname + '?year=' + y + (state.view === 'cards' && DATA.money ? '&view=cards' : '');
            try {
                const res = await fetch(url, { headers: { Accept: 'application/json' } });
                if (!res.ok) throw new Error(res.status);
                const d = await res.json(); if (ticket !== loading) return;
                DATA = d; TODAY = d.today; YEAR = d.year; rows = rowsOf(d); nowMonth = nowMonthOf(); upto = uptoOf();
                teamColor = teamColorOf(); SALES = salesOf(d); salesColor = salesColorOf();
                state.open = null; state.salesMonth = null; state.salesOpen = null; if (state.modal !== null) closeModal();
                fillTeams(); setYearBar(); history.replaceState(null, '', url); draw();
            } catch (e) { if (ticket === loading) window.location.href = url; }   // could not load it here: the ordinary page
            finally { if (ticket === loading) $('ys').removeAttribute('aria-busy'); }
        }
        const setYearBar = () => { $('ys-yl').textContent = 'ปี ' + (YEAR + 543);
            document.querySelectorAll('[data-year-step]').forEach((a) => { a.href = location.pathname + '?year=' + (YEAR + +a.dataset.yearStep); }); };
        document.querySelectorAll('[data-year-step]').forEach((a) => a.addEventListener('click', (e) => { e.preventDefault(); loadYear(YEAR + +a.dataset.yearStep); }));
        $('ys-team').addEventListener('change', (e) => { state.team = e.target.value; state.open = null; draw(); });
        $('ys-view').addEventListener('click', (e) => { const b = e.target.closest('[data-view]'); if (b) { state.view = b.dataset.view; draw(); } });
        $('ys-show')?.addEventListener('click', (e) => { const b = e.target.closest('[data-show]'); if (b) { state.show = b.dataset.show; draw(); } });
        $('ys-chips').addEventListener('click', (e) => { const b = e.target.closest('[data-s]'); if (!b) return; const s = b.dataset.s || null; state.status = state.status === s ? null : s; draw(); });
        $('ys-cards').addEventListener('click', (e) => { const c = e.target.closest('[data-card]'); if (c) openModal(+c.dataset.card); });
        const toMonth = (e) => { const t = e.target.closest('tr[data-month]'); if (t) openModal(+t.dataset.month); };
        $('ys-tbl').addEventListener('click', toMonth);
        // กราฟ: a month's bar (or ทั้งปี / a month above) picks the period; a team's bar picks the team (again: all teams); hover / focus shows its parts
        // ภาพรวม: a figure opens its projects (ปฏิทิน, that status), a month its projects (the month's panel), a team card the
        // page for that team (again: every team)
        const chartAct = (e) => {
            const k = e.target.closest('[data-go]');
            if (k) { state.status = k.dataset.go || null; state.view = 'cal'; draw(); $('ys').scrollIntoView({ behavior: 'smooth', block: 'start' }); return true; }
            const m = e.target.closest('[data-month-open]');
            if (m) { const t = m.getAttribute('data-team-of'); if (t && state.team !== t) { state.team = t; $('ys-team').value = t; draw(); } openModal(+m.getAttribute('data-month-open')); return true; }
            const t = e.target.closest('[data-team]');
            if (t) { state.team = state.team === t.dataset.team ? '' : t.dataset.team; $('ys-team').value = state.team; state.open = null; draw(); return true; }
            return false;
        };
        $('ys-chart').addEventListener('click', chartAct);
        $('ys-sales').addEventListener('change', (e) => {
            if (e.target.id === 'ys-smonth') { state.salesMonth = +e.target.value; state.salesOpen = null; draw(); }
            if (e.target.id === 'ys-steam') { const t = e.target.value, top = $('ys-team');
                if (t && ![...top.options].some((o) => o.value === t)) top.add(new Option(t, t));
                state.team = t; top.value = t; state.open = null; state.salesOpen = null; draw(); $('ys-steam')?.focus(); }
            if (e.target.id === 'ys-syear') loadYear(+e.target.value);
        });
        const salesRow = (e) => { const so = e.target.closest('[data-spid]');
            if (so) { const r = SALES.find((x) => x.id === +so.dataset.spid); openFromSales(+so.dataset.spid, r ? r.month : state.salesMonth); return true; }
            const r = e.target.closest('tr[data-steam]'); if (!r) return false; state.salesOpen = state.salesOpen === r.dataset.steam ? null : r.dataset.steam; draw();
            document.querySelector(`#ys-sales tr[data-steam="${CSS.escape(r.dataset.steam)}"]`)?.focus(); return true; };
        $('ys-sales').addEventListener('click', salesRow);
        $('ys-sales').addEventListener('keydown', (e) => { if ((e.key === 'Enter' || e.key === ' ') && salesRow(e)) e.preventDefault(); });
        $('ys-chart').addEventListener('keydown', (e) => { if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('[data-month-open],[data-team]') && chartAct(e)) e.preventDefault(); });
        const showTip = (e) => {
            const el = e.target.closest('[data-tip]'), tip = $('ys-tip'); if (!tip) return;
            if (!el || !tips[el.dataset.tip]) { tip.hidden = true; return; }
            tip.innerHTML = tips[el.dataset.tip]; tip.hidden = false;
            const box = $('ys-chart').getBoundingClientRect(), r = el.getBoundingClientRect();
            const x = e.clientX != null && e.type === 'mousemove' ? e.clientX : r.left + r.width / 2, y = e.type === 'mousemove' ? e.clientY : r.top;
            const left = Math.min(Math.max(x - box.left + 14, 0), box.width - tip.offsetWidth);
            const top = y - box.top - tip.offsetHeight - 12;
            tip.style.left = left + 'px'; tip.style.top = (top < 0 ? y - box.top + 20 : top) + 'px';
        };
        $('ys-chart').addEventListener('mousemove', showTip);
        $('ys-chart').addEventListener('focusin', showTip);
        $('ys-chart').addEventListener('mouseleave', () => { if ($('ys-tip')) $('ys-tip').hidden = true; });
        $('ys-chart').addEventListener('focusout', () => { if ($('ys-tip')) $('ys-tip').hidden = true; });
        $('ys-tbl').addEventListener('keydown', (e) => { if (e.key === 'Enter') toMonth(e); });
        $('ys-year').addEventListener('click', (e) => {
            const t = e.target.closest('[data-id],[data-more],[data-less]'); if (!t) return;
            if (t.dataset.more) { state.full[t.dataset.more] = true; draw(); return; }
            if (t.dataset.less) { delete state.full[t.dataset.less]; draw(); return; }
            const id = +t.dataset.id; state.open = state.open === id ? null : id; draw();
            document.querySelector(`#ys-year .ys-row[data-id="${id}"]`)?.focus();
        });
        $('ys-modal').addEventListener('click', (e) => {
            if (e.target.closest('[data-close]')) { closeModal(); return; }
            const c = e.target.closest('[data-ms]'); if (c) { state.mStatus = c.dataset.ms || null; drawModal(); return; }
            const cb = e.target.closest('[data-cab]'); if (cb) { openCab(+cb.dataset.cab); return; }
            const p = e.target.closest('[data-pid]'); if (p) openDetail(+p.dataset.pid);
        });
        $('ys-mback').addEventListener('click', goBack);
        $('ys-modal').addEventListener('error', (e) => {
            const img = e.target; if (!(img instanceof HTMLImageElement)) return;
            if (img.hasAttribute('data-pic')) { img.closest('.ys-pcard')?.classList.remove('has-pic'); img.parentElement.remove(); }
            else if (img.hasAttribute('data-gone')) img.closest('a')?.classList.add('ys-gone');
        }, true);
        $('ys-mprev').addEventListener('click', () => stepModal(-1));
        $('ys-mnext').addEventListener('click', () => stepModal(1));
        document.addEventListener('keydown', (e) => {
            if (state.modal === null) return;
            if (e.key === 'Escape') { e.stopImmediatePropagation(); state.detail !== null ? goBack() : closeModal(); return; }
            if (e.key === 'Tab') {
                const f = [...document.querySelectorAll('#ys-modal button:not([disabled]):not([hidden]), #ys-modal a[href]:not([hidden])')];
                const i = f.indexOf(document.activeElement);
                if (e.shiftKey && i <= 0) { e.preventDefault(); f[f.length - 1].focus(); }
                else if (!e.shiftKey && i === f.length - 1) { e.preventDefault(); f[0].focus(); }
            }
        }, true);
        draw();
    })();
    </script>
</x-app-layout>
