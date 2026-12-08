<?php

use App\Jobs\SyncKinerja;
use App\Models\AttendanceSyncMonitor;
use App\Services\AttendanceSyncMonitorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

test('monitor service records processing, success, and failed without duplicating on retry', function () {
    $service = app(AttendanceSyncMonitorService::class);

    $service->markProcessing('trx-001', '10000001', 'Budi Santoso', '2026-12-08 08:00:00');

    expect(AttendanceSyncMonitor::query()->count())->toBe(1);
    $record = AttendanceSyncMonitor::query()->where('transaction_id', 'trx-001')->first();
    expect($record->status)->toBe(AttendanceSyncMonitor::STATUS_PROCESSING);
    expect($record->attempts)->toBe(0);

    $service->markFailed('trx-001', '10000001', '2026-12-08 08:00:00', 'cURL error 7: Connection refused');
    $record->refresh();
    expect(AttendanceSyncMonitor::query()->count())->toBe(1);
    expect($record->status)->toBe(AttendanceSyncMonitor::STATUS_FAILED);
    expect($record->remark)->toBe('API connection failed.');
    expect($record->attempts)->toBe(1);

    $service->markSuccess('trx-001', '10000001', '2026-12-08 08:00:00', 'Attendance successfully synchronized.');
    $record->refresh();
    expect(AttendanceSyncMonitor::query()->count())->toBe(1);
    expect($record->status)->toBe(AttendanceSyncMonitor::STATUS_SUCCESS);
    expect($record->attempts)->toBe(2);
});

test('monitor service sanitizes sensitive information from remarks', function () {
    $service = app(AttendanceSyncMonitorService::class);

    expect($service->buildFailureRemark('SQLSTATE[42P01]: Undefined table SELECT * FROM users'))
        ->toBe('Database operation failed during synchronization.');

    $sanitized = $service->sanitizeRemark(
        'Failed calling http://admin:secret123@10.0.0.1/api with Bearer abc.def.ghi at /var/www/KinerjaSync/app/Jobs/SyncKinerja.php'
    );

    expect($sanitized)
        ->not->toContain('secret123')
        ->not->toContain('abc.def.ghi')
        ->not->toContain('/var/www/KinerjaSync');
});

test('monitor service never throws when monitoring table is unavailable', function () {
    Schema::drop('attendance_sync_monitors');

    $service = app(AttendanceSyncMonitorService::class);

    expect(fn () => $service->markProcessing('trx-missing', '10000002', 'Siti', '2026-12-08 08:05:00'))
        ->not->toThrow(Throwable::class);
});

test('sync kinerja job preserves existing behavior and records monitoring status', function () {
    // Point pgsql connection to the in-memory sqlite test database without touching production.
    config([
        'database.connections.pgsql' => config('database.connections.sqlite'),
        'services.kinerja.url' => 'http://kinerja.test/api/attendance',
        'services.kinerja.username' => 'test-user',
        'services.kinerja.password' => 'test-pass',
    ]);
    DB::purge('pgsql');
    DB::connection('pgsql')->setPdo(DB::connection('sqlite')->getPdo());

    DB::connection('pgsql')->table('sync_history')->insert([
        'transaction_id' => 'trx-job-1',
        'emp_id' => '10000010',
        'emp_name' => 'Andi',
        'event_time' => '2026-12-08 08:15:00',
        'status' => false,
        'created_at' => now(),
    ]);

    Http::fake([
        'http://kinerja.test/api/attendance' => Http::sequence()
            ->push(['message' => 'Employee ID not found'], 422)
            ->push(['message' => 'OK'], 200),
    ]);

    // 1. Non-2xx response: returns array (no throw), updates sync_history & monitor to FAILED.
    $job = new SyncKinerja('trx-job-1', '10000010', '2026-12-08 08:15:00', 'finger', 'TDBD251400279');
    $failedResult = $job->handle();

    expect($failedResult['success'])->toBeFalse();
    expect($failedResult['status'])->toBe(422);

    $history = DB::connection('pgsql')->table('sync_history')->where('transaction_id', 'trx-job-1')->first();
    expect((bool) $history->status)->toBeFalse();
    expect($history->err_msg)->toBe('Employee ID not found');

    $monitor = AttendanceSyncMonitor::query()->where('transaction_id', 'trx-job-1')->first();
    expect($monitor)->not->toBeNull();
    expect($monitor->status)->toBe(AttendanceSyncMonitor::STATUS_FAILED);
    expect($monitor->remark)->toContain('Employee ID not found');
    expect($monitor->attempts)->toBe(1);

    // 2. Retry succeeds: updates same monitoring row without duplicating.
    $successResult = $job->handle();
    expect($successResult['success'])->toBeTrue();
    expect($successResult['status'])->toBe(200);

    $monitor->refresh();
    expect(AttendanceSyncMonitor::query()->where('transaction_id', 'trx-job-1')->count())->toBe(1);
    expect($monitor->status)->toBe(AttendanceSyncMonitor::STATUS_SUCCESS);
    expect($monitor->attempts)->toBe(2);
});

test('sync kinerja job rethrows exceptions and marks monitoring failed', function () {
    config([
        'database.connections.pgsql' => config('database.connections.sqlite'),
        'services.kinerja.url' => 'http://kinerja.test/api/attendance',
        'services.kinerja.username' => 'test-user',
        'services.kinerja.password' => 'test-pass',
    ]);
    DB::purge('pgsql');
    DB::connection('pgsql')->setPdo(DB::connection('sqlite')->getPdo());

    DB::connection('pgsql')->table('sync_history')->insert([
        'transaction_id' => 'trx-job-exc',
        'emp_id' => '10000011',
        'emp_name' => 'Rina',
        'event_time' => '2026-12-08 08:20:00',
        'status' => false,
        'created_at' => now(),
    ]);

    Http::fake(function () {
        throw new ConnectionException('cURL error 7: Failed to connect');
    });

    $job = new SyncKinerja('trx-job-exc', '10000011', '2026-12-08 08:20:00', 'finger', 'TDBD251400279');

    expect(fn () => $job->handle())->toThrow(ConnectionException::class);

    $monitor = AttendanceSyncMonitor::query()->where('transaction_id', 'trx-job-exc')->first();
    expect($monitor)->not->toBeNull();
    expect($monitor->status)->toBe(AttendanceSyncMonitor::STATUS_FAILED);
    expect($monitor->remark)->toBe('API connection failed.');
});

test('monitoring dashboard renders summary, filters, search, and pagination', function () {
    AttendanceSyncMonitor::query()->create([
        'transaction_id' => 'trx-dash-1',
        'emp_id' => '10000101',
        'emp_name' => 'Ahmad Fauzi',
        'attendance_date' => '2026-12-07',
        'event_time' => '2026-12-07 07:55:00',
        'status' => AttendanceSyncMonitor::STATUS_SUCCESS,
        'remark' => 'Attendance successfully synchronized.',
        'synced_at' => '2026-12-07 07:56:00',
    ]);

    AttendanceSyncMonitor::query()->create([
        'transaction_id' => 'trx-dash-2',
        'emp_id' => '10000102',
        'emp_name' => 'Dewi Lestari',
        'attendance_date' => '2026-12-08',
        'event_time' => '2026-12-08 08:05:00',
        'status' => AttendanceSyncMonitor::STATUS_FAILED,
        'remark' => 'API connection failed.',
        'synced_at' => '2026-12-08 08:06:00',
    ]);

    AttendanceSyncMonitor::query()->create([
        'transaction_id' => 'trx-dash-3',
        'emp_id' => '10000103',
        'emp_name' => 'Citra Kirana',
        'attendance_date' => '2026-12-08',
        'event_time' => '2026-12-08 08:10:00',
        'status' => AttendanceSyncMonitor::STATUS_PROCESSING,
        'remark' => 'Attendance record fetched and queued for synchronization.',
        'synced_at' => '2026-12-08 08:10:10',
    ]);

    $response = $this->get(route('monitoring.attendance-sync.index'));
    $response->assertOk()
        ->assertSee('Attendance Sync Monitoring')
        ->assertSee('Ahmad Fauzi')
        ->assertSee('Dewi Lestari')
        ->assertSee('Citra Kirana');

    $filtered = $this->get(route('monitoring.attendance-sync.index', [
        'status' => 'FAILED',
        'date_from' => '2026-12-08',
        'search' => 'Dewi',
    ]));

    $filtered->assertOk()
        ->assertSee('Dewi Lestari')
        ->assertSee('API connection failed.')
        ->assertDontSee('Ahmad Fauzi')
        ->assertDontSee('Citra Kirana');
});

test('monitoring dashboard falls back safely to sync_history when monitor table is not migrated', function () {
    Schema::drop('attendance_sync_monitors');

    DB::table('sync_history')->insert([
        'transaction_id' => 'trx-hist-1',
        'emp_id' => '10000201',
        'emp_name' => 'Hendra Wijaya',
        'event_time' => '2026-12-08 07:45:00',
        'status' => true,
        'created_at' => '2026-12-08 07:46:00',
    ]);

    $response = $this->get(route('monitoring.attendance-sync.index'));
    $response->assertOk()
        ->assertSee('Hendra Wijaya')
        ->assertSee('Attendance successfully synchronized.')
        ->assertSee('attendance_sync_monitors');
});
