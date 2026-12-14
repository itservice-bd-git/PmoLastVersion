<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A round PM runs alone (ลูกค้ามารับเอง, ไม่มีการจัดส่ง): it skips the delivery department - PM marks แจ้งเปิดบิล and
 * ส่งมอบเสร็จสิ้น on the project page. Rounds sent before this (a pickup already on the delivery department's list) keep
 * pm_run off and go on there.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_deliveries', function (Blueprint $table) {
            $table->boolean('pm_run')->default(false)->after('method');
        });
    }

    public function down(): void
    {
        Schema::table('project_deliveries', fn (Blueprint $table) => $table->dropColumn('pm_run'));
    }
};
