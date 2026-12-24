<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tracks background employee imports and exports: status, progress and row errors.
     */
    public function up(): void
    {
        Schema::create('data_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // who started it
            $table->string('type', 10);                  // import | export
            $table->string('status', 20)->default('pending')->index();
            $table->string('file_path')->nullable();     // private storage path
            $table->string('original_name')->nullable(); // uploaded file name
            $table->json('filters')->nullable();         // export filters
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('processed_rows')->default(0);
            $table->unsignedInteger('failed_rows')->default(0);
            $table->json('errors')->nullable();          // [{row, errors: {field: [...]}}]
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_transfers');
    }
};
