<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // --- DOCUMENTS DOMAIN ---
        Schema::create('document_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique(); // personal, employment, legal, financial, immigration, certification
            $table->string('name', 120);
            $table->timestamps();
        });

        Schema::create('document_types', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_category_id')->constrained('document_categories')->restrictOnDelete();
            $table->foreignId('country_id')->nullable()->constrained('countries')->nullOnDelete();
            $table->string('code', 60)->unique(); // passport, nid, driving_licence, cv, certificate, offer_letter, contract, visa, tax_form, experience_letter
            $table->string('name', 150);
            $table->boolean('has_expiry')->default(false);
            $table->boolean('is_mandatory')->default(false);
            $table->boolean('is_confidential')->default(true);
            $table->timestamps();
        });

        Schema::create('document_verification_statuses', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique(); // pending, verified, rejected, expired
            $table->string('name', 100);
            $table->timestamps();
        });

        Schema::create('employee_documents', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('employment_id')->constrained('employments')->cascadeOnDelete();
            $table->foreignId('document_type_id')->constrained('document_types')->restrictOnDelete();
            $table->foreignId('verification_status_id')->constrained('document_verification_statuses')->restrictOnDelete();
            $table->string('title', 200);
            $table->text('encrypted_document_number')->nullable();
            $table->string('masked_document_number', 50)->nullable();
            $table->foreignId('issuing_country_id')->nullable()->constrained('countries')->nullOnDelete();
            $table->date('issue_date')->nullable();
            $table->date('expiry_date')->nullable()->index('idx_documents_expiry');
            $table->unsignedInteger('current_version_number')->default(1);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('document_versions', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('employee_document_id')->constrained('employee_documents')->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->string('disk', 50)->default('local');
            $table->string('storage_key', 500);
            $table->string('original_filename', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size_bytes');
            $table->char('checksum_sha256', 64)->nullable();
            $table->foreignId('uploaded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('uploaded_at');

            $table->unique(['employee_document_id', 'version_number'], 'uq_doc_version_num');
        });

        Schema::create('document_verifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_document_id')->constrained('employee_documents')->cascadeOnDelete();
            $table->foreignId('verification_status_id')->constrained('document_verification_statuses')->restrictOnDelete();
            $table->foreignId('verified_by_user_id')->constrained('users')->restrictOnDelete();
            $table->text('remarks')->nullable();
            $table->timestamp('verified_at');
        });

        Schema::create('document_expiry_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_type_id')->constrained('document_types')->cascadeOnDelete();
            $table->foreignId('country_id')->nullable()->constrained('countries')->nullOnDelete();
            $table->unsignedInteger('days_before_expiry'); // e.g., 90, 60, 30, 15
            $table->boolean('notify_employee')->default(true);
            $table->boolean('notify_manager')->default(false);
            $table->boolean('notify_hr')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('document_reminders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_document_id')->constrained('employee_documents')->cascadeOnDelete();
            $table->foreignId('document_expiry_rule_id')->constrained('document_expiry_rules')->cascadeOnDelete();
            $table->date('scheduled_for_date');
            $table->timestamp('sent_at')->nullable();
            $table->enum('status', ['pending', 'sent', 'cancelled'])->default('pending');
            $table->timestamps();

            $table->unique(['employee_document_id', 'document_expiry_rule_id'], 'uq_doc_rule_reminder');
        });

        Schema::create('document_access_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_document_id')->constrained('employee_documents')->cascadeOnDelete();
            $table->foreignId('document_version_id')->nullable()->constrained('document_versions')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->enum('action', ['view', 'download', 'upload', 'update_metadata', 'verify', 'delete']);
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('accessed_at')->index();
        });

        // --- BANKING DOMAIN ---
        Schema::create('banks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('country_id')->constrained('countries')->restrictOnDelete();
            $table->string('code', 50);
            $table->string('name', 200);
            $table->string('swift_bic', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['country_id', 'code'], 'uq_bank_country_code');
        });

        Schema::create('bank_branches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bank_id')->constrained('banks')->cascadeOnDelete();
            $table->string('branch_code', 50)->nullable(); // Routing / IFSC / Sort / Branch code
            $table->string('name', 200);
            $table->text('address')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('bank_account_types', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique(); // savings, checking, current, payroll_card
            $table->string('name', 100);
            $table->timestamps();
        });

        Schema::create('employee_bank_accounts', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('employment_id')->constrained('employments')->cascadeOnDelete();
            $table->foreignId('bank_id')->constrained('banks')->restrictOnDelete();
            $table->foreignId('bank_branch_id')->nullable()->constrained('bank_branches')->nullOnDelete();
            $table->foreignId('bank_account_type_id')->constrained('bank_account_types')->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->string('account_holder_name', 200);
            $table->text('encrypted_account_number');
            $table->char('account_number_hash', 64);
            $table->string('masked_account_number', 30);
            $table->text('encrypted_iban')->nullable();
            $table->string('swift_bic', 20)->nullable();
            // Flexible JSON for country-specific identifiers (ABA routing, IFSC, CCI/CLABE, local branch code)
            $table->json('country_routing_details')->nullable();
            $table->boolean('is_primary')->default(true);
            $table->enum('verification_status', ['pending', 'verified', 'rejected'])->default('pending');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['employment_id', 'is_primary'], 'idx_emp_bank_primary');
        });

        Schema::create('employee_payment_instructions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employment_id')->constrained('employments')->cascadeOnDelete();
            $table->foreignId('employee_bank_account_id')->constrained('employee_bank_accounts')->cascadeOnDelete();
            $table->enum('allocation_type', ['remainder', 'percentage', 'fixed_amount'])->default('remainder');
            $table->decimal('allocation_value', 19, 4)->nullable();
            $table->unsignedInteger('priority_order')->default(1);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();
        });

        Schema::create('bank_account_verifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_bank_account_id')->constrained('employee_bank_accounts')->cascadeOnDelete();
            $table->enum('status', ['verified', 'rejected']);
            $table->string('verification_method', 80); // manual_hr, penny_drop, bank_letter
            $table->foreignId('verified_by_user_id')->constrained('users')->restrictOnDelete();
            $table->text('remarks')->nullable();
            $table->timestamp('verified_at');
        });

        Schema::create('bank_account_change_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_bank_account_id')->constrained('employee_bank_accounts')->cascadeOnDelete();
            $table->foreignId('changed_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('change_type', 50); // created, updated, activated, deactivated
            $table->string('previous_masked_account', 30)->nullable();
            $table->string('new_masked_account', 30)->nullable();
            $table->text('reason')->nullable();
            $table->timestamp('changed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_account_change_history');
        Schema::dropIfExists('bank_account_verifications');
        Schema::dropIfExists('employee_payment_instructions');
        Schema::dropIfExists('employee_bank_accounts');
        Schema::dropIfExists('bank_account_types');
        Schema::dropIfExists('bank_branches');
        Schema::dropIfExists('banks');
        Schema::dropIfExists('document_access_logs');
        Schema::dropIfExists('document_reminders');
        Schema::dropIfExists('document_expiry_rules');
        Schema::dropIfExists('document_verifications');
        Schema::dropIfExists('document_versions');
        Schema::dropIfExists('employee_documents');
        Schema::dropIfExists('document_verification_statuses');
        Schema::dropIfExists('document_types');
        Schema::dropIfExists('document_categories');
    }
};
