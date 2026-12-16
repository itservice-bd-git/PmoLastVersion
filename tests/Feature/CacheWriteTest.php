<?php

namespace Tests\Feature;

use App\Support\CacheWrite;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

class CacheWriteTest extends TestCase
{
    public function test_many_entries_go_in_batches(): void
    {
        $big = str_repeat('x', 150000);
        Cache::spy();
        CacheWrite::many(['a' => $big, 'b' => $big, 'c' => 'small', 'd' => $big], 60);

        // a + b pass BATCH_BYTES: a alone, then b + c, then d alone
        Cache::shouldHaveReceived('put')->with('a', $big, 60)->once();
        Cache::shouldHaveReceived('putMany')->with(['b' => $big, 'c' => 'small'], 60)->once();
        Cache::shouldHaveReceived('put')->with('d', $big, 60)->once();
    }

    public function test_a_failed_write_is_logged_not_thrown(): void
    {
        Cache::shouldReceive('put')->andThrow(new RuntimeException("Got a packet bigger than 'max_allowed_packet' bytes"));
        Log::shouldReceive('warning')->once()->withArgs(fn ($m) => str_contains($m, 'pc:planning:1:main:9'));

        CacheWrite::one('pc:planning:1:main:9', ['v' => 1], 60);
        $this->assertTrue(true);
    }
}
