<?php

namespace Database\Seeders;

use App\Models\CabinetSubtask;
use App\Models\CabinetTemplate;
use App\Models\Project;
use App\Models\ProjectDelivery;
use App\Models\ProjectFat;
use App\Models\User;
use App\Services\CabinetTemplateService;
use App\Services\ProgressService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Test data for the dashboard's "สัปดาห์นี้" view (App\Services\PmWeek), dated from the week it is run in: projects in
 * every state against plan (past due, behind, on plan, produced, not started), each with a customer, sales person, PM,
 * PO / SO numbers and cabinets made from the STANDARD template with part of their checklist ticked; FAT rounds and
 * deliveries on this week's and next week's days in every state (scheduled, passed, failed, draft, waiting, booked,
 * sent back, departed, delivered, with site, map, contact); and Sub Tasks handed out, accepted, late or waiting, so the
 * panel has something to chase. Projects DEMO-W01 ... W07; run it again and they are left as they are.
 *
 *   php artisan db:seed --class=PmWeekDemoSeeder
 */
class PmWeekDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (Project::withTrashed()->where('project_no', 'like', 'DEMO-W%')->exists()) {
            $this->command?->warn('DEMO-W projects are there already - nothing added.');

            return;
        }

        $mon = Carbon::today()->startOfWeek(Carbon::MONDAY);
        $template = CabinetTemplate::with('taskTemplates.subtaskTemplates.checklistTemplates')->where('code', 'STANDARD')->firstOrFail();
        $pms = User::where('is_active', true)->whereIn('role', [User::ROLE_PROJECT_MANAGER, User::ROLE_ADMIN])->orderBy('id')->get();
        $pm = fn (int $i) => $pms[$i % max(1, $pms->count())] ?? null;
        $admin = $pms->first();

        $projects = [
            // no, name, customer, sales, start, due, status, priority, cabinets [name, ratio], late work?
            ['DEMO-W01', 'MDB โรงงานผลิตชิ้นส่วน ระยอง', 'บริษัท ไทยออโต้พาร์ท จำกัด', 'สมชาย ใจดี', -60, -3, 'in_progress', 'urgent', [['MDB-01', 0.7], ['MDB-02', 0.5], ['DB-01', 0.4]], true],
            ['DEMO-W02', 'ตู้ควบคุมระบบปั๊ม นิคมอมตะซิตี้', 'บริษัท อมตะ วอเตอร์ จำกัด', 'วิภา รักงาน', -40, 20, 'in_progress', 'high', [['PUMP-01', 0.3], ['PUMP-02', 0.2]], true],
            ['DEMO-W03', 'RMU สถานีไฟฟ้าย่อย ชลบุรี', 'การไฟฟ้าส่วนภูมิภาค เขต 1', 'สมชาย ใจดี', -10, 50, 'in_progress', 'normal', [['RMU-01', 0.6], ['RMU-02', 0.5], ['RMU-03', 0.45], ['RMU-04', 0.4]], false],
            ['DEMO-W04', 'Busway อาคาร A โรงพยาบาลเชียงใหม่', 'โรงพยาบาลเชียงใหม่ราม', 'ธนา มั่นคง', -50, 6, 'in_progress', 'normal', [['BW-01', 1.0], ['BW-02', 1.0]], false],
            ['DEMO-W05', 'DB ห้างสรรพสินค้า โซนเอ็กซ์ นนทบุรี', 'บริษัท เซ็นทรัลพลาซ่า จำกัด', 'วิภา รักงาน', -30, 12, 'in_progress', 'high', [['DB-X1', 0.35], ['DB-X2', 0.3]], true],
            ['DEMO-W06', 'MCC ไลน์ผลิต 5 นครราชสีมา', 'บริษัท โคราชฟู้ด จำกัด', 'ธนา มั่นคง', -14, 40, 'in_progress', 'normal', [['MCC-01', 0.4], ['MCC-02', 0.35]], false],
            ['DEMO-W07', 'ตู้ไฟ Data Center ชั้น 9 บางนา', 'บริษัท คลาวด์ไทย จำกัด', 'สมชาย ใจดี', 5, 70, 'planning', 'normal', [['DC-01', 0.0]], false],
        ];

        $made = [];
        foreach ($projects as $k => [$no, $name, $customer, $sales, $start, $due, $status, $priority, $cabinets, $lateWork]) {
            $p = Project::forceCreate([
                'project_no' => $no, 'project_name' => $name, 'customer_name' => $customer, 'customer_phone' => '02-'.(100 + $k).'-'.(4000 + $k * 37),
                'po_no' => 'PO-'.$no, 'sales_order_no' => 'SO'.(26110100 + $k), 'sales_person' => $sales, 'project_owner' => $admin?->name,
                'project_manager_id' => $pm($k)?->id, 'start_date' => $mon->copy()->addDays($start), 'due_date' => $mon->copy()->addDays($due),
                'status' => $status, 'priority' => $priority, 'description' => 'ข้อมูลทดสอบ หน้าแดชบอร์ดสัปดาห์นี้',
            ]);
            foreach ($cabinets as $i => [$cab, $ratio]) {
                $c = $p->cabinets()->create([
                    'mo_no' => 'WH/MO/'.substr($no, -3).'-'.($i + 1), 'cabinet_name' => $cab.' '.$name, 'cabinet_type' => explode('-', $cab)[0],
                    'quantity' => 1, 'start_date' => $p->start_date, 'due_date' => $p->due_date, 'status' => 'not_started', 'progress' => 0, 'sequence' => $i,
                ]);
                app(CabinetTemplateService::class)->applyToCabinet($c, $template);
                $this->tick($c, $ratio);
                $this->handOut($c, $mon, $lateWork);
            }
            $made[$no] = $p->fresh('cabinets');
        }

        $day = fn (int $n) => $mon->copy()->addDays($n);   // 0 = Monday this week, 7 = Monday next week
        $ids = fn (string $no, ?int $take = null) => $made[$no]->cabinets->sortBy('sequence')->take($take ?? 99)->pluck('id')->all();
        $site = ['site' => 'หน้างานลูกค้า', 'map_url' => 'https://maps.google.com/?q=13.7563,100.5018', 'contact_name' => 'คุณประสิทธิ์', 'contact_phone' => '081-234-5678'];

        // FAT rounds: this week (not ready, passed, failed, no result yet) and next week
        $fat = fn (string $no, int $round, int $d, string $status, array $cabs, ?int $end = null) => ProjectFat::create([
            'project_id' => $made[$no]->id, 'round' => $round, 'fat_date' => $day($d), 'fat_end_date' => $end !== null ? $day($end) : null,
            'fat_time' => '09:00', 'status' => $status, 'cabinet_ids' => $cabs, 'created_by' => $admin?->id,
        ]);
        $fat('DEMO-W01', 1, 1, ProjectFat::SCHEDULED, $ids('DEMO-W01'), 2);
        $fat('DEMO-W02', 1, 2, ProjectFat::SCHEDULED, $ids('DEMO-W02'));
        $fat('DEMO-W03', 1, 0, ProjectFat::PASSED, $ids('DEMO-W03', 2));
        $fat('DEMO-W03', 2, 4, ProjectFat::SCHEDULED, array_slice($ids('DEMO-W03'), 2));
        $fat('DEMO-W05', 1, 3, ProjectFat::FAILED, $ids('DEMO-W05'));
        $fat('DEMO-W06', 1, 9, ProjectFat::SCHEDULED, $ids('DEMO-W06'), 10);

        // deliveries: every state, this week and next
        $delivery = fn (string $no, int $round, int $d, string $status, array $cabs, array $more = []) => ProjectDelivery::create($site + $more + [
            'project_id' => $made[$no]->id, 'round' => $round, 'delivery_date' => $day($d), 'delivery_time' => '08:30', 'status' => $status,
            'cabinet_ids' => $cabs, 'method' => ProjectDelivery::COMPANY, 'note' => 'ข้อมูลทดสอบ', 'created_by' => $admin?->id,
        ]);
        $delivery('DEMO-W01', 1, 4, ProjectDelivery::DRAFT, $ids('DEMO-W01', 2));
        $delivery('DEMO-W03', 1, 3, ProjectDelivery::SCHEDULED, $ids('DEMO-W03', 2), ['scheduled_at' => now(), 'scheduled_by' => $admin?->id, 'crew_size' => 3, 'vehicle_types' => ['6 ล้อ']]);
        $delivery('DEMO-W04', 1, 1, ProjectDelivery::DELIVERED, $ids('DEMO-W04', 1), ['departed_at' => $day(1)->setTime(8, 0), 'delivered_at' => $day(1)->setTime(14, 0), 'receiver' => 'คุณสุดา', 'doc_no' => 'DO-0001']);
        $delivery('DEMO-W04', 2, 2, ProjectDelivery::DEPARTED, array_slice($ids('DEMO-W04'), 1), ['departed_at' => $day(2)->setTime(8, 30)]);
        $delivery('DEMO-W05', 1, 4, ProjectDelivery::REJECTED, $ids('DEMO-W05'), ['rejected_at' => now(), 'rejected_by' => $admin?->id, 'rejected_reason' => 'รถไม่ว่างทั้งช่วงวัน', 'rejected_note' => 'ขอเลื่อนเป็นสัปดาห์หน้า']);
        $delivery('DEMO-W02', 1, 8, ProjectDelivery::WAITING, $ids('DEMO-W02'), ['delivery_end_date' => $day(9)]);
        $delivery('DEMO-W06', 1, 11, ProjectDelivery::DRAFT, $ids('DEMO-W06'));

        $this->command?->info('DEMO-W01 ... W07 seeded for the week of '.$mon->format('d/m/Y').'.');
    }

    /** Tick this share of the cabinet's checklist, the way people do, so its progress is real. */
    private function tick($cabinet, float $ratio): void
    {
        if ($ratio <= 0) {
            return;
        }
        $items = $cabinet->tasks()->with('subtasks.checklists')->orderBy('sequence')->get()->flatMap->subtasks->flatMap->checklists;
        $items->take((int) round($items->count() * $ratio))->each(fn ($c) => app(ProgressService::class)->toggleChecklist($c, true));
    }

    /**
     * Hand the unfinished Sub Tasks to their departments: the first two late and not accepted (or accepted and late),
     * the next ones accepted by someone of the department and due in the coming two weeks.
     */
    private function handOut($cabinet, Carbon $mon, bool $lateWork): void
    {
        $open = $cabinet->tasks()->with('subtasks')->orderBy('sequence')->get()->flatMap->subtasks
            ->filter(fn (CabinetSubtask $s) => ! $s->isDone() && $s->department_id)->values();
        foreach ($open as $n => $s) {
            $person = User::where('is_active', true)->where('department_id', $s->department_id)->orderBy('id')->first();
            $late = $lateWork && $n < 2;
            $s->forceFill([
                'assignment_status' => $late && $n === 0 ? CabinetSubtask::ASSIGNMENT_ASSIGNED : ($person ? CabinetSubtask::ASSIGNMENT_ACCEPTED : CabinetSubtask::ASSIGNMENT_ASSIGNED),
                'assigned_at' => $mon->copy()->subDays($late ? 6 : 2),
                'accepted_by' => $late && $n === 0 ? null : $person?->id,
                'accepted_at' => $late && $n === 0 ? null : ($person ? $mon->copy()->subDay() : null),
                'start_date' => $mon->copy()->subDays(10),
                'due_date' => $late ? $mon->copy()->subDays(3 - $n) : $mon->copy()->addDays(3 + $n),
            ])->saveQuietly();
        }
    }
}
