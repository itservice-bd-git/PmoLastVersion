<?php

namespace App\Http\Controllers;

use App\Models\ProjectDelivery;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * ตารางงานคนขับ (a page of the app, its own menu; Access 'page.driver_schedule' - who runs the deliveries has it too): the
 * drivers see on which days they go - a month (Monday to Sunday), each day with the rounds on it. Only what the delivery
 * department has put vehicles on (จัดรถแล้ว, then ออกจากโรงงาน, ส่งถึงแล้ว): nothing waiting, drafted, refused or put off.
 * It opens on the work of the one looking (their name on a vehicle), and any name or everyone can be picked; ?m= is the
 * month, ?driver= a name to start on.
 */
class DriverScheduleController extends Controller
{
    /** the states shown: the vehicles are on it */
    public const STATES = [ProjectDelivery::SCHEDULED, ProjectDelivery::DEPARTED, ProjectDelivery::DELIVERED];

    private const MONTHS = ['มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];

    private const DAYS = ['จันทร์', 'อังคาร', 'พุธ', 'พฤหัสบดี', 'ศุกร์', 'เสาร์', 'อาทิตย์'];

    public function show(Request $request)
    {
        $today = today();
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('m')) ? Carbon::createFromFormat('!Y-m', $request->query('m')) : $today->copy()->startOfMonth();
        $first = $month->copy()->startOfMonth();
        $last = $month->copy()->endOfMonth()->startOfDay();
        // the grid: whole weeks, Monday to Sunday
        $gridStart = $first->copy()->startOfWeek(Carbon::MONDAY);
        $gridEnd = $last->copy()->endOfWeek(Carbon::SUNDAY)->startOfDay();

        $rounds = ProjectDelivery::with('project:id,project_no,project_name', 'vehicles.vehicle')->whereHas('project')
            ->whereIn('status', self::STATES)->whereNull('date_pending_at')->where('pm_run', false)
            ->whereDate('delivery_date', '<=', $gridEnd)
            ->where(fn ($q) => $q->whereDate('delivery_date', '>=', $gridStart)->orWhereDate('delivery_end_date', '>=', $gridStart))
            ->orderBy('delivery_date')->orderBy('delivery_time')->get();

        $jobs = $rounds->mapWithKeys(fn (ProjectDelivery $d) => [$d->id => [
            'id' => $d->id,
            'project' => (string) $d->project->project_no,
            'name' => (string) $d->project->project_name,
            'round' => (int) $d->round,
            'time' => $d->delivery_time ? $d->delivery_time.' น.' : '',
            'when' => $d->when(),
            'state' => $d->stateLabel(), 'color' => $d->stateColor(), 'done' => $d->status === ProjectDelivery::DELIVERED,
            'site' => trim((string) $d->site), 'nav' => (string) $d->navUrl(), 'pin' => (bool) $d->map_url,
            'contact' => collect([$d->contact_name, $d->contact_phone])->filter()->implode(' '),
            'phone' => preg_replace('/[^\d+]/', '', (string) $d->contact_phone),
            'cabinets' => count($d->cabinet_ids ?? []),
            'transport' => (string) $d->transport(),
            'vehicles' => $d->vehicles->map(fn ($v) => ['name' => $v->name(), 'driver' => (string) $v->driver_name, 'crew' => array_values(array_filter($v->crew ?? []))])->values()->all(),
            'people' => $d->people(),
            'days' => $d->days(),
        ]]);

        $days = [];
        for ($d = $gridStart->copy(); $d->lte($gridEnd); $d->addDay()) {
            $key = $d->format('Y-m-d');
            $days[] = [
                'date' => $key, 'n' => $d->day, 'inMonth' => $d->month === $first->month, 'today' => $d->equalTo($today), 'past' => $d->lt($today),
                'weekend' => $d->dayOfWeekIso > 5,
                'label' => 'วัน'.self::DAYS[$d->dayOfWeekIso - 1].' '.$d->day.' '.self::MONTHS[$d->month - 1].' '.($d->year + 543),
                'jobs' => $jobs->filter(fn ($j) => in_array($key, $j['days'], true))->keys()->values()->all(),
            ];
        }

        $shift = fn (int $n) => $first->copy()->addMonthsNoOverflow($n)->format('Y-m');
        // the page opens on today in this month, else on the month's first day with work (else its first day)
        $open = $today->between($first, $last) ? $today->format('Y-m-d')
            : (collect($days)->first(fn ($d) => $d['inMonth'] && $d['jobs'])['date'] ?? $first->format('Y-m-d'));

        return view('driver.schedule', [
            'title' => self::MONTHS[$first->month - 1].' '.($first->year + 543),
            'month' => $first->format('Y-m'), 'prev' => $shift(-1), 'next' => $shift(1), 'thisMonth' => $today->format('Y-m'),
            'days' => $days, 'jobs' => $jobs->all(), 'open' => $open,
            // the names to pick: everyone on a vehicle this month, A to Z
            'people' => $jobs->flatMap(fn ($j) => $j['people'])->unique()->sort()->values()->all(),
            // whose work it opens on: the name asked for, else the one looking (when they are on a vehicle this month)
            'driver' => (string) $request->query('driver', $request->user()->name),
        ]);
    }
}
