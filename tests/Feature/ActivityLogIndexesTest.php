<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** activity_logs is read by item (remark authors on the planning board, a cabinet's / project's history): its indexes are there. */
class ActivityLogIndexesTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_logs_has_its_indexes(): void
    {
        $this->assertTrue(Schema::hasIndex('activity_logs', ['loggable_type', 'loggable_id']));
        $this->assertTrue(Schema::hasIndex('activity_logs', ['project_id', 'created_at']));
    }
}
