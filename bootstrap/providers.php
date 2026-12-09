<?php

use App\Providers\AppServiceProvider;
use App\Test\TestServiceProvider;

return [
    AppServiceProvider::class,
    // หน้าทดลอง (app/Test): opens only on a local copy; without the folder (the server) nothing is loaded
    ...(class_exists(TestServiceProvider::class) ? [TestServiceProvider::class] : []),
];
