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
        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 30)->unique();
            $table->decimal('annual_entitlement', 6, 1)->default(0);
            $table->boolean('is_paid')->default(true);
            $table->boolean('carry_forward_enabled')->default(false);
            $table->decimal('max_carry_forward', 6, 1)->default(0);
            $table->boolean('requires_document')->default(false);
            $table->decimal('document_required_after_days', 6, 1)->nullable();
            $table->unsignedSmallInteger('min_notice_days')->default(0);
            $table->boolean('allow_half_day')->default(true);
            $table->boolean('allow_negative_balance')->default(false);
            $table->boolean('requires_manager_approval')->default(true);
            $table->json('applicable_employment_types')->nullable();
            $table->string('applicable_gender', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('leave_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->decimal('entitled', 6, 1)->default(0);
            $table->decimal('carried_forward', 6, 1)->default(0);
            $table->decimal('adjusted', 6, 1)->default(0);
            $table->decimal('used', 6, 1)->default(0);
            $table->decimal('expired', 6, 1)->default(0);
            $table->decimal('carried_out', 6, 1)->default(0);
            $table->timestamps();

            $table->unique(['employee_id', 'leave_type_id', 'year']);
        });

        Schema::create('leave_balance_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leave_balance_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->decimal('days', 6, 1);
            $table->foreignId('leave_request_id')->nullable();
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('leave_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('application_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('day_part', 20)->default('full');
            $table->decimal('days', 6, 1);
            $table->text('reason');
            $table->string('emergency_contact')->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('cancellation_requested_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'start_date', 'end_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('leave_balance_transactions');
        Schema::dropIfExists('leave_balances');
        Schema::dropIfExists('leave_types');
    }
};
