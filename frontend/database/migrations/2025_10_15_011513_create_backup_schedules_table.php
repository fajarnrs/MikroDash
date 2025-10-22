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
        Schema::create('backup_schedules', function (Blueprint $table) {
            $table->id();
            $table->string('name'); // Schedule name
            $table->json('router_ids'); // Array of router IDs to backup
            $table->foreignId('storage_backup_id')->constrained()->onDelete('cascade');
            $table->string('schedule_type')->default('daily'); // daily, weekly, monthly
            $table->string('schedule_time')->default('02:00'); // Time to run (HH:MM)
            $table->integer('schedule_day')->nullable(); // Day of week (0-6) for weekly, day of month for monthly
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_run_at')->nullable();
            $table->timestamp('next_run_at')->nullable();
            $table->enum('last_status', ['pending', 'running', 'success', 'failed'])->default('pending');
            $table->text('last_error')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('backup_schedules');
    }
};
