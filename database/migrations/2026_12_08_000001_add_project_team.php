<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ทีม of a project: chosen on the project form (in place of ticking the sales people), and the team's people follow it.
 * Until now a project's team was its sales person's (users.team_id through projects.sales_person_id); those are
 * copied over here so the projects keep the team they showed. sales_person / sales_person_id stay as they were.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->foreignId('team_id')->nullable()->after('sales_person')->constrained('teams')->nullOnDelete();
        });

        DB::statement('UPDATE projects SET team_id = (SELECT users.team_id FROM users WHERE users.id = projects.sales_person_id)
            WHERE sales_person_id IS NOT NULL');
    }

    public function down(): void
    {
        Schema::table('projects', fn (Blueprint $table) => $table->dropConstrainedForeignId('team_id'));
    }
};
