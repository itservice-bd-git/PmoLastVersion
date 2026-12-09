<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The two indexes activity_logs was created with (2026_09_15_000001) went missing when the tables were rebuilt as
 * InnoDB (the 2026_11_18 full-database SQL has neither), so every read by item - who last wrote a remark on the planning
 * board, a cabinet's or project's history - scanned the whole table. Put back only where missing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            if (! Schema::hasIndex('activity_logs', ['loggable_type', 'loggable_id'])) {
                $table->index(['loggable_type', 'loggable_id']);
            }
            if (! Schema::hasIndex('activity_logs', ['project_id', 'created_at'])) {
                $table->index(['project_id', 'created_at']);
            }
        });
    }

    public function down(): void
    {
        // they belong to the table (its create migration has them): nothing to take back
    }
};
