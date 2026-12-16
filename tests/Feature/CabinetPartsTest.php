<?php

namespace Tests\Feature;

use App\Models\Cabinet;
use App\Models\CabinetChecklist;
use App\Models\CabinetSubtask;
use App\Models\CabinetSubtaskTemplate;
use App\Models\CabinetTaskTemplate;
use App\Models\CabinetTemplate;
use App\Models\Department;
use App\Models\Project;
use App\Models\User;
use App\Services\SubtaskPairs;
use App\Support\MoFile;
use App\Support\PartLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;
use ZipArchive;

/**
 * A cabinet's parts: Odoo's MO export made into cabinets and their lists ("สร้างตู้จาก MO", MoImport), and the cabinet
 * page's "อุปกรณ์" tab (CabinetParts): one row per part, a column per Sub Task working through it.
 */
class CabinetPartsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $member;

    private Project $project;

    private CabinetTemplate $template;

    private const ROWS = [
        ['การอ้างอิง', 'สินค้า', 'วัตถุดิบ/สินค้า', 'วัตถุดิบ/จำนวนที่ต้องการ'],
        ['WH/MO/00001', '[Box A] Box Metering', '[METSEPM5560] PM5560 Power meter', '1'],
        ['', '', '[XB7EV03MP] PILOT LIGHTS GREEN', '3'],
        ['', '', '[SC1C-100/5A] CT Class 0.2S 100A', '3'],
        ['', '', '[BoxMeterint 1185x450x375] BoxMeterint SIZE 1185x450x375 MM', '1'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $buy = Department::create(['name' => 'จัดซื้อ', 'code' => 'PUR', 'is_active' => true]);
        $store = Department::create(['name' => 'คลัง', 'code' => 'WH', 'is_active' => true]);
        $prod = Department::create(['name' => 'ผลิต', 'code' => 'PRO', 'is_active' => true]);
        $this->admin = User::forceCreate(['name' => 'Admin', 'email' => 'parts-admin', 'password' => 'secret-pass', 'role' => 'admin', 'is_active' => true]);
        $this->member = User::forceCreate(['name' => 'คลัง', 'email' => 'parts-wh', 'password' => 'secret-pass', 'role' => 'member', 'department_id' => $store->id, 'is_active' => true]);
        $this->project = Project::forceCreate(['project_no' => 'SO-1', 'project_name' => 'Plant', 'customer_name' => 'C', 'status' => 'in_progress', 'priority' => 'normal']);

        // EQUIPMENT: ตรวจเช็คสินค้า ← รับสินค้า ← ติดตั้ง; STRUCTURE: ตรวจสอบแบบผลิต
        $this->template = CabinetTemplate::forceCreate(['name' => 'DB PANEL', 'code' => 'DB', 'is_active' => true, 'is_default' => true]);
        $eq = CabinetTaskTemplate::forceCreate(['cabinet_template_id' => $this->template->id, 'name' => 'EQUIPMENT', 'sequence' => 1]);
        $st = CabinetTaskTemplate::forceCreate(['cabinet_template_id' => $this->template->id, 'name' => 'STRUCTURE', 'sequence' => 2]);
        $sub = fn ($task, $name, $dept, $seq) => CabinetSubtaskTemplate::forceCreate(['cabinet_task_template_id' => $task->id, 'name' => $name, 'department_id' => $dept->id, 'sequence' => $seq]);
        $check = $sub($eq, 'ตรวจเช็คสินค้าตามรายการสั่งซื้อ', $buy, 1);
        $recv = $sub($eq, 'รับสินค้าพร้อมจัดเตรียม', $store, 2);
        $inst = $sub($eq, 'ติดตั้งอุปกรณ์', $prod, 3);
        $sub($st, 'ตรวจสอบแบบผลิตตามรายการสั่งซื้อ', $prod, 1);
        $pairs = app(SubtaskPairs::class);
        $pairs->setTemplatePairs($recv, [$check->id]);
        $pairs->setTemplatePairs($inst, [$recv->id], [], [$recv->id]);   // "ใช้รายการเดียวกัน", as the real ones are
    }

    private function xlsx(array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'mo').'.xlsx';
        $strings = [];
        $sheet = '';
        foreach ($rows as $r => $row) {
            $cells = '';
            foreach ($row as $c => $v) {
                if ($v === '') {
                    continue;
                }
                $ref = chr(65 + $c).($r + 1);
                if (is_numeric($v)) {
                    $cells .= '<c r="'.$ref.'"><v>'.$v.'</v></c>';
                } else {
                    $strings[] = $v;
                    $cells .= '<c r="'.$ref.'" t="s"><v>'.(count($strings) - 1).'</v></c>';
                }
            }
            $sheet .= '<row r="'.($r + 1).'">'.$cells.'</row>';
        }
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('xl/workbook.xml', '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'.implode('', array_map(fn ($s) => '<si><t>'.htmlspecialchars($s).'</t></si>', $strings)).'</sst>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$sheet.'</sheetData></worksheet>');
        $zip->close();

        return new UploadedFile($path, 'mo.xlsx', null, null, true);
    }

    private function preview(array $rows)
    {
        return $this->actingAs($this->admin)->post(route('projects.mo-import.preview', $this->project), ['file' => $this->xlsx($rows)], ['Accept' => 'application/json']);
    }

    /**
     * What the page sends back (resources/js/mo-import.js): each line as it should be in each cabinet - its quantity per
     * cabinet ($count of them, the MO's quantity being for all), added / changed / kept, a "gone" one deleted if $delete.
     */
    private function apply(array $plan, bool $delete = false, int $count = 1, array $edit = [], bool $asNew = false)
    {
        $mos = collect($plan['mos'])->map(function ($m) use ($delete, $count, $edit, $asNew) {
            if ($asNew && $m['state'] === 'update') {   // "สร้างตู้ใหม่" on the page
                $m = ['state' => 'new', 'lines' => $m['fresh'], 'cabinets' => []] + $m;
            }
            $units = $m['state'] === 'update' ? count($m['cabinets']) : $count;
            $lines = collect($m['lines'])->map(fn ($l) => ($edit[$l['code']] ?? []) + $l)->map(function ($l) use ($units, $delete) {
                $per = $l['status'] === 'gone' ? $l['qty'] : (isset($l['qty']) ? $l['qty'] / $units : null);
                $same = $l['status'] === 'match' && $l['have'] && $l['have']['code'] === $l['code'] && $l['have']['name'] === $l['name'] && (float) $l['have']['qty'] === (float) $per;
                $action = match ($l['status']) { 'gone' => $delete ? 'delete' : 'keep', 'add' => 'add', default => $same ? 'keep' : 'update' };

                return ['code' => $l['code'], 'wasCode' => $l['wasCode'], 'name' => $l['name'], 'qty' => $per, 'kind' => $l['kind'], 'action' => $action];
            });

            return ['mo' => $m['mo'], 'state' => $m['state'], 'cabinetId' => $m['cabinets'][0]['id'] ?? null, 'count' => $count, 'name' => $m['name'] ?? null,
                'templateId' => $this->template->id, 'partsSubtask' => $m['partsSubtask'] ?? null, 'bodySubtask' => $m['bodySubtask'] ?? null, 'lines' => $lines->all()];
        })->all();

        return $this->actingAs($this->admin)->postJson(route('projects.mo-import.apply', $this->project), ['mos' => $mos]);
    }

    private function names(Cabinet $cabinet, string $subtask): array
    {
        $s = CabinetSubtask::whereHas('cabinetTask', fn ($q) => $q->where('cabinet_id', $cabinet->id))->where('name', 'like', $subtask.'%')->firstOrFail();

        return CabinetChecklist::where('cabinet_subtask_id', $s->id)->orderBy('sequence')->get()->map(fn ($c) => ($c->source_checklist_id ? '🔗' : '').$c->name)->all();
    }

    public function test_a_part_line_is_read_and_written_as_the_lists_have_it(): void
    {
        $this->assertSame(['code' => 'A9F74206', 'name' => 'MCB iC60N 2P 6A C 10KA', 'qty' => 4.0], PartLine::parse('[A9F74206] MCB iC60N 2P 6A C 10KA 4.00'));
        $this->assertSame(['code' => 'ER1', 'name' => 'CT 400:1A', 'qty' => 3.0], PartLine::parse('[ER1] CT 400:1A = 3 EA'));
        $this->assertSame(1.0, PartLine::parse('[K-480] Termination KIT 1.00 BOX-3')['qty']);
        $this->assertNull(PartLine::parse('ตรวจสภาพกล่อง'));
        $this->assertSame('[X1] Relay 230V 2.00', PartLine::format('X1', 'Relay  230V', 2));
        $this->assertTrue(PartLine::looksLikeBody('MDB PANEL 6000Wx2200Hx1200D', 'MDB PANEL'));
        $this->assertTrue(PartLine::looksLikeBody('Cable Box', 'SIZE:W1150 x H875 x D1886 MM.'));
        $this->assertFalse(PartLine::looksLikeBody('K-20x5', 'BUSBAR 20x5x5000 mm.'));
        $this->assertFalse(PartLine::looksLikeBody('C6KY', 'IEC01 SIZE 1x25 Sqmm'));
    }

    public function test_the_export_is_read_from_the_file_or_pasted_rows(): void
    {
        $text = collect(self::ROWS)->map(fn ($r) => implode("\t", $r))->implode("\n");
        $pasted = MoFile::fromText($text);
        $this->assertSame('WH/MO/00001', $pasted[0]['mo']);
        $this->assertSame('Box Metering', $pasted[0]['product']);
        $this->assertCount(4, $pasted[0]['lines']);
        $this->assertSame(['code' => 'XB7EV03MP', 'name' => 'PILOT LIGHTS GREEN', 'qty' => 3.0], collect($pasted[0]['lines'][1])->except('text')->all());
        $this->assertEquals($pasted, MoFile::fromXlsx($this->xlsx(self::ROWS)->getRealPath()));
    }

    public function test_a_new_mo_makes_the_cabinet_its_parts_reach_the_paired_sub_tasks_and_the_box_goes_to_the_build_check(): void
    {
        $plan = $this->preview(self::ROWS)->assertOk()->json();
        $this->assertSame('new', $plan['mos'][0]['state']);
        $this->assertSame('Box Metering', $plan['mos'][0]['name']);
        $this->assertSame(['part', 'part', 'part', 'body'], array_column($plan['mos'][0]['lines'], 'kind'));
        $this->assertSame('EQUIPMENT › ตรวจเช็คสินค้าตามรายการสั่งซื้อ', $plan['templates'][0]['parts']);

        $this->apply($plan)->assertOk()->assertJson(['made' => 1, 'added' => 4]);
        $cabinet = Cabinet::where('mo_no', 'WH/MO/00001')->firstOrFail();
        $this->assertSame('Box Metering', $cabinet->cabinet_name);
        $this->assertSame(['[METSEPM5560] PM5560 Power meter 1.00', '[XB7EV03MP] PILOT LIGHTS GREEN 3.00', '[SC1C-100/5A] CT Class 0.2S 100A 3.00'], $this->names($cabinet, 'ตรวจเช็คสินค้า'));
        $this->assertSame(['🔗[METSEPM5560] PM5560 Power meter 1.00', '🔗[XB7EV03MP] PILOT LIGHTS GREEN 3.00', '🔗[SC1C-100/5A] CT Class 0.2S 100A 3.00'], $this->names($cabinet, 'รับสินค้า'));
        $this->assertCount(3, $this->names($cabinet, 'ติดตั้ง'));
        $this->assertSame(['[BoxMeterint 1185x450x375] BoxMeterint SIZE 1185x450x375 MM 1.00'], $this->names($cabinet, 'ตรวจสอบแบบผลิต'));

        // the cabinet page: an "อุปกรณ์" tab, a row per part, a column per Sub Task, the box apart
        $this->actingAs($this->admin)->get(route('cabinets.show', $cabinet))->assertOk()->assertSee('อุปกรณ์ (3)');
        $parts = $this->actingAs($this->admin)->getJson(route('cabinets.parts', $cabinet))->assertOk()->json();
        $this->assertSame(['ตรวจเช็คสินค้าตามรายการสั่งซื้อ', 'รับสินค้าพร้อมจัดเตรียม', 'ติดตั้งอุปกรณ์'], array_column($parts['columns'], 'name'));
        $this->assertSame(['METSEPM5560', 'XB7EV03MP', 'SC1C-100/5A'], array_column($parts['rows'], 'code'));
        $this->assertSame('3', $parts['rows'][1]['qty']);
        $this->assertSame('BoxMeterint 1185x450x375', $parts['body'][0]['code']);

        // a cell ticks that Sub Task's own copy; ticking the receiver's ticks the source too (SharedChecklist)
        $cell = $parts['rows'][0]['cells'][1];
        $this->actingAs($this->admin)->patchJson(route('checklists.toggle', $cell['id']), ['is_completed' => true])->assertOk();
        $after = $this->actingAs($this->admin)->getJson(route('cabinets.parts', $cabinet))->json();
        $this->assertTrue($after['rows'][0]['cells'][1]['done']);
        $this->assertTrue($after['rows'][0]['cells'][0]['done']);
        $this->assertSame([1, 1, 0], array_column($after['columns'], 'done'));
    }

    public function test_importing_again_shows_what_changed_and_keeps_the_ticks(): void
    {
        $this->apply($this->preview(self::ROWS)->json())->assertOk();
        $cabinet = Cabinet::where('mo_no', 'WH/MO/00001')->firstOrFail();
        $meter = CabinetChecklist::where('name', '[METSEPM5560] PM5560 Power meter 1.00')->whereNull('source_checklist_id')->firstOrFail();
        $this->actingAs($this->admin)->patchJson(route('checklists.toggle', $meter->id), ['is_completed' => true])->assertOk();
        $pilot = CabinetChecklist::where('name', 'like', '[XB7EV03MP]%')->whereNotNull('source_checklist_id')->firstOrFail();
        $this->actingAs($this->admin)->patchJson(route('checklists.toggle', $pilot->id), ['is_completed' => true])->assertOk();

        // the MO now: the meter is 2, the CT's code is CS1C (same name and quantity), the pilot light is gone, a fuse is new
        $rows = self::ROWS;
        $rows[1][3] = '2';
        $rows[2] = ['', '', '[FUSE6A] FUSE 6A', '6'];
        $rows[3][2] = '[CS1C-100/5A] CT Class 0.2S 100A';
        $plan = $this->preview($rows)->assertOk()->json();
        $m = $plan['mos'][0];
        $this->assertSame('update', $m['state']);
        $by = collect($m['lines'])->keyBy('code');
        $this->assertSame('match', $by['METSEPM5560']['status']);
        $this->assertEquals(1, $by['METSEPM5560']['have']['qty']);
        $this->assertSame('add', $by['FUSE6A']['status']);
        $this->assertSame('match', $by['CS1C-100/5A']['status']);
        $this->assertSame('SC1C-100/5A', $by['CS1C-100/5A']['wasCode']);
        $this->assertSame('match', $by['BoxMeterint 1185x450x375']['status']);
        $this->assertSame('gone', $by['XB7EV03MP']['status']);
        $this->assertTrue($by['XB7EV03MP']['locked']);   // ticked in รับสินค้า: deleting it is refused

        $this->apply($plan, delete: true)->assertOk()->assertJson(['made' => 0, 'added' => 1, 'updated' => 2, 'deleted' => 0]);
        $this->assertSame(['[METSEPM5560] PM5560 Power meter 2.00', '[XB7EV03MP] PILOT LIGHTS GREEN 3.00', '[CS1C-100/5A] CT Class 0.2S 100A 3.00', '[FUSE6A] FUSE 6A 6.00'], $this->names($cabinet, 'ตรวจเช็คสินค้า'));
        $this->assertSame('🔗[METSEPM5560] PM5560 Power meter 2.00', $this->names($cabinet, 'ติดตั้ง')[0]);   // the rename reached the copies
        $this->assertTrue($meter->fresh()->is_completed);   // and the ticks stayed
    }

    public function test_an_mo_whose_cabinet_is_in_another_project_gets_its_items_there_and_only_admin_or_pm_imports(): void
    {
        $other = Project::forceCreate(['project_no' => 'SO-2', 'project_name' => 'Other', 'customer_name' => 'C', 'status' => 'in_progress', 'priority' => 'normal']);
        $cabinet = Cabinet::forceCreate(['project_id' => $other->id, 'mo_no' => 'WH/MO/00001 LOCAL', 'cabinet_name' => 'X', 'quantity' => 1, 'status' => 'not_started', 'progress' => 0]);
        app(\App\Services\CabinetTemplateService::class)->applyToCabinet($cabinet, $this->template->load('taskTemplates.subtaskTemplates.checklistTemplates'));
        $plan = $this->preview(self::ROWS)->assertOk()->json();
        $this->assertSame('update', $plan['mos'][0]['state']);
        $this->assertSame('SO-2', $plan['mos'][0]['project']);
        $this->apply($plan)->assertOk()->assertJson(['made' => 0, 'added' => 4]);
        $this->assertCount(3, $this->names($cabinet, 'ตรวจเช็คสินค้า'));
        $this->assertSame(0, Cabinet::where('project_id', $this->project->id)->count());

        $this->actingAs($this->member)->get(route('projects.mo-import', $this->project))->assertForbidden();
        $this->actingAs($this->member)->post(route('projects.mo-import.preview', $this->project), ['text' => 'x'])->assertForbidden();
        $this->actingAs($this->admin)->post(route('projects.mo-import.preview', $this->project), ['text' => "ไม่มีอะไร\tเลย"], ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_one_mo_makes_several_cabinets_each_ticked_on_its_own_and_lines_can_be_changed_before_they_go_in(): void
    {
        $rows = self::ROWS;
        $rows[1][3] = '3';    // the MO's quantities are for its three cabinets
        $rows[2][3] = '9';
        $rows[3][3] = '9';
        $rows[4][3] = '3';
        $plan = $this->preview($rows)->assertOk()->json();
        // on the page: the pilot light's code put right before it goes in, a terminal added
        $plan['mos'][0]['lines'][] = ['code' => 'TB-UK5N', 'name' => 'Terminal block UK5N', 'qty' => 60, 'kind' => 'part', 'status' => 'add', 'have' => null, 'wasCode' => null];
        $this->apply($plan, count: 3, edit: ['XB7EV03MP' => ['code' => 'XB7EV03', 'name' => 'PILOT LIGHT GREEN']])
            ->assertOk()->assertJson(['made' => 3, 'added' => 15]);

        $units = Cabinet::where('mo_no', 'WH/MO/00001')->orderBy('unit_no')->get();
        $this->assertSame([1, 2, 3], $units->pluck('unit_no')->all());
        $this->assertSame(['WH/MO/00001 #1', 'WH/MO/00001 #2', 'WH/MO/00001 #3'], $units->map->mo_label->all());
        foreach ($units as $u) {
            $this->assertSame(['[METSEPM5560] PM5560 Power meter 1.00', '[XB7EV03] PILOT LIGHT GREEN 3.00', '[SC1C-100/5A] CT Class 0.2S 100A 3.00', '[TB-UK5N] Terminal block UK5N 20.00'],
                $this->names($u, 'ตรวจเช็คสินค้า'));
        }

        // each its own ticks
        $first = CabinetChecklist::where('name', '[METSEPM5560] PM5560 Power meter 1.00')->whereNull('source_checklist_id')
            ->whereHas('subtask.cabinetTask', fn ($q) => $q->where('cabinet_id', $units[0]->id))->firstOrFail();
        $this->actingAs($this->admin)->patchJson(route('checklists.toggle', $first->id), ['is_completed' => true])->assertOk();
        $this->assertSame(1, CabinetChecklist::where('name', '[METSEPM5560] PM5560 Power meter 1.00')->whereNull('source_checklist_id')->where('is_completed', true)->count());
        $this->actingAs($this->admin)->get(route('cabinets.show', $units[1]))->assertOk()->assertSee('#2/3')->assertSee('WH/MO/00001 #2');

        // the MO again (the meter now 6 for the three): every cabinet of it gets the change, the ticks stay
        $rows[1][3] = '6';
        $again = $this->preview($rows)->assertOk()->json();
        $this->assertSame('update', $again['mos'][0]['state']);
        $this->assertCount(3, $again['mos'][0]['cabinets']);
        $this->apply($again, edit: ['XB7EV03MP' => ['code' => 'XB7EV03', 'name' => 'PILOT LIGHT GREEN']])->assertOk()->assertJson(['made' => 0, 'updated' => 3]);
        foreach ($units as $u) {
            $this->assertSame('[METSEPM5560] PM5560 Power meter 2.00', $this->names($u, 'ตรวจเช็คสินค้า')[0]);
        }
        $this->assertTrue($first->fresh()->is_completed);
        $this->assertSame(3, Cabinet::where('mo_no', 'WH/MO/00001')->count());
    }

    public function test_an_mo_with_a_cabinet_already_can_get_new_ones_here_numbered_after_it(): void
    {
        $this->apply($this->preview(self::ROWS)->json())->assertOk()->assertJson(['made' => 1]);
        $plan = $this->preview(self::ROWS)->assertOk()->json();
        $this->assertSame('update', $plan['mos'][0]['state']);
        $this->assertCount(4, $plan['mos'][0]['fresh']);

        $this->apply($plan, count: 2, asNew: true)->assertOk()->assertJson(['made' => 2]);
        $units = Cabinet::where('mo_no', 'WH/MO/00001')->orderBy('unit_no')->get();
        $this->assertSame([1, 2, 3], $units->pluck('unit_no')->all());   // the one there became #1
        $this->assertCount(3, $this->names($units[2], 'ตรวจเช็คสินค้า'));
        // its edit form still saves (the number is shared now)
        $this->actingAs($this->admin)->put(route('cabinets.update', $units[0]), ['mo_no' => 'WH/MO/00001', 'cabinet_name' => 'Box A'])->assertSessionHasNoErrors();
    }

    public function test_a_box_line_written_without_its_code_is_taken_over_not_doubled(): void
    {
        $rows = self::ROWS;
        $rows[4][2] = '[ST-1LP1-1 500Wx1500Hx200D] LOAD PANEL SIZE:500Wx1500Hx200D MM.OUTDOOR IP 54 FORM 1';
        $this->assertSame('LOAD PANEL SIZE:500Wx1500Hx200D MM.OUTDOOR IP 54 FORM 1', MoFile::fromXlsx($this->xlsx($rows)->getRealPath())[0]['lines'][3]['name']);

        $this->apply($this->preview(self::ROWS)->json())->assertOk();
        $cabinet = Cabinet::where('mo_no', 'WH/MO/00001')->firstOrFail();
        $build = CabinetSubtask::whereHas('cabinetTask', fn ($q) => $q->where('cabinet_id', $cabinet->id))->where('name', 'like', 'ตรวจสอบแบบผลิต%')->firstOrFail();
        CabinetChecklist::where('cabinet_subtask_id', $build->id)->update(['name' => 'LOAD PANEL SIZE:500Wx1500Hx200D MM.OUTDOOR IP 54 FORM 1 1.00']);   // as older lists have it

        $plan = $this->preview($rows)->assertOk()->json();
        $box = collect($plan['mos'][0]['lines'])->firstWhere('kind', 'body');
        $this->assertSame('match', $box['status']);
        $this->apply($plan)->assertOk()->assertJson(['added' => 0, 'updated' => 1]);
        $this->assertSame(['[ST-1LP1-1 500Wx1500Hx200D] LOAD PANEL SIZE:500Wx1500Hx200D MM.OUTDOOR IP 54 FORM 1 1.00'], $this->names($cabinet, 'ตรวจสอบแบบผลิต'));
    }

    public function test_add_cabinet_makes_several_of_one_mo_numbered_after_the_one_there(): void
    {
        $form = ['mo_no' => 'WH/MO/00009', 'cabinet_name' => 'DB-1', 'cabinet_template_id' => $this->template->id];
        $one = $this->actingAs($this->admin)->post(route('cabinets.store', $this->project), $form + ['unit_count' => 1])->assertSessionHasNoErrors();
        $first = Cabinet::where('mo_no', 'WH/MO/00009')->firstOrFail();
        $one->assertRedirect(route('cabinets.show', $first));
        $this->assertNull($first->unit_no);

        $this->actingAs($this->admin)->post(route('cabinets.store', $this->project), $form + ['unit_count' => 2])
            ->assertSessionHasNoErrors()->assertRedirect(route('projects.show', [$this->project, 'tab' => 'cabinets']));
        $this->assertSame([1, 2, 3], Cabinet::where('mo_no', 'WH/MO/00009')->orderBy('unit_no')->pluck('unit_no')->all());
        $this->assertSame(3, CabinetSubtask::whereHas('cabinetTask.cabinet', fn ($q) => $q->where('mo_no', 'WH/MO/00009'))->where('name', 'like', 'ตรวจเช็คสินค้า%')->count());
        $this->actingAs($this->admin)->post(route('cabinets.store', $this->project), $form + ['unit_count' => 51])->assertSessionHasErrors('unit_count');
    }

    public function test_the_parts_summary_adds_up_by_code_and_counts_what_each_step_has_left(): void
    {
        $this->apply($this->preview(self::ROWS)->json())->assertOk();
        $rows = self::ROWS;
        $rows[1][0] = 'WH/MO/00002';
        $this->apply($this->preview($rows)->json())->assertOk();
        $copy = CabinetChecklist::where('name', 'like', '[XB7EV03MP]%')->whereNotNull('source_checklist_id')
            ->whereHas('subtask', fn ($q) => $q->where('name', 'like', 'รับสินค้า%'))->firstOrFail();
        $this->actingAs($this->admin)->patchJson(route('checklists.toggle', $copy->id), ['is_completed' => true])->assertOk();

        $page = $this->actingAs($this->admin)->get(route('reports.parts'))->assertOk()->assertSee('XB7EV03MP')->assertDontSee('BoxMeterint');
        $codes = collect($page->viewData('r')['codes'])->keyBy('code');
        $this->assertSame('6', $codes['XB7EV03MP']['qty']);
        $this->assertSame(2, $codes['XB7EV03MP']['cabinets']);
        $this->assertSame(['ตรวจเช็คสินค้าตามรายการสั่งซื้อ' => 1, 'รับสินค้าพร้อมจัดเตรียม' => 1, 'ติดตั้งอุปกรณ์' => 2], $codes['XB7EV03MP']['open']);

        $step = $this->actingAs($this->admin)->get(route('reports.parts', ['step' => 'ติดตั้งอุปกรณ์', 'code' => 'XB7EV03MP']))->assertOk()->viewData('r');
        $this->assertCount(2, $step['detail']);
        $qa = Department::create(['name' => 'บัญชี', 'code' => 'AC', 'is_active' => true]);
        $outsider = User::forceCreate(['name' => 'บัญชี', 'email' => 'parts-ac', 'password' => 'secret-pass', 'role' => 'member', 'department_id' => $qa->id, 'is_active' => true]);
        $this->actingAs($outsider)->get(route('reports.parts'))->assertOk()->assertDontSee('XB7EV03MP');   // no work in the project
    }
}
