<?php

namespace App\Services;

use App\Models\AttendanceSyncMonitor;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Records attendance synchronization monitoring states safely.
 *
 * All persistence operations are wrapped in try/catch so monitoring failures
 * never interrupt or fail the main attendance synchronization pipeline.
 */
class AttendanceSyncMonitorService
{
    /**
     * Record that an attendance transaction has been fetched and queued.
     */
    public function markProcessing(
        string $transactionId,
        ?string $empId,
        ?string $empName,
        ?string $eventTime,
        string $remark = 'Attendance record fetched and queued for synchronization.'
    ): void {
        try {
            $monitor = AttendanceSyncMonitor::query()->firstOrNew([
                'transaction_id' => $transactionId,
            ]);

            // Preserve terminal status if a synchronous queue already completed this transaction.
            if ($monitor->exists && in_array($monitor->status, [
                AttendanceSyncMonitor::STATUS_SUCCESS,
                AttendanceSyncMonitor::STATUS_FAILED,
            ], true)) {
                if ($empName !== null && $monitor->emp_name === null) {
                    $monitor->emp_name = $empName;
                    $monitor->save();
                }

                return;
            }

            $monitor->fill([
                'emp_id' => $empId,
                'emp_name' => $empName,
                'attendance_date' => $this->extractAttendanceDate($eventTime),
                'event_time' => $eventTime,
                'status' => AttendanceSyncMonitor::STATUS_PROCESSING,
                'remark' => $this->sanitizeRemark($remark),
                'synced_at' => Carbon::now('Asia/Jakarta'),
            ]);
            $monitor->save();
        } catch (Throwable $e) {
            Log::warning('AttendanceSyncMonitor recording failed', [
                'transaction_id' => $transactionId,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Record that an attendance transaction was synchronized successfully.
     */
    public function markSuccess(
        string $transactionId,
        ?string $empId = null,
        ?string $eventTime = null,
        string $remark = 'Attendance successfully synchronized.'
    ): void {
        $payload = [
            'status' => AttendanceSyncMonitor::STATUS_SUCCESS,
            'remark' => $this->sanitizeRemark($remark),
            'synced_at' => Carbon::now('Asia/Jakarta'),
        ];

        if ($empId !== null) {
            $payload['emp_id'] = $empId;
        }

        if ($eventTime !== null) {
            $payload['event_time'] = $eventTime;
            $payload['attendance_date'] = $this->extractAttendanceDate($eventTime);
        }

        $this->recordSafely($transactionId, $payload, incrementAttempts: true);
    }

    /**
     * Record that an attendance transaction was skipped because it already exists.
     */
    public function markSkipped(
        string $transactionId,
        ?string $empId = null,
        ?string $empName = null,
        ?string $eventTime = null,
        string $remark = 'Existing attendance record detected, skipped.'
    ): void {
        $payload = [
            'status' => AttendanceSyncMonitor::STATUS_SUCCESS,
            'remark' => $this->sanitizeRemark($remark),
            'synced_at' => Carbon::now('Asia/Jakarta'),
        ];

        if ($empId !== null) {
            $payload['emp_id'] = $empId;
        }

        if ($empName !== null) {
            $payload['emp_name'] = $empName;
        }

        if ($eventTime !== null) {
            $payload['event_time'] = $eventTime;
            $payload['attendance_date'] = $this->extractAttendanceDate($eventTime);
        }

        $this->recordSafely($transactionId, $payload, incrementAttempts: false);
    }

    /**
     * Record that an attendance transaction failed during synchronization.
     */
    public function markFailed(
        string $transactionId,
        ?string $empId = null,
        ?string $eventTime = null,
        ?string $rawMessage = null,
        ?int $httpStatus = null
    ): void {
        $payload = [
            'status' => AttendanceSyncMonitor::STATUS_FAILED,
            'remark' => $this->buildFailureRemark($rawMessage, $httpStatus),
            'synced_at' => Carbon::now('Asia/Jakarta'),
        ];

        if ($empId !== null) {
            $payload['emp_id'] = $empId;
        }

        if ($eventTime !== null) {
            $payload['event_time'] = $eventTime;
            $payload['attendance_date'] = $this->extractAttendanceDate($eventTime);
        }

        $this->recordSafely($transactionId, $payload, incrementAttempts: true);
    }

    /**
     * Build a safe, administrator-friendly failure remark without leaking
     * credentials, tokens, SQL statements, or internal server details.
     */
    public function buildFailureRemark(?string $rawMessage, ?int $httpStatus = null): string
    {
        $message = trim((string) $rawMessage);

        if ($message === '') {
            return $httpStatus !== null
                ? "API synchronization failed (HTTP {$httpStatus})."
                : 'Attendance synchronization failed.';
        }

        if (preg_match('/SQLSTATE|PDOException|SELECT\s+|INSERT\s+INTO|UPDATE\s+\w+\s+SET/i', $message)) {
            return 'Database operation failed during synchronization.';
        }

        if (preg_match('/cURL error|Connection refused|Could not resolve host|timed out|ConnectionException/i', $message)) {
            return 'API connection failed.';
        }

        $sanitized = $this->sanitizeRemark($message);

        if ($httpStatus !== null && ! str_contains($sanitized, (string) $httpStatus)) {
            return "API error (HTTP {$httpStatus}): {$sanitized}";
        }

        return $sanitized;
    }

    /**
     * Strip sensitive fragments (credentials, tokens, internal paths) from remarks.
     */
    public function sanitizeRemark(string $remark): string
    {
        // Strip basic auth credentials in URLs (e.g. http://user:pass@host)
        $sanitized = preg_replace('/(https?:\/\/)[^@\s\/]+@/i', '$1[REDACTED]@', $remark) ?? $remark;

        // Strip Bearer / Basic authorization headers or token-like strings
        $sanitized = preg_replace('/(Bearer|Basic)\s+[A-Za-z0-9\-\._~\+\/]+=*/i', '$1 [REDACTED]', $sanitized) ?? $sanitized;

        // Strip common secret key=value patterns
        $sanitized = preg_replace('/(password|passwd|secret|token|api_key|apikey)\s*[:=]\s*\S+/i', '$1=[REDACTED]', $sanitized) ?? $sanitized;

        // Strip absolute server file paths
        $sanitized = preg_replace('/\/var\/www\/[^\s]+/i', '[path]', $sanitized) ?? $sanitized;

        $sanitized = trim(preg_replace('/\s+/', ' ', $sanitized) ?? $sanitized);

        if (mb_strlen($sanitized) > 500) {
            return mb_substr($sanitized, 0, 497).'...';
        }

        return $sanitized !== '' ? $sanitized : 'No additional details available.';
    }

    /**
     * Persist monitoring state without ever throwing to the caller.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function recordSafely(string $transactionId, array $attributes, bool $incrementAttempts): void
    {
        try {
            $monitor = AttendanceSyncMonitor::query()->firstOrNew([
                'transaction_id' => $transactionId,
            ]);

            $monitor->fill($attributes);

            if ($incrementAttempts) {
                $monitor->attempts = (int) $monitor->attempts + 1;
            }

            $monitor->save();
        } catch (Throwable $e) {
            Log::warning('AttendanceSyncMonitor recording failed', [
                'transaction_id' => $transactionId,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Extract Y-m-d date from an event_time string safely.
     */
    protected function extractAttendanceDate(?string $eventTime): ?string
    {
        if (! $eventTime) {
            return null;
        }

        try {
            return Carbon::parse($eventTime)->format('Y-m-d');
        } catch (Throwable) {
            return null;
        }
    }
}
