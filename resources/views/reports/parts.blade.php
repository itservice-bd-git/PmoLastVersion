{{-- "สรุปอุปกรณ์" (reports/parts, PartsReportController): App\Services\PartsReport - the cabinets' parts by code, how many are
     used, and how many are not yet ticked at each step; a code opens to its cabinets ($r['detail']). A plain GET form. --}}
<x-app-layout>
    <x-slot name="header">
        <h1 class="text-lg font-semibold text-slate-900">สรุปอุปกรณ์</h1>
    </x-slot>

    @php
        $keep = array_filter(['project' => $f['project'], 'q' => $f['q'] ?: null, 'step' => $f['step'], 'all' => $f['open'] ? null : 1]);
    @endphp

    <div class="space-y-4">
        <form method="GET" action="{{ route('reports.parts') }}" class="card flex flex-wrap items-end gap-3 p-4">
            <label class="block min-w-[14rem] flex-1"><span class="field-label">ค้นหา</span>
                <input type="search" name="q" value="{{ $f['q'] }}" class="field" placeholder="รหัส / รายละเอียด">
            </label>
            <label class="block min-w-[14rem]"><span class="field-label">โครงการ</span>
                <select name="project" class="field">
                    <option value="">ทุกโครงการ</option>
                    @foreach ($r['projects'] as $p)
                        <option value="{{ $p->id }}" @selected($f['project'] === $p->id)>{{ $p->project_no }} · {{ $p->project_name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="flex h-10 items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="all" value="1" @checked(! $f['open']) class="h-4 w-4 rounded border-slate-300"> รวมโครงการที่ปิดแล้ว
            </label>
            @if ($f['step'])<input type="hidden" name="step" value="{{ $f['step'] }}">@endif
            <button class="btn btn-primary">แสดง</button>
        </form>

        {{-- the steps: how many lines are still open at each; one filters the codes to those --}}
        <div class="flex flex-wrap gap-2" role="group" aria-label="ขั้นตอน">
            <a href="{{ route('reports.parts', \Illuminate\Support\Arr::except($keep, 'step')) }}"
               class="rounded-full border px-3 py-1.5 text-sm font-medium {{ $f['step'] ? 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50' : 'border-blue-600 bg-blue-600 text-white' }}"
               @if (! $f['step']) aria-current="true" @endif>ทั้งหมด {{ number_format($r['total']['lines']) }}</a>
            @foreach ($r['steps'] as $s)
                <a href="{{ route('reports.parts', ['step' => $s['name']] + $keep) }}"
                   class="rounded-full border px-3 py-1.5 text-sm font-medium {{ $f['step'] === $s['name'] ? 'border-blue-600 bg-blue-600 text-white' : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50' }}"
                   @if ($f['step'] === $s['name']) aria-current="true" @endif>ค้าง {{ $s['name'] }} <span class="tabular-nums">{{ number_format($s['open']) }}</span></a>
            @endforeach
        </div>

        @if ($r['detail'] !== null)
            <section class="card overflow-hidden" aria-labelledby="part-detail">
                <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 px-4 py-3">
                    <h2 id="part-detail" class="text-base font-semibold text-slate-900"><span class="font-mono">{{ $f['code'] }}</span></h2>
                    <span class="text-sm text-slate-600">{{ count($r['detail']) }} ตู้</span>
                    <a href="{{ route('reports.parts', $keep) }}" class="ml-auto text-sm font-medium text-blue-700 hover:underline">ปิด</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="data-table min-w-[48rem]">
                        <thead><tr>
                            <th scope="col" class="px-4 py-2 text-left">โครงการ</th>
                            <th scope="col" class="px-2 py-2 text-left">ตู้</th>
                            <th scope="col" class="num px-2 py-2">จำนวน</th>
                            @foreach ($r['steps'] as $s)<th scope="col" class="px-2 py-2 text-center text-xs">{{ $s['name'] }}</th>@endforeach
                        </tr></thead>
                        <tbody>
                            @foreach ($r['detail'] as $d)
                                <tr>
                                    <td class="whitespace-nowrap px-4 py-2">{{ $d['project'] }}</td>
                                    <th scope="row" class="px-2 py-2 text-left font-normal"><a href="{{ $d['url'] }}" class="text-blue-700 hover:underline">{{ $d['mo'] }}</a> <span class="text-slate-600">{{ $d['cabinet'] }}</span></th>
                                    <td class="num px-2 py-2">{{ $d['qty'] }}</td>
                                    @foreach ($r['steps'] as $s)
                                        <td class="px-2 py-2 text-center">
                                            @if (! array_key_exists($s['name'], $d['steps']))<span class="text-slate-400">–</span>
                                            @elseif ($d['steps'][$s['name']])<span class="badge bg-blue-100 text-blue-700">✓</span>
                                            @else<span class="badge bg-amber-100 text-amber-800">ค้าง</span>@endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        <section class="card overflow-hidden" aria-labelledby="parts-codes">
            <div class="flex flex-wrap items-baseline gap-3 border-b border-slate-100 px-4 py-3">
                <h2 id="parts-codes" class="text-base font-semibold text-slate-900">อุปกรณ์ {{ number_format($r['total']['codes']) }} รหัส</h2>
                <span class="text-sm text-slate-600">{{ number_format($r['total']['cabinets']) }} ตู้</span>
            </div>
            @if ($r['codes'] === [])
                <p class="px-4 py-8 text-center text-sm text-slate-600">ไม่มีรายการอุปกรณ์</p>
            @else
                <div class="overflow-x-auto">
                    <table class="data-table min-w-[56rem]">
                        <thead><tr>
                            <th scope="col" class="px-4 py-2 text-left">รหัส</th>
                            <th scope="col" class="px-2 py-2 text-left">รายละเอียด</th>
                            <th scope="col" class="num px-2 py-2">จำนวนรวม</th>
                            <th scope="col" class="num px-2 py-2">ตู้</th>
                            <th scope="col" class="num px-2 py-2">โครงการ</th>
                            @foreach ($r['steps'] as $s)<th scope="col" class="num px-2 py-2 text-xs">ค้าง {{ $s['name'] }}</th>@endforeach
                        </tr></thead>
                        <tbody>
                            @foreach ($r['codes'] as $c)
                                <tr @class(['bg-blue-50' => $f['code'] === $c['code']])>
                                    <th scope="row" class="whitespace-nowrap px-4 py-2 text-left">
                                        <a href="{{ route('reports.parts', ['code' => $c['code']] + $keep) }}" class="font-mono text-xs font-semibold text-blue-700 hover:underline">{{ $c['code'] }}</a>
                                    </th>
                                    <td class="px-2 py-2">{{ $c['name'] }}</td>
                                    <td class="num px-2 py-2 font-semibold">{{ $c['qty'] }}</td>
                                    <td class="num px-2 py-2">{{ $c['cabinets'] }}</td>
                                    <td class="num px-2 py-2">{{ $c['projects'] }}</td>
                                    @foreach ($r['steps'] as $s)
                                        <td class="num px-2 py-2 {{ ($c['open'][$s['name']] ?? 0) ? 'text-amber-800' : 'text-slate-400' }}">{{ ($c['open'][$s['name']] ?? 0) ?: '–' }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
</x-app-layout>
