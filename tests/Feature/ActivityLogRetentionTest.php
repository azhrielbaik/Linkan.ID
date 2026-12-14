<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ActivityLogRetentionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Dedicated in-memory connection: never migrate or delete application data.
        config(['database.connections.retention_test' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]]);
        DB::setDefaultConnection('retention_test');
        Schema::create('users', function (Blueprint $table) {
            $table->id();
        });
        (require database_path('migrations/2026_08_20_043900_create_activity_logs_table.php'))->up();
        Log::spy();
        $this->travelTo(Carbon::parse('2026-12-14 19:00:00', 'UTC'));
    }

    public function test_cleanup_keeps_boundary_and_recent_logs_and_records_deletion(): void
    {
        $cutoff = now()->subDays(30);
        $oldId = $this->insertLog($cutoff->copy()->subSecond());
        $boundaryId = $this->insertLog($cutoff);
        $recentId = $this->insertLog(now()->subDays(29));

        $this->artisan('activity-logs:prune', ['days' => 30])->assertSuccessful();

        $this->assertNull(ActivityLog::find($oldId));
        $this->assertNotNull(ActivityLog::find($boundaryId));
        $this->assertNotNull(ActivityLog::find($recentId));
        $audit = ActivityLog::where('action', 'auto_cleanup_logs')->sole();
        $this->assertSame(1, $audit->properties['deleted_count']);
        $this->assertSame(30, $audit->properties['retention_days']);

        // Re-running at the same time must not delete retained logs or add empty audits.
        $this->artisan('activity-logs:prune', ['days' => 30])->assertSuccessful();
        $this->assertSame(3, ActivityLog::count());
    }

    public function test_cleanup_with_no_expired_logs_preserves_all_data(): void
    {
        $id = $this->insertLog(now());

        $this->artisan('activity-logs:prune')->assertSuccessful();

        $this->assertSame([$id], ActivityLog::pluck('id')->all());
    }

    public function test_cleanup_is_due_at_two_am_wib_even_when_app_uses_utc(): void
    {
        config(['app.timezone' => 'UTC']);
        $events = collect(app(Schedule::class)->events())->filter(
            fn ($event) => str_contains($event->command ?? '', 'activity-logs:prune')
        );
        $this->assertCount(1, $events);
        $event = $events->first();
        $this->assertTrue($event->withoutOverlapping);
        $this->assertTrue($event->isDue(app())); // 19:00 UTC = 02:00 WIB next day.

        $this->travelTo(Carbon::parse('2026-12-15 02:00:00', 'UTC'));
        $this->assertFalse($event->isDue(app()));
        $this->travelTo(Carbon::parse('2026-12-15 19:00:00', 'UTC'));
        $this->assertTrue($event->isDue(app()));
    }

    private function insertLog(Carbon $createdAt): int
    {
        return DB::table('activity_logs')->insertGetId([
            'action' => 'user_login',
            'description' => 'Retention test fixture',
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        DB::purge('retention_test');
        parent::tearDown();
    }
}
