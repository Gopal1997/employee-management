<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kinds of leave (Casual, Sick, ...) with their yearly quota.
     */
    public function up(): void
    {
        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->string('code', 10)->unique();          // e.g. CL, SL
            $table->unsignedSmallInteger('days_per_year'); // 0 for unpaid leave
            $table->boolean('is_paid')->default(true);     // unpaid leave reduces salary
            $table->string('description', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_types');
    }
};
