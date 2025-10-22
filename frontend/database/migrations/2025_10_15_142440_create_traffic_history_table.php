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
        Schema::create('traffic_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->constrained('routers')->onDelete('cascade');
            $table->string('interface_name', 100);
            $table->bigInteger('rx_bytes_per_second')->unsigned()->default(0);
            $table->bigInteger('tx_bytes_per_second')->unsigned()->default(0);
            $table->bigInteger('rx_packets_per_second')->unsigned()->default(0);
            $table->bigInteger('tx_packets_per_second')->unsigned()->default(0);
            $table->timestamp('recorded_at');
            $table->timestamps();
            
            // Indexes for performance
            $table->index(['router_id', 'interface_name', 'recorded_at']);
            $table->index('recorded_at'); // For cleanup jobs
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('traffic_history');
    }
};
