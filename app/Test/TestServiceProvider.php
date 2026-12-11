<?php

namespace App\Test;

use Illuminate\Support\ServiceProvider;

/**
 * หน้าทดลอง (app/Test): pages tried out before they join the app's own folders. Each lives in a folder of its own
 * (controller, service, view together) and opens under /test/... on a local copy (APP_ENV=local, and the tests); a page
 * in ON_SERVER opens on the server too, for a trial there (needs the folder uploaded). See app/Test/README.md.
 * None at the moment: สรุปรายปี moved to /reports/year (2026-12-11).
 */
class TestServiceProvider extends ServiceProvider
{
    /** pages tried on the server as well */
    private const ON_SERVER = [];

    public function boot(): void
    {
        if (! $this->app->environment(['local', 'testing']) && ! self::ON_SERVER) {
            return;
        }
        // a page on trial: $this->loadViewsFrom(__DIR__.'/<Folder>/views', 'test-…') and its routes under /test here
    }
}
