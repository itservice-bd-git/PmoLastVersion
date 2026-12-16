<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AssignmentController;
use App\Http\Controllers\CabinetChecklistController;
use App\Http\Controllers\CabinetController;
use App\Http\Controllers\CabinetPartsController;
use App\Http\Controllers\MoImportController;
use App\Http\Controllers\PartsReportController;
use App\Http\Controllers\CabinetSubtaskController;
use App\Http\Controllers\CabinetTaskController;
use App\Http\Controllers\CabinetTemplateController;
use App\Http\Controllers\CabinetTemplateItemController;
use App\Http\Controllers\ChecklistBulkController;
use App\Http\Controllers\ChecklistEditorController;
use App\Http\Controllers\DailyWorkController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DayNoteController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\DepartmentExportController;
use App\Http\Controllers\DriverLinkController;
use App\Http\Controllers\DriverScheduleController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PlanningController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectDateController;
use App\Http\Controllers\ProjectDeliveryController;
use App\Http\Controllers\ProjectFatController;
use App\Http\Controllers\ProjectTaskController;
use App\Http\Controllers\PushController;
use App\Http\Controllers\Settings\AutomationController;
use App\Http\Controllers\Settings\BoardController;
use App\Http\Controllers\Settings\ChecklistNoticeRuleController;
use App\Http\Controllers\Settings\ChecklistStatusController;
use App\Http\Controllers\Settings\DepartmentController;
use App\Http\Controllers\Settings\FieldController;
use App\Http\Controllers\Settings\JobTypeController;
use App\Http\Controllers\Settings\PermissionController;
use App\Http\Controllers\Settings\ProjectDateReasonController;
use App\Http\Controllers\Settings\SettingsController;
use App\Http\Controllers\Settings\StatusController;
use App\Http\Controllers\Settings\StatusRuleController;
use App\Http\Controllers\Settings\TeamController;
use App\Http\Controllers\Settings\UserController;
use App\Http\Controllers\Settings\VehicleController;
use App\Http\Controllers\StatusReportController;
use App\Http\Controllers\TemplatePairController;
use App\Http\Controllers\TemplateToolsController;
use App\Http\Controllers\TrashController;
use App\Http\Controllers\YearSummaryController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('dashboard');
});

// ลิงก์คนขับ (DriverLinkController): no login - the signed link names the round and who shared it; it works while the round
// is ออกจากโรงงาน
Route::middleware(['signed:relative', 'throttle:20,1'])->group(function () {
    Route::get('drive/{delivery}', [DriverLinkController::class, 'show'])->name('driver.show');
    Route::post('drive/{delivery}', [DriverLinkController::class, 'store'])->name('driver.store');
});

// Real per-user login is required for everything below. A project (or anything in one) opens only for people who see it;
// 'perm:…' = Settings > สิทธิ์การใช้งาน (App\Support\Access).
Route::middleware(['auth', 'project.visible'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->middleware('perm:page.dashboard')->name('dashboard');
    Route::get('reports/production', fn () => redirect()->route('dashboard'));   // รายงานการผลิต was taken out (2026-11-20): an old bookmark lands on the dashboard
    Route::get('reports/ceo', [DashboardController::class, 'report'])->middleware('perm:page.dashboard')->name('reports.ceo');
    Route::middleware('perm:page.today')->group(function () {   // สรุปงาน: the page and the JSON it polls every few seconds
        Route::get('reports/today', [DailyWorkController::class, 'index'])->name('reports.today');
        Route::get('reports/today/data', [DailyWorkController::class, 'data'])->middleware('throttle:120,1')->name('reports.today.data');
        Route::get('reports/projects', [DailyWorkController::class, 'projects'])->name('reports.projects');   // สรุปงานรายโครงการ: its own page
        Route::get('reports/projects/data', [DailyWorkController::class, 'projectsData'])->middleware('throttle:120,1')->name('reports.projects.data');
        Route::get('reports/projects/{project}/one', [DailyWorkController::class, 'projectOne'])->middleware('throttle:120,1')->name('reports.projects.one');   // the dashboard's project panel
        Route::get('reports/projects/{project}/tree', [DailyWorkController::class, 'projectTree'])->middleware('throttle:120,1')->name('reports.projects.tree');
        Route::post('reports/today/acknowledge', [DailyWorkController::class, 'acknowledge'])->middleware('throttle:120,1')->name('reports.today.acknowledge');
        Route::get('reports/year', [YearSummaryController::class, 'index'])->name('reports.year');   // สรุปรายปี (from app/Test, 2026-12-11)
        Route::get('reports/year/project/{project}', [YearSummaryController::class, 'project'])->middleware('throttle:120,1')->name('reports.year.project');
        Route::get('reports/year/cabinet/{cabinet}', [YearSummaryController::class, 'cabinet'])->middleware('throttle:120,1')->name('reports.year.cabinet');
        Route::get('test/year-summary', fn () => redirect()->route('reports.year'));   // the trial's old address
        Route::get('reports/parts', [PartsReportController::class, 'index'])->name('reports.parts');   // สรุปอุปกรณ์ (PartsReport)
    });

    Route::get('projects/export', [ProjectController::class, 'export'])->middleware('perm:page.export')->name('projects.export');
    Route::get('projects/export-cabinets', [ProjectController::class, 'exportCabinets'])->middleware('perm:page.export')->name('projects.export-cabinets');
    Route::post('projects/{project}/follow', [ProjectController::class, 'follow'])->name('projects.follow');   // "ติดตามโครงการ" (anyone who sees it)
    Route::middleware('perm:data.comments')->group(function () {   // the change log and comments
        Route::get('projects/{project}/activity-export', [ActivityLogController::class, 'projectExport'])->middleware('perm:page.export')->name('projects.activity-export');
        Route::get('cabinets/{cabinet}/activity-export', [ActivityLogController::class, 'cabinetExport'])->middleware('perm:page.export')->name('cabinets.activity-export');
        Route::get('projects/{project}/activity-tree', [ActivityLogController::class, 'projectTree'])->name('projects.activity-tree');
        Route::get('cabinets/{cabinet}/activity-tree', [ActivityLogController::class, 'cabinetTree'])->name('cabinets.activity-tree');
        Route::put('activity-logs/{activityLog}', [ActivityLogController::class, 'update'])->name('activity-logs.update');
        Route::post('projects/{project}/notes', [ProjectController::class, 'storeNote'])->name('projects.notes.store');
        Route::post('projects/{project}/comments-seen', [ProjectController::class, 'commentsSeen'])->middleware('throttle:60,1')->name('projects.comments.seen');   // the tab's number goes
        Route::post('cabinets/{cabinet}/notes', [CabinetController::class, 'storeNote'])->name('cabinets.notes.store');
    });

    // "งานแผนกของฉัน" and Planning are ONE page now: the Planning board. The old URL (bookmarks, old notices) lands there.
    Route::get('my-department', fn (Request $r) => redirect()->route('planning.board', $r->only('project')))->name('my-department.index');
    // Trial: the original Avatar Planning page running on PMO data (read-only) - see PlanningController.
    Route::middleware(['perm:page.planning'])->group(function () {
        Route::get('planning', fn (Request $r) => redirect()->route('planning.board', $r->only('project')))->name('planning.index');
        // the original single-file page, kept only as a hidden fallback (not linked anywhere)
        // the old single-file Planning SPA was removed (2026-11): its address goes to the page that replaced it
        Route::get('planning/classic', fn (Request $r) => redirect()->route('planning.board', $r->only('project')))->name('planning.spa');
        Route::get('planning/board', [PlanningController::class, 'board'])->name('planning.board');
        Route::get('planning/data', [PlanningController::class, 'data'])->name('planning.data');
        Route::get('planning/projects/{project}', [PlanningController::class, 'project'])->whereNumber('project')->name('planning.project');
        Route::get('planning/cabinets/{cabinet}', [PlanningController::class, 'cabinet'])->name('planning.cabinet');
        Route::get('planning/work-order', [PlanningController::class, 'workOrder'])->name('planning.work-order');
        Route::post('planning/comment', [PlanningController::class, 'comment'])->middleware(['throttle:60,1', 'perm:data.comments'])->name('planning.comment');
        // หมายเหตุรายวัน: a department's notes for a day (DayNoteController)
        Route::get('planning/day-notes', [DayNoteController::class, 'index'])->name('planning.day-notes.index');
        Route::post('planning/day-notes', [DayNoteController::class, 'store'])->middleware('throttle:60,1')->name('planning.day-notes.store');
        Route::patch('planning/day-notes/{note}', [DayNoteController::class, 'update'])->middleware('throttle:60,1')->name('planning.day-notes.update');
        Route::delete('planning/day-notes/{note}', [DayNoteController::class, 'destroy'])->middleware('throttle:60,1')->name('planning.day-notes.destroy');
        Route::post('planning/sync', [PlanningController::class, 'sync'])->middleware('throttle:240,1')->name('planning.sync');
    });
    Route::get('my-department/export', DepartmentExportController::class)->middleware('perm:page.export')->name('my-department.export');

    Route::get('status-report', [StatusReportController::class, 'show'])->name('status-report.show');
    Route::post('status-report/acknowledge', [StatusReportController::class, 'acknowledge'])->name('status-report.acknowledge');

    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('notifications/feed', [NotificationController::class, 'feed'])->name('notifications.feed');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('notifications/seen', [NotificationController::class, 'seen'])->name('notifications.seen');   // the bell opened: the red number resets
    Route::post('notifications/{id}/ack', [NotificationController::class, 'ack'])->name('notifications.ack');   // "รับทราบ"
    Route::post('notifications/{id}/read', [NotificationController::class, 'read'])->name('notifications.read');

    Route::middleware('can:manage-trash')->group(function () {   // Gate in AppServiceProvider (User::canManageTrash)
        Route::get('trash', [TrashController::class, 'index'])->name('trash.index');
        Route::post('trash/projects/{id}/restore', [TrashController::class, 'restoreProject'])->name('trash.projects.restore');
        Route::post('trash/cabinets/{id}/restore', [TrashController::class, 'restoreCabinet'])->name('trash.cabinets.restore');
        Route::post('trash/tasks/{id}/restore', [TrashController::class, 'restoreTask'])->name('trash.tasks.restore');
        Route::post('trash/subtasks/{id}/restore', [TrashController::class, 'restoreSubtask'])->name('trash.subtasks.restore');
    });

    Route::get('assignments', [AssignmentController::class, 'index'])->middleware('perm:page.assignments')->name('assignments.index');

    // project data and dates: 'pmo' = edit.manage (Admin / Project Manager by default); reading, comments and the department's work stay open
    Route::resource('projects', ProjectController::class)->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'pmo')->middlewareFor('index', 'perm:page.projects');

    // งานครบทุกแผนก: "ปิดโครงการ" from the project page's banner (Completed; the same rules as editing the status)
    Route::post('projects/{project}/complete', [ProjectController::class, 'complete'])->middleware('pmo')->name('projects.complete');
    // work ticked through by someone the tick did not accept it for: closed for its departments in one go
    Route::post('projects/{project}/finish-ticked', [ProjectController::class, 'finishTicked'])->middleware('pmo')->name('projects.finish-ticked');

    // วัน FAT (Admin / PM, checked in the controller): a round per appointment, the latest shows on Planning
    // เลื่อน / แก้วันโครงการ (with a reason; counted rounds): App\Services\ProjectDates
    Route::get('projects/{project}/dates', [ProjectDateController::class, 'form'])->middleware('pmo')->name('projects.dates.form');   // Planning's project window
    Route::post('projects/{project}/dates', [ProjectDateController::class, 'store'])->middleware('pmo')->name('projects.dates.store');
    Route::post('projects/{project}/dates/pending', [ProjectDateController::class, 'pending'])->middleware('pmo')->name('projects.dates.pending');   // รอฝ่ายขายแจ้งกำหนดส่ง: ยกเลิกการรอ
    Route::post('cabinets/{cabinet}/dates', [ProjectDateController::class, 'storeCabinet'])->middleware('pmo')->name('cabinets.dates.store');
    Route::get('projects/{project}/fat', [ProjectFatController::class, 'form'])->name('projects.fats.form');   // Planning's project window
    Route::post('projects/{project}/fats', [ProjectFatController::class, 'store'])->name('projects.fats.store');
    Route::put('project-fats/{fat}', [ProjectFatController::class, 'update'])->name('project-fats.update');
    Route::delete('project-fats/{fat}', [ProjectFatController::class, 'destroy'])->name('project-fats.destroy');
    Route::get('projects/{project}/fat-result', [ProjectFatController::class, 'resultForm'])->name('projects.fats.result-form');   // Planning's project window
    Route::post('project-fats/{fat}/result', [ProjectFatController::class, 'result'])->name('project-fats.result');   // ผล FAT: QC too (edit.fat_result)
    // การจัดส่ง (Admin / PM, checked in the controller): PM sends a round to the delivery department; Planning opens the same window
    Route::get('projects/{project}/delivery', [ProjectDeliveryController::class, 'form'])->name('projects.deliveries.form');
    Route::post('projects/{project}/deliveries', [ProjectDeliveryController::class, 'store'])->name('projects.deliveries.store');
    Route::put('project-deliveries/{delivery}', [ProjectDeliveryController::class, 'update'])->name('project-deliveries.update');
    Route::delete('project-deliveries/{delivery}', [ProjectDeliveryController::class, 'destroy'])->name('project-deliveries.destroy');
    // a round PM runs alone (ลูกค้ามารับเอง, ไม่มีการจัดส่ง): แจ้งเปิดบิล → ส่งมอบเสร็จสิ้น, a step back
    Route::post('project-deliveries/{delivery}/bill', [ProjectDeliveryController::class, 'bill'])->name('project-deliveries.bill');
    Route::post('project-deliveries/{delivery}/handover', [ProjectDeliveryController::class, 'handover'])->name('project-deliveries.handover');
    Route::post('project-deliveries/{delivery}/back', [ProjectDeliveryController::class, 'back'])->name('project-deliveries.back');
    // ตารางงานคนขับ: the drivers' page (Settings > สิทธิ์การใช้งาน; who runs the deliveries has it too) - look only
    Route::get('driver-schedule', [DriverScheduleController::class, 'show'])->middleware('perm:page.driver_schedule')->name('driver.schedule');
    // งานจัดส่ง: the delivery department's page and its steps (App\Services\DeliveryFlow); รถขนส่ง is theirs to keep too
    Route::middleware('perm:edit.delivery')->group(function () {
        $deliveries = DeliveryController::class;
        Route::get('deliveries', [$deliveries, 'index'])->name('deliveries.index');
        Route::post('deliveries/{delivery}/assign', [$deliveries, 'assign'])->name('deliveries.assign');
        Route::post('deliveries/{delivery}/pack', [$deliveries, 'pack'])->name('deliveries.pack');
        Route::post('deliveries/{delivery}/bill', [$deliveries, 'bill'])->name('deliveries.bill');
        Route::post('deliveries/{delivery}/reject', [$deliveries, 'reject'])->name('deliveries.reject');
        Route::post('deliveries/{delivery}/depart', [$deliveries, 'depart'])->name('deliveries.depart');
        Route::post('deliveries/{delivery}/deliver', [$deliveries, 'deliver'])->name('deliveries.deliver');
        Route::post('deliveries/{delivery}/review', [$deliveries, 'review'])->name('deliveries.review');
        Route::post('deliveries/{delivery}/back', [$deliveries, 'back'])->name('deliveries.back');
        $vehicles = VehicleController::class;
        Route::get('settings/vehicles', [$vehicles, 'index'])->name('settings.vehicles.index');
        Route::post('settings/vehicles', [$vehicles, 'store'])->name('settings.vehicles.store');
        Route::put('settings/vehicles/reasons', [$vehicles, 'reasons'])->name('settings.vehicles.reasons');
        Route::put('settings/vehicles/billing', [$vehicles, 'billing'])->name('settings.vehicles.billing');
        Route::put('settings/vehicles/{vehicle}', [$vehicles, 'update'])->name('settings.vehicles.update');
        Route::delete('settings/vehicles/{vehicle}', [$vehicles, 'destroy'])->name('settings.vehicles.destroy');
    });
    Route::patch('projects/{project}/color', [ProjectController::class, 'updateColor'])->name('projects.color');

    Route::post('projects/{project}/tasks', [ProjectTaskController::class, 'store'])->middleware('pmo')->name('project-tasks.store');
    Route::put('project-tasks/{projectTask}', [ProjectTaskController::class, 'update'])->middleware('pmo')->name('project-tasks.update');
    Route::delete('project-tasks/{projectTask}', [ProjectTaskController::class, 'destroy'])->middleware('pmo')->name('project-tasks.destroy');

    Route::post('projects/{project}/cabinets', [CabinetController::class, 'store'])->middleware('pmo')->name('cabinets.store');
    // "สร้างตู้จาก MO": Odoo's MO export → the project's cabinets and their parts lists (MoImport)
    Route::get('projects/{project}/mo-import', [MoImportController::class, 'show'])->middleware('pmo')->name('projects.mo-import');
    Route::post('projects/{project}/mo-import/preview', [MoImportController::class, 'preview'])->middleware('pmo')->name('projects.mo-import.preview');
    Route::post('projects/{project}/mo-import', [MoImportController::class, 'apply'])->middleware('pmo')->name('projects.mo-import.apply');
    Route::post('cabinets/{cabinet}/copy', [CabinetController::class, 'copy'])->middleware('pmo')->name('cabinets.copy');
    Route::get('cabinets/{cabinet}', [CabinetController::class, 'show'])->name('cabinets.show');
    Route::get('cabinets/{cabinet}/checklists-live', [ChecklistEditorController::class, 'live'])->name('cabinets.checklists-live');   // the cabinet page without reloads
    Route::get('cabinets/{cabinet}/parts', [CabinetPartsController::class, 'show'])->name('cabinets.parts');   // the "อุปกรณ์" tab
    Route::get('cabinets/{cabinet}/edit', [CabinetController::class, 'edit'])->middleware('pmo')->name('cabinets.edit');
    Route::put('cabinets/{cabinet}', [CabinetController::class, 'update'])->middleware('pmo')->name('cabinets.update');
    Route::delete('cabinets/{cabinet}', [CabinetController::class, 'destroy'])->middleware('pmo')->name('cabinets.destroy');
    Route::get('cabinets', [CabinetController::class, 'index'])->middleware('perm:page.cabinets')->name('cabinets.index');

    // "+ เพิ่ม Task / Sub Task" on the cabinet page: this cabinet only, the template is never touched
    Route::post('cabinets/{cabinet}/tasks', [CabinetTaskController::class, 'store'])->middleware('pmo')->name('cabinet-tasks.store');
    Route::post('cabinet-tasks/{cabinetTask}/subtasks', [CabinetSubtaskController::class, 'store'])->middleware('pmo')->name('cabinet-subtasks.store');
    Route::put('cabinet-tasks/{cabinetTask}', [CabinetTaskController::class, 'update'])->middleware('pmo')->name('cabinet-tasks.update');
    Route::put('cabinet-subtasks/{cabinetSubtask}/pairs', [TemplatePairController::class, 'updateCabinet'])->name('cabinet-subtasks.pairs');   // "แก้คู่เทียบ" of one cabinet (Admin / PM)
    Route::post('cabinet-subtasks/remind', [CabinetSubtaskController::class, 'remind'])->name('cabinet-subtasks.remind');   // "ทวงถาม" work still รอรับ
    Route::post('cabinet-subtasks/bulk-department', [CabinetSubtaskController::class, 'bulkDepartment'])->name('cabinet-subtasks.bulk-department');   // many at once (cabinet page ticks / a whole step)
    Route::put('cabinet-subtasks/{cabinetSubtask}', [CabinetSubtaskController::class, 'update'])->middleware('pmo')->name('cabinet-subtasks.update');
    Route::delete('cabinet-tasks/{cabinetTask}', [CabinetTaskController::class, 'destroy'])->middleware('pmo')->name('cabinet-tasks.destroy');
    Route::delete('cabinet-subtasks/{cabinetSubtask}', [CabinetSubtaskController::class, 'destroy'])->middleware('pmo')->name('cabinet-subtasks.destroy');
    Route::patch('cabinet-subtasks/{cabinetSubtask}/department', [CabinetSubtaskController::class, 'updateDepartment'])->name('cabinet-subtasks.department');
    Route::post('cabinet-subtasks/{cabinetSubtask}/accept', [CabinetSubtaskController::class, 'accept'])->name('cabinet-subtasks.accept');
    Route::post('cabinet-subtasks/{cabinetSubtask}/reject', [CabinetSubtaskController::class, 'reject'])->name('cabinet-subtasks.reject');   // "ไม่รับงาน" + reason
    Route::post('cabinet-subtasks/{cabinetSubtask}/start', [CabinetSubtaskController::class, 'start'])->name('cabinet-subtasks.start');
    Route::post('cabinet-subtasks/{cabinetSubtask}/complete', [CabinetSubtaskController::class, 'complete'])->name('cabinet-subtasks.complete');

    Route::post('cabinet-subtasks/{cabinetSubtask}/checklists', [CabinetChecklistController::class, 'store'])->name('checklists.store');
    Route::post('cabinet-subtasks/{cabinetSubtask}/copy-checklists', [CabinetChecklistController::class, 'copyChecklists'])->name('checklists.copy');
    Route::patch('checklists/{checklist}/toggle', [CabinetChecklistController::class, 'toggle'])->name('checklists.toggle');
    // the one checklist editor (cabinet page + template page): read the list / its move-copy choices, apply one operation
    Route::get('projects/{project}/checklist-bulk', [ChecklistBulkController::class, 'options'])->middleware('pmo')->name('projects.checklist-bulk.options');
    Route::post('projects/{project}/checklist-bulk', [ChecklistBulkController::class, 'run'])->middleware('pmo')->name('projects.checklist-bulk.run');
    Route::get('checklist-editor/{kind}/{id}', [ChecklistEditorController::class, 'show'])->whereNumber('id')->name('checklist-editor.show');
    Route::post('checklist-editor/{kind}/{id}', [ChecklistEditorController::class, 'apply'])->whereNumber('id')->name('checklist-editor.apply');
    Route::patch('checklists/{checklist}/remark', [CabinetChecklistController::class, 'updateRemark'])->name('checklists.update-remark');
    Route::delete('checklists/{checklist}', [CabinetChecklistController::class, 'destroy'])->name('checklists.destroy');

    Route::middleware('perm:edit.templates')->controller(TemplateToolsController::class)->group(function () {   // template tools
        Route::post('cabinet-templates/import', 'import')->name('cabinet-templates.import');
        Route::get('cabinet-templates/{cabinetTemplate}/export', 'export')->name('cabinet-templates.export');
        Route::post('cabinet-templates/{cabinetTemplate}/duplicate', 'duplicateTemplate')->name('cabinet-templates.duplicate');
        Route::get('cabinet-templates/{cabinetTemplate}/sync', 'syncPreview')->name('cabinet-templates.sync');
        Route::post('cabinet-templates/{cabinetTemplate}/sync', 'syncApply')->name('cabinet-templates.sync.apply');
        Route::post('task-templates/{taskTemplate}/duplicate', 'duplicateTask')->name('task-templates.duplicate');
        Route::post('subtask-templates/{subtaskTemplate}/duplicate', 'duplicateSubtask')->name('subtask-templates.duplicate');
    });
    Route::resource('cabinet-templates', CabinetTemplateController::class)->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'perm:edit.templates')
        ->middlewareFor(['index', 'show'], 'perm:page.templates');
    Route::middleware('perm:edit.templates')->group(function () {   // the template's tasks / sub tasks / checklists
        Route::post('cabinet-templates/{cabinetTemplate}/task-templates', [CabinetTemplateItemController::class, 'storeTask'])->name('task-templates.store');
        Route::patch('task-templates/reorder', [CabinetTemplateItemController::class, 'reorderTasks'])->name('task-templates.reorder');
        Route::put('task-templates/{taskTemplate}', [CabinetTemplateItemController::class, 'updateTask'])->name('task-templates.update');
        Route::delete('task-templates/{taskTemplate}', [CabinetTemplateItemController::class, 'destroyTask'])->name('task-templates.destroy');
        Route::post('task-templates/{taskTemplate}/subtask-templates', [CabinetTemplateItemController::class, 'storeSubtask'])->name('subtask-templates.store');
        Route::patch('subtask-templates/reorder', [CabinetTemplateItemController::class, 'reorderSubtasks'])->name('subtask-templates.reorder');
        Route::put('subtask-templates/{subtaskTemplate}', [CabinetTemplateItemController::class, 'updateSubtask'])->name('subtask-templates.update');
        Route::delete('subtask-templates/{subtaskTemplate}', [CabinetTemplateItemController::class, 'destroySubtask'])->name('subtask-templates.destroy');
        Route::put('subtask-templates/{subtaskTemplate}/pairs', [TemplatePairController::class, 'update'])->name('subtask-templates.pairs');   // "เทียบกับ…"
        Route::post('cabinet-templates/{cabinetTemplate}/pairs/apply', [TemplatePairController::class, 'apply'])->name('cabinet-templates.pairs.apply');
        Route::post('subtask-templates/{subtaskTemplate}/checklist-templates', [CabinetTemplateItemController::class, 'storeChecklist'])->name('checklist-templates.store');
        Route::patch('checklist-templates/reorder', [CabinetTemplateItemController::class, 'reorderChecklists'])->name('checklist-templates.reorder');
        Route::put('checklist-templates/{checklistTemplate}', [CabinetTemplateItemController::class, 'updateChecklist'])->name('checklist-templates.update');
        Route::delete('checklist-templates/{checklistTemplate}', [CabinetTemplateItemController::class, 'destroyChecklist'])->name('checklist-templates.destroy');
    });

    // Settings hub: every tab is admin-only except "การแจ้งเตือน" (your own).
    Route::get('settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::get('settings/notifications', [SettingsController::class, 'editNotifications'])->name('settings.notifications.edit');
    Route::put('settings/notifications', [SettingsController::class, 'updateNotifications'])->name('settings.notifications.update');
    Route::get('settings/rules', [SettingsController::class, 'editRules'])->middleware('admin')->name('settings.rules.edit');
    Route::put('settings/rules', [SettingsController::class, 'updateRules'])->middleware('admin')->name('settings.rules.update');

    Route::middleware('admin')->prefix('settings')->group(function () {
        Route::get('statuses', [StatusController::class, 'index'])->name('settings.statuses.edit');
        Route::put('statuses', [StatusController::class, 'update'])->name('settings.statuses.update');
        Route::post('statuses', [StatusController::class, 'store'])->name('settings.statuses.store');
        Route::delete('statuses/{status}', [StatusController::class, 'destroy'])->name('settings.statuses.destroy');
        Route::patch('statuses/{status}/move', [StatusController::class, 'move'])->name('settings.statuses.move');
        Route::put('statuses/events', [StatusController::class, 'updateEvents'])->name('settings.statuses.events');
        $boards = BoardController::class;
        // สาเหตุการเลื่อน: the reasons a project's dates may be moved for (App\Services\ProjectDates)
        $reasons = ProjectDateReasonController::class;
        Route::get('date-reasons', [$reasons, 'index'])->name('settings.date-reasons.index');
        Route::post('date-reasons', [$reasons, 'store'])->name('settings.date-reasons.store');
        Route::put('date-reasons/{reason}', [$reasons, 'update'])->name('settings.date-reasons.update');
        Route::delete('date-reasons/{reason}', [$reasons, 'destroy'])->name('settings.date-reasons.destroy');
        Route::patch('date-reasons/{reason}/move', [$reasons, 'move'])->name('settings.date-reasons.move');
        // สีสถานะ Checklist: coloured tags a checklist item can carry (App\Services\ChecklistStatuses)
        Route::get('checklist-statuses', [ChecklistStatusController::class, 'index'])->name('settings.checklist-statuses.index');
        Route::post('checklist-statuses', [ChecklistStatusController::class, 'store'])->name('settings.checklist-statuses.store');
        Route::post('checklist-statuses/starter', [ChecklistStatusController::class, 'starter'])->name('settings.checklist-statuses.starter');
        Route::put('checklist-statuses/{status}', [ChecklistStatusController::class, 'update'])->name('settings.checklist-statuses.update');
        Route::delete('checklist-statuses/{status}', [ChecklistStatusController::class, 'destroy'])->name('settings.checklist-statuses.destroy');
        Route::patch('checklist-statuses/{status}/toggle', [ChecklistStatusController::class, 'toggle'])->name('settings.checklist-statuses.toggle');
        Route::patch('checklist-statuses/{status}/move', [ChecklistStatusController::class, 'move'])->name('settings.checklist-statuses.move');
        Route::get('boards', [$boards, 'boards'])->name('settings.boards.index');
        Route::post('boards', [$boards, 'storeBoard'])->name('settings.boards.store');
        Route::put('boards/{board}', [$boards, 'updateBoard'])->name('settings.boards.update');
        Route::delete('boards/{board}', [$boards, 'destroyBoard'])->name('settings.boards.destroy');
        Route::get('labels', [$boards, 'labels'])->name('settings.labels.index');
        Route::post('labels', [$boards, 'storeLabel'])->name('settings.labels.store');
        Route::put('labels/{label}', [$boards, 'updateLabel'])->name('settings.labels.update');
        Route::delete('labels/{label}', [$boards, 'destroyLabel'])->name('settings.labels.destroy');
        $rules = StatusRuleController::class;
        Route::get('status-rules', [$rules, 'index'])->name('settings.status-rules.index');
        Route::post('status-rules', [$rules, 'store'])->name('settings.status-rules.store');
        Route::patch('status-rules/{rule}', [$rules, 'toggle'])->name('settings.status-rules.toggle');
        Route::delete('status-rules/{rule}', [$rules, 'destroy'])->name('settings.status-rules.destroy');
        Route::put('status-rules-locked', [$rules, 'locked'])->name('settings.status-rules.locked');
        Route::get('permissions', [PermissionController::class, 'edit'])->name('settings.permissions.edit');
        Route::put('permissions', [PermissionController::class, 'update'])->name('settings.permissions.update');
        Route::delete('permissions', [PermissionController::class, 'reset'])->name('settings.permissions.reset');
        Route::patch('fields/{field}/chip', [FieldController::class, 'toggleChip'])->name('settings.fields.chip');
        Route::get('fields', [FieldController::class, 'index'])->name('settings.fields.index');
        Route::post('fields', [FieldController::class, 'storeField'])->name('settings.fields.store');
        Route::delete('fields/{field}', [FieldController::class, 'destroyField'])->name('settings.fields.destroy');
        Route::post('fields/{field}/options', [FieldController::class, 'storeOption'])->name('settings.fields.options.store');
        Route::delete('field-options/{option}', [FieldController::class, 'destroyOption'])->name('settings.field-options.destroy');
    });

    // Settings are admin-only: user management in particular can mint admin accounts and reset passwords.
    Route::resource('settings/users', UserController::class)->parameters(['users' => 'user'])->names('settings.users')->except('show')->middleware('admin');
    Route::resource('settings/departments', DepartmentController::class)->parameters(['departments' => 'department'])->names('settings.departments')->only(['index', 'store', 'update', 'destroy'])->middleware('admin');
    // ทีม of a department (the sales department has several), kept on the แผนก page
    Route::middleware('admin')->group(function () {
        Route::post('settings/departments/{department}/teams', [TeamController::class, 'store'])->name('settings.departments.teams.store');
        Route::put('settings/teams/{team}', [TeamController::class, 'update'])->name('settings.teams.update');
        Route::delete('settings/teams/{team}', [TeamController::class, 'destroy'])->name('settings.teams.destroy');
    });
    // Admin-only (checked inside the controller): workflow automation + date-limit rules.
    Route::get('settings/automation', [AutomationController::class, 'index'])->name('settings.automation.index');
    // Settings > แจ้งเตือน Checklist: who hears what when a paired checklist moves (App\Services\ChecklistNoticeRules)
    Route::middleware('admin')->controller(ChecklistNoticeRuleController::class)->group(function () {
        Route::get('settings/notice-rules', 'index')->name('settings.notice-rules.index');
        Route::post('settings/notice-rules', 'store')->name('settings.notice-rules.store');
        Route::put('settings/notice-rules/{rule}', 'update')->name('settings.notice-rules.update');
        Route::delete('settings/notice-rules/{rule}', 'destroy')->name('settings.notice-rules.destroy');
        Route::post('settings/notice-rules/{rule}/test', 'test')->name('settings.notice-rules.test');
    });
    Route::post('settings/automation/rules', [AutomationController::class, 'storeRule'])->name('settings.automation.rules.store');
    Route::patch('settings/automation/rules/{rule}', [AutomationController::class, 'toggleRule'])->name('settings.automation.rules.toggle');
    Route::delete('settings/automation/rules/{rule}', [AutomationController::class, 'destroyRule'])->name('settings.automation.rules.destroy');
    Route::post('settings/automation/date-limits', [AutomationController::class, 'storeLimit'])->name('settings.automation.limits.store');
    Route::patch('settings/automation/date-limits/{limit}', [AutomationController::class, 'toggleLimit'])->name('settings.automation.limits.toggle');
    Route::delete('settings/automation/date-limits/{limit}', [AutomationController::class, 'destroyLimit'])->name('settings.automation.limits.destroy');

    Route::resource('settings/job-types', JobTypeController::class)->parameters(['job-types' => 'jobType'])->names('settings.job-types')->only(['index', 'store', 'update', 'destroy'])->middleware('admin');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('push/subscribe', [PushController::class, 'subscribe'])->name('push.subscribe');
    Route::delete('push/subscribe', [PushController::class, 'unsubscribe'])->name('push.unsubscribe');
    Route::post('push/test', [PushController::class, 'test'])->middleware('throttle:6,1')->name('push.test');
    Route::post('/profile/avatar', [ProfileController::class, 'updateAvatar'])->name('profile.avatar');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
