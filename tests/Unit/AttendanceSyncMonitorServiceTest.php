<?php

use App\Models\AttendanceSyncMonitor;
use App\Services\AttendanceSyncMonitorService;

test('available statuses include success, failed, and processing', function () {
    expect(AttendanceSyncMonitor::availableStatuses())->toBe([
        AttendanceSyncMonitor::STATUS_SUCCESS,
        AttendanceSyncMonitor::STATUS_FAILED,
        AttendanceSyncMonitor::STATUS_PROCESSING,
    ]);
});

test('buildFailureRemark maps SQL and connection errors to safe messages', function () {
    $service = new AttendanceSyncMonitorService;

    expect($service->buildFailureRemark('SQLSTATE[42P01]: Undefined table SELECT * FROM users'))
        ->toBe('Database operation failed during synchronization.');

    expect($service->buildFailureRemark('cURL error 7: Failed to connect to host'))
        ->toBe('API connection failed.');

    expect($service->buildFailureRemark('', 503))
        ->toBe('API synchronization failed (HTTP 503).');

    expect($service->buildFailureRemark('Employee ID not found', 422))
        ->toBe('API error (HTTP 422): Employee ID not found');
});

test('sanitizeRemark strips credentials, tokens, and server paths', function () {
    $service = new AttendanceSyncMonitorService;

    $raw = 'Error at http://admin:supersecret@10.0.0.1/api Authorization: Bearer eyJhbGciOiJIUzI1NiJ9 password=my_pass /var/www/KinerjaSync/app/Jobs/SyncKinerja.php';
    $sanitized = $service->sanitizeRemark($raw);

    expect($sanitized)
        ->not->toContain('supersecret')
        ->not->toContain('eyJhbGciOiJIUzI1NiJ9')
        ->not->toContain('my_pass')
        ->not->toContain('/var/www/KinerjaSync');
});
