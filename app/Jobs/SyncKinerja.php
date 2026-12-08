<?php

namespace App\Jobs;

use App\Services\AttendanceSyncMonitorService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends a single attendance record to the Kinerja API and updates sync_history.
 */
class SyncKinerja implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $trx_id;

    public $emp_id;

    public $event_time;

    public $scan_type;

    public $serial;

    /**
     * Create a new job instance.
     */
    public function __construct($trx_id, $emp_id, $event_time, $scan_type, $serial)
    {
        $this->trx_id = $trx_id;
        $this->emp_id = $emp_id;
        $this->event_time = $event_time;
        $this->scan_type = $scan_type;
        $this->serial = $serial;
    }

    /**
     * Execute the job.
     */
    public function handle()
    {
        $dbApp = DB::connection('pgsql');
        $monitor = app(AttendanceSyncMonitorService::class);

        try {
            $response = Http::withBasicAuth(
                config('services.kinerja.username'),
                config('services.kinerja.password')
            )->post(
                config('services.kinerja.url'),
                [
                    'employee_id' => $this->emp_id,
                    'timestamp' => $this->event_time,
                    'scan_type' => $this->scan_type,
                    'serial_number' => $this->serial,
                ]
            );

            if ($response->successful()) {
                $dbApp->table('sync_history')
                    ->where('transaction_id', $this->trx_id)
                    ->update([
                        'status' => true,
                        'err_msg' => null,
                    ]);

                $responseData = $response->json();
                $successRemark = is_array($responseData) && ! empty($responseData['message'])
                    ? (string) $responseData['message']
                    : 'Attendance successfully synchronized.';

                $monitor->markSuccess(
                    (string) $this->trx_id,
                    (string) $this->emp_id,
                    $this->event_time !== null ? (string) $this->event_time : null,
                    $successRemark
                );

                return [
                    'success' => true,
                    'status' => $response->status(),
                    'data' => $responseData,
                ];
            }

            $responseData = $response->json();
            $errorMessage = is_array($responseData) && isset($responseData['message'])
                ? (string) $responseData['message']
                : $response->body();

            $dbApp->table('sync_history')
                ->where('transaction_id', $this->trx_id)
                ->update([
                    'status' => false,
                    'err_msg' => $errorMessage,
                ]);

            $monitor->markFailed(
                (string) $this->trx_id,
                (string) $this->emp_id,
                $this->event_time !== null ? (string) $this->event_time : null,
                $errorMessage,
                $response->status()
            );

            return [
                'success' => false,
                'status' => $response->status(),
                'data' => $responseData,
                'body' => $response->body(),
            ];
        } catch (Throwable $e) {
            Log::error('SyncKinerja Job Error', [
                'transaction_id' => $this->trx_id,
                'employee_id' => $this->emp_id,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            $dbApp->table('sync_history')
                ->where('transaction_id', $this->trx_id)
                ->update([
                    'status' => false,
                    'err_msg' => $e->getMessage(),
                ]);

            $monitor->markFailed(
                (string) $this->trx_id,
                (string) $this->emp_id,
                $this->event_time !== null ? (string) $this->event_time : null,
                $e->getMessage()
            );

            throw $e;
        }
    }
}
