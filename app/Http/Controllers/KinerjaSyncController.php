<?php

namespace App\Http\Controllers;

use App\Jobs\SyncKinerja;
use App\Services\AttendanceSyncMonitorService;
use Carbon\Carbon;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Handles fetching fingerprint attendance records from ZKBio and dispatching sync jobs.
 */
class KinerjaSyncController extends Controller
{
    private const MAX_EXECUTION_TIME_SECONDS = 1200;

    private const ZKBIO_DEVICE_ID = '402880d09f422d61019f845c775d5ea1';

    private const MIN_EMPLOYEE_PIN = 10000000;

    private const DEFAULT_SCAN_TYPE = 'finger';

    private const DEFAULT_DEVICE_SERIAL = 'TDBD251400279';

    private const JOB_DELAY_SECONDS = 20;

    /**
     * Default entry route handler.
     */
    public static function main()
    {
    }

    /**
     * Fetch unsynchronized attendance records from ZKBio and queue SyncKinerja jobs.
     */
    public static function FetchAttendance(): JsonResponse
    {
        ini_set('max_execution_time', self::MAX_EXECUTION_TIME_SECONDS);

        $date = date('Y-m-d', strtotime('+1 days'));
        $prevDate = date('Y-m-d', strtotime('-1 days'));

        $dbApp = DB::connection('pgsql');
        $dbZkbio = DB::connection('zkbio');

        $dataFetched = self::getFetchedTransactionIds($dbApp, $prevDate, $date);
        $fingerData = self::getFingerprintTransactions($dbZkbio, $dataFetched, $prevDate, $date);

        try {
            $dbApp->beginTransaction();

            foreach ($fingerData as $item) {
                $dbApp->table('sync_history')->insert([
                    'transaction_id' => $item->id,
                    'emp_id' => $item->pin,
                    'emp_name' => $item->name,
                    'event_time' => $item->event_time,
                    'created_at' => Carbon::now('Asia/Jakarta')->format('Y-m-d H:i:s'),
                ]);

                try {
                    dispatch(new SyncKinerja(
                        $item->id,
                        $item->pin,
                        $item->event_time,
                        self::DEFAULT_SCAN_TYPE,
                        self::DEFAULT_DEVICE_SERIAL
                    ))->delay(now()->addSeconds(self::JOB_DELAY_SECONDS));
                } catch (Throwable $e) {
                    Log::error('SyncKinerja Dispatch Error', [
                        'transaction_id' => $item->id,
                        'employee_id' => $item->pin,
                        'message' => $e->getMessage(),
                        'file' => $e->getFile(),
                        'line' => $e->getLine(),
                    ]);
                }
            }

            $dbApp->commit();

            // Record monitoring state after commit so monitoring never aborts the main DB transaction.
            $monitor = app(AttendanceSyncMonitorService::class);
            foreach ($fingerData as $item) {
                $monitor->markProcessing(
                    (string) $item->id,
                    (string) $item->pin,
                    $item->name !== null ? (string) $item->name : null,
                    $item->event_time !== null ? (string) $item->event_time : null
                );
            }

            return response()->json([
                'success' => true,
                'total_sync' => count($fingerData),
            ]);
        } catch (Throwable $e) {
            if ($dbApp->transactionLevel() > 0) {
                $dbApp->rollBack();
            }

            Log::error('SYNC ERROR', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Retrieve transaction IDs already recorded in sync_history within the date window.
     *
     * @return array<int, string>
     */
    private static function getFetchedTransactionIds(
        ConnectionInterface $dbApp,
        string $prevDate,
        string $date
    ): array {
        return $dbApp
            ->table('sync_history')
            ->whereBetween(
                DB::raw('DATE(created_at)'),
                [$prevDate, $date]
            )
            ->pluck('transaction_id')
            ->toArray();
    }

    /**
     * Retrieve attendance transactions from ZKBio that have not been fetched yet.
     *
     * @param  array<int, string>  $dataFetched
     */
    private static function getFingerprintTransactions(
        ConnectionInterface $dbZkbio,
        array $dataFetched,
        string $prevDate,
        string $date
    ): Collection {
        return $dbZkbio
            ->table('acc_transaction as trx')
            ->select(
                'trx.id',
                'trx.pin',
                'trx.event_time',
                'trx.name'
            )
            ->where('trx.dev_id', self::ZKBIO_DEVICE_ID)
            ->where('trx.pin', '>', self::MIN_EMPLOYEE_PIN)
            ->whereNotIn('trx.id', $dataFetched)
            ->whereBetween(
                DB::raw('DATE(trx.event_time)'),
                [$prevDate, $date]
            )
            ->orderBy('trx.id', 'asc')
            ->get();
    }

    /**
     * Show manual attendance entry form.
     */
    public function create()
    {
        return view('attendance.create');
    }

    /**
     * Store a manual attendance transaction into ZKBio.
     */
    public function store(Request $request)
    {
        $request->validate([
            'kode' => 'required|string|max:255',
            'id' => 'required|integer',
            'tanggal' => 'required|date_format:Y-m-d',
            'jam' => 'required|date_format:H:i',
        ]);

        // Tanggal dari input form
        $date = $request->tanggal;

        $randomNumber = rand(10, 59);
        $formattedDateTime = $date.' '.$request->jam.":$randomNumber".Carbon::now('Asia/Jakarta')->format('.v');

        $dbZkbio = DB::connection('zkbio');
        $log = $dbZkbio->table('acc_transaction')
            ->where('dev_id', self::ZKBIO_DEVICE_ID)
            ->orderBy('create_time', 'desc')
            ->first();

        $data = (array) $dbZkbio->table('acc_transaction')
            ->where('dev_id', self::ZKBIO_DEVICE_ID)
            ->where('pin', $request->id)
            ->orderBy('create_time', 'desc')
            ->first();

        if ($request->kode != 100912) {
            return redirect()->route('attendance.create')->with('error', 'Kodenya salah bossku!');
        }

        $userinfo = $data['pin'];
        $panggilan = explode(' ', $data['name'])[0];

        if (empty($userinfo)) {
            return redirect()->route('attendance.create')->with('error', 'ID salah bossku!');
        }

        if ($data) {
            $dbZkbio->beginTransaction();
            try {
                // Override field yang ingin diubah
                $data['id'] = bin2hex(random_bytes(16)); // sesuaikan jika ID bukan UUID
                $data['create_time'] = $formattedDateTime;
                $data['update_time'] = $formattedDateTime;
                $data['event_time'] = Carbon::parse($formattedDateTime)->format('Y-m-d H:i:s');
                $data['log_id'] = $log->log_id + 1;
                $data['unique_key'] = self::DEFAULT_DEVICE_SERIAL.'_673_'.time();

                $dbZkbio->table('acc_transaction')->insert($data);
                $dbZkbio->commit();

                return redirect()->route('attendance.create')->with('success', "Mantap Bang $panggilan");
            } catch (Throwable $e) {
                // Rollback Transaction
                return $e;
                $dbZkbio->rollback();
            }
        }
    }
}
