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
        Schema::create('storage_backups', function (Blueprint $table) {
            $table->id();
            $table->string('name'); // Display name for the storage
            $table->string('qnap_ip'); // IP address of QNAP server
            $table->string('folder_name'); // Folder name to be mounted
            $table->string('mount_path')->default('/mnt'); // Base mount path (default /mnt)
            $table->string('nfs_path')->nullable(); // Full NFS path (e.g., /share/backup)
            $table->boolean('is_active')->default(true);
            $table->boolean('is_mounted')->default(false);
            $table->text('description')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('storage_backups');
    }
};
