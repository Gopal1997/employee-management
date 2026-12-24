<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            // One login per employee.
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            // Self-reference: the employee this person reports to.
            $table->foreignId('manager_id')->nullable()->constrained('employees')->nullOnDelete();
            // Filled right after insert from the id (EMP-0001), so it is unique without race conditions.
            $table->string('employee_code', 20)->nullable()->unique();
            $table->string('designation', 100);
            $table->string('phone', 20)->nullable();
            $table->date('date_of_joining');
            $table->decimal('salary', 10, 2);
            $table->string('status', 20)->default('active')->index();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
