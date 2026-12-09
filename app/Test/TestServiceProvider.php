<?php

namespace App\Test;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * หน้าทดลอง (app/Test): pages tried out before they join the app's own folders. Each lives in a folder of its own
 * (controller, service, view together) and opens under /test/... on a local copy (APP_ENV=local, and the tests); a page
 * in ON_SERVER opens on the server too, for a trial there (needs the folder uploaded). See app/Test/README.md.
 */
class TestServiceProvider extends ServiceProvider
{
    /** pages tried on the server as well (8/12/2569: สรุปรายปี, ยอดขาย + การ์ดรายเดือน) */
    private const ON_SERVER = ['year-summary'];

    public function boot(): void
    {
        if (! $this->app->environment(['local', 'testing']) && ! in_array('year-summary', self::ON_SERVER, true)) {
            return;
        }

        $this->loadViewsFrom(__DIR__.'/YearSummary/views', 'test-year');

        Route::middleware(['web', 'auth', 'project.visible', 'perm:page.today'])->prefix('test')->name('test.')->group(function () {
            Route::get('year-summary', [YearSummary\YearSummaryController::class, 'index'])->name('year-summary');
            Route::get('year-summary/project/{project}', [YearSummary\YearSummaryController::class, 'project'])->middleware('throttle:120,1')->name('year-summary.project');
            Route::get('year-summary/cabinet/{cabinet}', [YearSummary\YearSummaryController::class, 'cabinet'])->middleware('throttle:120,1')->name('year-summary.cabinet');
        });
    }
}
