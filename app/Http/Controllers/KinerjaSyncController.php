<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use App\Jobs\SyncKinerja;

class KinerjaSyncController extends Controller
{
    public static function main() {
    }

    public static function FetchAttendance()
    {
        ini_set('max_execution_time', 1200);

        $date = date('Y-m-d', strtotime("+1 days"));
        $prev_date = date('Y-m-d', strtotime("-1 days"));

        $dbApp = DB::connection('pgsql');
        $dbZkbio = DB::connection('zkbio');

        // Ambil ID transaksi yang sudah pernah fetch
        $dataFetched = $dbApp
            ->table('sync_history')
            ->whereBetween(
                DB::raw('DATE(created_at)'),
                [$prev_date, $date]
            )
            ->pluck('transaction_id')
            ->toArray();

        // Ambil transaksi dari mesin fingerprint
        $finger_data = $dbZkbio
            ->table('acc_transaction as trx')
            ->select(
                'trx.id',
                'trx.pin',
                'trx.event_time',
                'trx.name'
            )
            // ->where('trx.id', '402880d09f85019c019f8c93c12c2064') // untuk test
            ->where('trx.dev_id', '402880d09f422d61019f845c775d5ea1')
            ->where('trx.pin', '>', 10000000)
            ->whereNotIn('trx.id', $dataFetched)
            ->whereBetween(
                DB::raw('DATE(trx.event_time)'),
                [$prev_date, $date]
            )
            ->orderBy('trx.id', 'asc')
            ->get();

        try {

            $dbApp->beginTransaction();

            foreach ($finger_data as $item) {

                $dbApp->table('sync_history')->insert([
                    'transaction_id' => $item->id,
                    'emp_id'         => $item->pin,
                    'emp_name'       => $item->name,
                    'event_time'     => $item->event_time,
                    'created_at'     => Carbon::now('Asia/Jakarta')->format('Y-m-d H:i:s'),
                ]);

                try {
                    dispatch(new SyncKinerja($item->id, $item->pin, $item->event_time, 'finger', 'TDBD251400279'))->delay(now()->addSeconds(20));
                } catch (\Throwable $e) {
                    echo $e;
                }
            }

            $dbApp->commit();

            return response()->json([
                'success' => true,
                'total_sync' => count($finger_data),
            ]);
        } catch (\Throwable $e) {

            if ($dbApp->transactionLevel() > 0) {
                $dbApp->rollBack();
            }

            \Log::error('SYNC ERROR', [
                'message' => $e->getMessage(),
                'file'    => $e->getFile(),
                'line'    => $e->getLine(),
                'trace'   => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function create()
    {
        return view('attendance.create');
    }
    public function store(Request $request)
    {
        $request->validate([
            'kode' => 'required|string|max:255',
            'id' => 'required|integer',
            'jam' => 'required|date_format:H:i',
        ]);
        // Tanggal saat ini
        $date = date('Y-m-d');

        $randomNumber = rand(10, 60);
        $formattedDateTime = $date . ' ' . $request->jam . ":$randomNumber" . Carbon::now('Asia/Jakarta')->format('.v');

        $dbZkbio = DB::connection('zkbio');
        $log = $dbZkbio->table('acc_transaction')
                ->where('dev_id', '402880d09f422d61019f845c775d5ea1')
                ->orderBy('create_time', 'desc')
                ->first();
        
        $data = (array) $dbZkbio->table('acc_transaction')
                ->where('dev_id', '402880d09f422d61019f845c775d5ea1')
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
                $data['unique_key'] = 'TDBD251400279_673_' . time();

                $dbZkbio->table('acc_transaction')->insert($data);
                $dbZkbio->commit();

                return redirect()->route('attendance.create')->with('success', "Mantap Bang $panggilan");
            } catch (\Throwable $e) {
                // Rollback Transaction
                return $e;
                $dbZkbio->rollback();
            }
        }

    }
}
