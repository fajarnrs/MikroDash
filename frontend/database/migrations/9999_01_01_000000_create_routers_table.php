<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
  public function up(): void {
    Schema::create('routers', function (Blueprint $table) {
      $table->id();
      $table->string('hostname');
      $table->string('host');
      $table->string('username');
      $table->binary('password_enc');        // bytea di Postgres
      $table->integer('ros_api_port')->default(8728);
      $table->boolean('ros_use_tls')->default(false);
      $table->enum('status',['UP','DOWN','UNKNOWN'])->default('UNKNOWN');
      $table->timestamp('last_ping_at')->nullable();
      $table->timestamps();
    });
  }
  public function down(): void { Schema::dropIfExists('routers'); }
};
