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
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->date('work_date');
            $table->foreignId('shift_id')->nullable()->constrained()->nullOnDelete();
            $table->json('shift_snapshot')->nullable();
            $table->dateTime('scheduled_start_at')->nullable();
            $table->dateTime('scheduled_end_at')->nullable();
            $table->dateTime('sign_in_at')->nullable();
            $table->dateTime('sign_out_at')->nullable();
            $table->string('sign_in_ip', 45)->nullable();
            $table->string('sign_out_ip', 45)->nullable();
            $table->foreignId('sign_in_network_id')->nullable()->constrained('office_networks')->nullOnDelete();
            $table->foreignId('sign_out_network_id')->nullable()->constrained('office_networks')->nullOnDelete();
            $table->string('sign_in_method', 30)->nullable();
            $table->string('sign_out_method', 30)->nullable();
            $table->string('status', 30)->index();
            $table->boolean('is_late')->default(false);
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->boolean('is_early_departure')->default(false);
            $table->unsignedSmallInteger('early_departure_minutes')->default(0);
            $table->unsignedSmallInteger('worked_minutes')->default(0);
            $table->unsignedSmallInteger('overtime_minutes')->default(0);
            $table->unsignedSmallInteger('approved_overtime_minutes')->default(0);
            $table->boolean('is_corrected')->default(false);
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'work_date']);
            $table->index(['work_date', 'status']);
        });

        Schema::create('attendance_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 20);
            $table->string('ip_address', 45)->nullable();
            $table->foreignId('office_network_id')->nullable()->constrained()->nullOnDelete();
            $table->string('result', 20);
            $table->string('reason', 100);
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['employee_id', 'created_at']);
        });

        Schema::create('attendance_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->date('start_date');
            $table->date('end_date');
            $table->text('reason')->nullable();
            $table->foreignId('application_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'start_date', 'end_date']);
        });

        Schema::create('attendance_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('application_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('attendance_id')->nullable()->constrained()->nullOnDelete();
            $table->date('work_date');
            $table->string('type', 30);
            $table->dateTime('requested_sign_in_at')->nullable();
            $table->dateTime('requested_sign_out_at')->nullable();
            $table->text('reason');
            $table->string('status', 20)->default('pending')->index();
            $table->json('original_values')->nullable();
            $table->json('applied_values')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'work_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendance_corrections');
        Schema::dropIfExists('attendance_exceptions');
        Schema::dropIfExists('attendance_attempts');
        Schema::dropIfExists('attendances');
    }
};
