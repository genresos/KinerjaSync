<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Tracks synchronization status and sanitized remarks for attendance records.
 */
class AttendanceSyncMonitor extends Model
{
    public const STATUS_PROCESSING = 'PROCESSING';

    public const STATUS_SUCCESS = 'SUCCESS';

    public const STATUS_FAILED = 'FAILED';

    protected $table = 'attendance_sync_monitors';

    protected $fillable = [
        'transaction_id',
        'emp_id',
        'emp_name',
        'attendance_date',
        'event_time',
        'status',
        'remark',
        'attempts',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'attendance_date' => 'date',
            'event_time' => 'datetime',
            'synced_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    /**
     * Filter records by monitoring status.
     */
    public function scopeStatus(Builder $query, ?string $status): Builder
    {
        if ($status && in_array($status, self::availableStatuses(), true)) {
            $query->where('status', $status);
        }

        return $query;
    }

    /**
     * Filter records by attendance date range.
     */
    public function scopeDateRange(Builder $query, ?string $dateFrom, ?string $dateTo): Builder
    {
        if ($dateFrom) {
            $query->whereDate('attendance_date', '>=', $dateFrom);
        }

        if ($dateTo) {
            $query->whereDate('attendance_date', '<=', $dateTo);
        }

        return $query;
    }

    /**
     * Search records by employee ID or employee name.
     */
    public function scopeSearch(Builder $query, ?string $keyword): Builder
    {
        $keyword = trim((string) $keyword);

        if ($keyword !== '') {
            $query->where(function (Builder $subQuery) use ($keyword) {
                $subQuery->where('emp_id', 'like', "%{$keyword}%")
                    ->orWhere('emp_name', 'like', "%{$keyword}%");
            });
        }

        return $query;
    }

    /**
     * @return array<int, string>
     */
    public static function availableStatuses(): array
    {
        return [
            self::STATUS_SUCCESS,
            self::STATUS_FAILED,
            self::STATUS_PROCESSING,
        ];
    }
}
