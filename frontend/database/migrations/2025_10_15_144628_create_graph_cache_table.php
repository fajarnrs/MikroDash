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
        Schema::create('graph_cache', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->constrained('routers')->onDelete('cascade');
            $table->string('interface_name', 200);
            $table->string('interface_encoded', 300); // URL encoded interface name for MikroTik
            $table->enum('period', ['5minute', 'hour', 'day', 'week', 'month'])->default('hour');
            $table->string('image_path', 500); // Path to cached image file
            $table->string('image_type', 10)->default('png'); // png, jpg, etc
            $table->integer('image_size')->unsigned()->default(0); // File size in bytes
            $table->timestamp('captured_at'); // When graph was captured
            $table->timestamp('router_last_seen')->nullable(); // Last time router was UP
            $table->boolean('is_latest')->default(true); // Mark latest capture for each interface/period
            $table->json('metadata')->nullable(); // Additional info like graph dimensions, etc
            $table->timestamps();
            
            // Indexes for performance
            $table->index(['router_id', 'interface_name', 'period']);
            $table->index(['router_id', 'is_latest']);
            $table->index('captured_at'); // For cleanup operations
            $table->index('router_last_seen'); // For finding graphs when router is down
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('graph_cache');
    }
};
