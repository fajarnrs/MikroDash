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
        Schema::create('traffic_data', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->constrained('routers')->onDelete('cascade');
            $table->string('interface_name');
            $table->bigInteger('rx_bytes')->default(0); // Total bytes received
            $table->bigInteger('tx_bytes')->default(0); // Total bytes transmitted
            $table->bigInteger('rx_packets')->default(0); // Total packets received
            $table->bigInteger('tx_packets')->default(0); // Total packets transmitted
            $table->integer('rx_rate')->default(0); // Current RX rate in bps
            $table->integer('tx_rate')->default(0); // Current TX rate in bps
            $table->timestamp('recorded_at'); // Waktu pengambilan data
            $table->timestamps();
            
            // Index untuk performance query
            $table->index(['router_id', 'interface_name']);
            $table->index(['recorded_at']);
            $table->index(['router_id', 'interface_name', 'recorded_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('traffic_data');
    }
};
