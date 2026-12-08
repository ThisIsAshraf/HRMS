<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('legal_entity_id')->nullable()->index();
            $table->string('auditable_type', 150);
            $table->unsignedBigInteger('auditable_id');
            $table->string('action', 50); // created, updated, deleted, approved, rejected, exported
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('occurred_at')->index();

            $table->index(['auditable_type', 'auditable_id'], 'idx_audit_target');
        });

        Schema::create('audit_log_details', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('audit_log_id')->constrained('audit_logs')->cascadeOnDelete();
            $table->string('field_name', 100);
            $table->text('old_value')->nullable();
            $table->text('new_value')->nullable();
        });

        Schema::create('data_access_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('legal_entity_id')->nullable();
            $table->string('resource_type', 150);
            $table->unsignedBigInteger('resource_id')->nullable();
            $table->string('access_type', 50); // view_unmasked_bank, view_salary, export_report
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('accessed_at')->index();
        });

        Schema::create('consent_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('person_id')->constrained('persons')->cascadeOnDelete();
            $table->foreignId('country_id')->nullable()->constrained('countries')->nullOnDelete();
            $table->string('consent_type', 100); // privacy_policy, cross_border_transfer, biometric_attendance
            $table->string('policy_version', 30);
            $table->boolean('is_granted');
            $table->timestamp('granted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
        });

        Schema::create('data_retention_policies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('country_id')->nullable()->constrained('countries')->nullOnDelete();
            $table->foreignId('legal_entity_id')->nullable()->constrained('legal_entities')->nullOnDelete();
            $table->string('data_category', 100); // payroll_records, candidate_cvs, terminated_employees, audit_logs
            $table->unsignedInteger('retention_months');
            $table->string('action_on_expiry', 50); // archive, anonymize, purge
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('data_deletion_requests', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('person_id')->constrained('persons')->restrictOnDelete();
            $table->foreignId('requested_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason');
            $table->enum('status', ['pending', 'approved', 'rejected', 'executed'])->default('pending');
            $table->timestamp('executed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('security_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_type', 80); // unauthorized_scope_access, mfa_disabled, suspicious_export
            $table->enum('severity', ['low', 'medium', 'high', 'critical'])->default('medium');
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('occurred_at')->index();
        });

        Schema::create('integration_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id')->nullable()->index();
            $table->string('integration_name', 100);
            $table->string('direction', 20); // inbound, outbound
            $table->string('endpoint_or_job', 255);
            $table->enum('status', ['success', 'failed', 'partial']);
            $table->unsignedInteger('records_processed')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('executed_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_logs');
        Schema::dropIfExists('security_events');
        Schema::dropIfExists('data_deletion_requests');
        Schema::dropIfExists('data_retention_policies');
        Schema::dropIfExists('consent_records');
        Schema::dropIfExists('data_access_logs');
        Schema::dropIfExists('audit_log_details');
        Schema::dropIfExists('audit_logs');
    }
};
