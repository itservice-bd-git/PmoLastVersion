<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One MO, several cabinets (MoImport, "จำนวนตู้"): they share the MO number and each has its own place in it (#1, #2, #3),
 * its own Tasks, ticks and progress. A cabinet alone on its MO keeps NULL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cabinets', function (Blueprint $table) {
            $table->unsignedSmallInteger('unit_no')->nullable()->after('mo_no');
        });
    }

    public function down(): void
    {
        Schema::table('cabinets', function (Blueprint $table) {
            $table->dropColumn('unit_no');
        });
    }
};
