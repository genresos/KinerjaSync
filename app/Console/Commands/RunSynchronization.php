<?php

namespace App\Console\Commands;

use App\Http\Controllers\KinerjaSyncController;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Continuously polls attendance records and triggers synchronization to Kinerja.
 */
#[Signature('app:run-synchronization')]
#[Description('Run attendance synchronization to Kinerja')]
class RunSynchronization extends Command
{
    private const POLL_INTERVAL_SECONDS = 10;

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Attendance synchronization service started.');

        while (true) {
            try {
                $this->info('Starting attendance synchronization...');

                $controller = app(KinerjaSyncController::class);
                $controller->FetchAttendance();

                $this->info('Attendance synchronization completed successfully.');
            } catch (Throwable $e) {
                $this->error('Synchronization failed.');
                $this->error($e->getMessage());

                Log::error('RunSynchronization Command Error', [
                    'message' => $e->getMessage(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                ]);
            }

            sleep(self::POLL_INTERVAL_SECONDS);
        }

        return Command::SUCCESS;
    }
}