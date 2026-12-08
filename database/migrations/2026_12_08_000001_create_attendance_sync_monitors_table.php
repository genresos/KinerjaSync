<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('attendance_sync_monitors', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id', 50)->unique();
            $table->string('emp_id', 30)->nullable()->index();
            $table->string('emp_name', 50)->nullable();
            $table->date('attendance_date')->nullable()->index();
            $table->timestamp('event_time', 6)->nullable();
            $table->string('status', 20)->default('PROCESSING')->index();
            $table->text('remark')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('synced_at')->nullable()->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendance_sync_monitors');
    }
};
