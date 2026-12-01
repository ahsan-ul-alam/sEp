<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * All monetary columns store integer minor units (e.g. paisa for BDT).
 * Percentages are stored in basis points (1% = 100).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('salary_components', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 40)->unique();
            $table->string('type', 20);
            $table->string('calculation_type', 30)->default('fixed');
            $table->bigInteger('default_amount')->default(0);
            $table->unsignedInteger('default_percentage_bps')->default(0);
            $table->boolean('is_recurring')->default(true);
            $table->boolean('is_prorated')->default(true);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('employee_salary_structures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->date('effective_from');
            $table->bigInteger('basic_salary');
            $table->string('revision_type', 30)->default('initial');
            $table->text('remarks')->nullable();
            $table->foreignId('application_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['employee_id', 'effective_from']);
        });

        Schema::create('employee_salary_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_salary_structure_id')->constrained()->cascadeOnDelete();
            $table->foreignId('salary_component_id')->constrained()->restrictOnDelete();
            $table->string('calculation_type', 30);
            $table->bigInteger('amount')->default(0);
            $table->unsignedInteger('percentage_bps')->default(0);
            $table->boolean('is_recurring')->default(true);
            $table->string('applies_to_period', 7)->nullable();
            $table->timestamps();

            $table->unique(['employee_salary_structure_id', 'salary_component_id'], 'emp_salary_component_unique');
        });

        Schema::create('salary_advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->string('type', 20)->default('advance');
            $table->foreignId('application_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->bigInteger('amount');
            $table->bigInteger('installment_amount');
            $table->bigInteger('recovered_amount')->default(0);
            $table->string('status', 20)->default('active')->index();
            $table->date('disbursed_on')->nullable();
            $table->string('recovery_start_period', 7);
            $table->text('remarks')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('payroll_periods', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 20)->default('draft')->index();
            $table->json('rules_snapshot')->nullable();
            $table->timestamp('calculated_at')->nullable();
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['year', 'month']);
        });

        Schema::create('payrolls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_period_id')->constrained()->restrictOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('employee_salary_structure_id')->nullable()->constrained()->nullOnDelete();
            $table->string('payslip_number', 40)->unique();
            $table->json('snapshot');
            $table->decimal('working_days', 5, 1)->default(0);
            $table->decimal('payable_days', 5, 1)->default(0);
            $table->decimal('present_days', 5, 1)->default(0);
            $table->decimal('absent_days', 5, 1)->default(0);
            $table->decimal('paid_leave_days', 5, 1)->default(0);
            $table->decimal('unpaid_leave_days', 5, 1)->default(0);
            $table->decimal('holiday_days', 5, 1)->default(0);
            $table->unsignedSmallInteger('late_count')->default(0);
            $table->unsignedInteger('approved_overtime_minutes')->default(0);
            $table->bigInteger('gross_salary')->default(0);
            $table->bigInteger('total_deductions')->default(0);
            $table->bigInteger('net_salary')->default(0);
            $table->bigInteger('paid_amount')->default(0);
            $table->string('payment_status', 20)->default('unpaid')->index();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['payroll_period_id', 'employee_id']);
        });

        Schema::create('payroll_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_id')->constrained()->cascadeOnDelete();
            $table->foreignId('salary_component_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 40);
            $table->string('name');
            $table->string('type', 20);
            $table->string('source', 20);
            $table->bigInteger('amount');
            $table->text('reason')->nullable();
            $table->json('meta')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['payroll_id', 'source']);
        });

        Schema::create('salary_advance_recoveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salary_advance_id')->constrained()->restrictOnDelete();
            $table->foreignId('payroll_id')->constrained()->restrictOnDelete();
            $table->bigInteger('amount');
            $table->timestamps();

            $table->unique(['salary_advance_id', 'payroll_id']);
        });

        Schema::create('salary_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_id')->constrained()->restrictOnDelete();
            $table->bigInteger('amount');
            $table->date('paid_on');
            $table->string('method', 40);
            $table->string('transaction_reference', 120)->nullable();
            $table->text('remarks')->nullable();
            $table->string('document_path')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['method', 'transaction_reference']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('salary_payments');
        Schema::dropIfExists('salary_advance_recoveries');
        Schema::dropIfExists('payroll_items');
        Schema::dropIfExists('payrolls');
        Schema::dropIfExists('payroll_periods');
        Schema::dropIfExists('salary_advances');
        Schema::dropIfExists('employee_salary_components');
        Schema::dropIfExists('employee_salary_structures');
        Schema::dropIfExists('salary_components');
    }
};
