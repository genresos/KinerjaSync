<?php

namespace App\Http\Controllers;

use App\Models\AttendanceSyncMonitor;
use App\Services\AttendanceSyncMonitorService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Displays the attendance synchronization monitoring dashboard.
 */
class AttendanceSyncMonitoringController extends Controller
{
    private const PER_PAGE = 25;

    /**
     * Display monitoring summary counts and paginated attendance sync details.
     */
    public function index(Request $request, AttendanceSyncMonitorService $monitorService): View
    {
        $validated = $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'status' => ['nullable', 'string', 'in:SUCCESS,FAILED,PROCESSING'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $dateFrom = $validated['date_from'] ?? null;
        $dateTo = $validated['date_to'] ?? null;
        $status = $validated['status'] ?? null;
        $search = $validated['search'] ?? null;

        $usesMonitorTable = Schema::hasTable('attendance_sync_monitors');

        if ($usesMonitorTable) {
            [$summary, $records] = $this->queryMonitorTable($dateFrom, $dateTo, $status, $search);
        } else {
            [$summary, $records] = $this->querySyncHistoryFallback($dateFrom, $dateTo, $status, $search, $monitorService);
        }

        return view('monitoring.attendance-sync', [
            'summary' => $summary,
            'records' => $records,
            'usesMonitorTable' => $usesMonitorTable,
            'filters' => [
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'status' => $status,
                'search' => $search,
            ],
            'statuses' => AttendanceSyncMonitor::availableStatuses(),
        ]);
    }

    /**
     * Query summary and paginated records from the dedicated attendance_sync_monitors table.
     *
     * @return array{0: array<string, int>, 1: LengthAwarePaginator}
     */
    private function queryMonitorTable(
        ?string $dateFrom,
        ?string $dateTo,
        ?string $status,
        ?string $search
    ): array {
        $baseQuery = AttendanceSyncMonitor::query()
            ->dateRange($dateFrom, $dateTo)
            ->search($search);

        $counts = (clone $baseQuery)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $summary = [
            'success' => (int) ($counts[AttendanceSyncMonitor::STATUS_SUCCESS] ?? 0),
            'failed' => (int) ($counts[AttendanceSyncMonitor::STATUS_FAILED] ?? 0),
            'processing' => (int) ($counts[AttendanceSyncMonitor::STATUS_PROCESSING] ?? 0),
        ];
        $summary['total'] = $summary['success'] + $summary['failed'] + $summary['processing'];

        $records = (clone $baseQuery)
            ->status($status)
            ->orderByDesc('synced_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return [$summary, $records];
    }

    /**
     * Read-only fallback to sync_history when the additive monitoring migration has not been run yet.
     *
     * @return array{0: array<string, int>, 1: LengthAwarePaginator}
     */
    private function querySyncHistoryFallback(
        ?string $dateFrom,
        ?string $dateTo,
        ?string $status,
        ?string $search,
        AttendanceSyncMonitorService $monitorService
    ): array {
        $baseQuery = DB::table('sync_history');

        if ($dateFrom) {
            $baseQuery->whereDate('event_time', '>=', $dateFrom);
        }

        if ($dateTo) {
            $baseQuery->whereDate('event_time', '<=', $dateTo);
        }

        $keyword = trim((string) $search);
        if ($keyword !== '') {
            $baseQuery->where(function ($subQuery) use ($keyword) {
                $subQuery->where('emp_id', 'like', "%{$keyword}%")
                    ->orWhere('emp_name', 'like', "%{$keyword}%");
            });
        }

        $successCount = (clone $baseQuery)->where('status', true)->count();
        $failedCount = (clone $baseQuery)->where('status', false)->count();

        $summary = [
            'success' => $successCount,
            'failed' => $failedCount,
            'processing' => 0,
            'total' => $successCount + $failedCount,
        ];

        $filteredQuery = clone $baseQuery;

        if ($status === AttendanceSyncMonitor::STATUS_SUCCESS) {
            $filteredQuery->where('status', true);
        } elseif ($status === AttendanceSyncMonitor::STATUS_FAILED) {
            $filteredQuery->where('status', false);
        } elseif ($status === AttendanceSyncMonitor::STATUS_PROCESSING) {
            $filteredQuery->whereRaw('1 = 0');
        }

        $records = $filteredQuery
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $records->through(function (object $row) use ($monitorService): object {
            $eventTime = $row->event_time ? Carbon::parse($row->event_time) : null;
            $syncTime = $row->updated_at
                ? Carbon::parse($row->updated_at)
                : ($row->created_at ? Carbon::parse($row->created_at) : null);

            $isSuccess = (bool) $row->status;

            return (object) [
                'transaction_id' => $row->transaction_id,
                'attendance_date' => $eventTime,
                'emp_id' => $row->emp_id,
                'emp_name' => $row->emp_name,
                'event_time' => $eventTime,
                'status' => $isSuccess ? AttendanceSyncMonitor::STATUS_SUCCESS : AttendanceSyncMonitor::STATUS_FAILED,
                'remark' => $isSuccess
                    ? 'Attendance successfully synchronized.'
                    : $monitorService->buildFailureRemark($row->err_msg),
                'synced_at' => $syncTime,
                'attempts' => null,
            ];
        });

        return [$summary, $records];
    }
}
