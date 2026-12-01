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
        Schema::create('application_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 60)->unique();
            $table->text('description')->nullable();
            $table->string('handler', 40)->default('general');
            $table->boolean('requires_attachment')->default(false);
            $table->boolean('requires_manager_approval')->default(false);
            $table->foreignId('approver_role_id')->nullable()->constrained('roles')->nullOnDelete();
            $table->foreignId('final_approver_role_id')->nullable()->constrained('roles')->nullOnDelete();
            $table->boolean('is_confidential')->default(false);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('application_type_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_type_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->string('key', 60);
            $table->string('type', 20);
            $table->json('options')->nullable();
            $table->boolean('is_required')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['application_type_id', 'key']);
        });

        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->string('tracking_number', 30)->unique();
            $table->foreignId('application_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->string('subject');
            $table->text('description')->nullable();
            $table->string('status', 30)->index();
            $table->json('approval_flow');
            $table->unsignedSmallInteger('current_step')->default(0);
            $table->unsignedSmallInteger('cycle')->default(1);
            $table->boolean('is_confidential')->default(false);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->foreignId('executed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'status']);
            $table->index(['application_type_id', 'status']);
        });

        Schema::create('application_field_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_type_field_id')->constrained()->restrictOnDelete();
            $table->text('value')->nullable();
            $table->timestamps();

            $table->unique(['application_id', 'application_type_field_id'], 'app_field_values_unique');
        });

        Schema::create('application_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('cycle');
            $table->unsignedSmallInteger('step');
            $table->string('approver_type', 30);
            $table->foreignId('role_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('pending');
            $table->foreignId('acted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('acted_at')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->unique(['application_id', 'cycle', 'step']);
            $table->index(['status', 'approver_type']);
        });

        Schema::create('application_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('application_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_type_field_id')->nullable()->constrained()->nullOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 120);
            $table->unsignedInteger('size');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('application_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->string('event', 40);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('remarks')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('application_status_histories');
        Schema::dropIfExists('application_attachments');
        Schema::dropIfExists('application_comments');
        Schema::dropIfExists('application_approvals');
        Schema::dropIfExists('application_field_values');
        Schema::dropIfExists('applications');
        Schema::dropIfExists('application_type_fields');
        Schema::dropIfExists('application_types');
    }
};
