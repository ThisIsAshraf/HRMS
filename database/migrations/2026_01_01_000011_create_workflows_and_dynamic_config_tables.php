<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // --- DYNAMIC WORKFLOW ENGINE DOMAIN ---
        Schema::create('workflows', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('organization_group_id')->constrained('organization_groups', indexName: 'fk_wf_org_group')->restrictOnDelete();
            $table->foreignId('legal_entity_id')->nullable()->constrained('legal_entities', indexName: 'fk_wf_legal_entity')->nullOnDelete();
            $table->string('code', 80);
            $table->string('name', 150);
            $table->string('module', 60); // leave, expense, bank_change, salary_revision, transfer, termination, requisition
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organization_group_id', 'legal_entity_id', 'code'], 'uq_workflow_scope_code');
        });

        Schema::create('workflow_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workflow_id')->constrained('workflows', indexName: 'fk_wfv_workflow')->cascadeOnDelete();
            $table->unsignedInteger('version_number')->default(1);
            $table->boolean('is_published')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['workflow_id', 'version_number'], 'uq_workflow_version');
        });

        Schema::create('workflow_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workflow_version_id')->constrained('workflow_versions', indexName: 'fk_wfs_version')->cascadeOnDelete();
            $table->unsignedInteger('step_order');
            $table->string('name', 150);
            $table->enum('approval_mode', ['any_one', 'all_required'])->default('any_one');
            $table->unsignedInteger('sla_hours')->nullable();
            $table->timestamps();

            $table->unique(['workflow_version_id', 'step_order'], 'uq_wf_step_order');
        });

        Schema::create('workflow_conditions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workflow_step_id')->constrained('workflow_steps', indexName: 'fk_wfc_step')->cascadeOnDelete();
            $table->string('field_path', 100); // e.g., total_days, total_claimed_amount, country.iso2
            $table->string('operator', 20); // >, >=, <, <=, ==, !=, in
            $table->string('comparison_value', 255);
            $table->timestamps();
        });

        Schema::create('workflow_step_assignees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workflow_step_id')->constrained('workflow_steps', indexName: 'fk_wfsa_step')->cascadeOnDelete();
            $table->enum('assignee_type', ['reporting_manager', 'department_manager', 'role', 'specific_user']);
            $table->foreignId('role_id')->nullable()->constrained('roles', indexName: 'fk_wfsa_role')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users', indexName: 'fk_wfsa_user')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('workflow_instances', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('workflow_version_id')->constrained('workflow_versions', indexName: 'fk_wfi_version')->restrictOnDelete();
            $table->string('subject_type', 150);
            $table->unsignedBigInteger('subject_id');
            $table->unsignedInteger('current_step_order')->default(1);
            $table->enum('status', ['in_progress', 'approved', 'rejected', 'cancelled'])->default('in_progress');
            $table->foreignId('initiated_by_user_id')->constrained('users', indexName: 'fk_wfi_user')->restrictOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['subject_type', 'subject_id'], 'idx_wf_instance_subject');
        });

        Schema::create('workflow_instance_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workflow_instance_id')->constrained('workflow_instances', indexName: 'fk_wfis_instance')->cascadeOnDelete();
            $table->foreignId('workflow_step_id')->constrained('workflow_steps', indexName: 'fk_wfis_step')->restrictOnDelete();
            $table->unsignedInteger('step_order');
            $table->enum('status', ['pending', 'active', 'approved', 'rejected', 'skipped'])->default('pending');
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('workflow_actions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workflow_instance_step_id')->constrained('workflow_instance_steps', indexName: 'fk_wfa_inst_step')->cascadeOnDelete();
            $table->foreignId('actor_user_id')->constrained('users', indexName: 'fk_wfa_actor')->restrictOnDelete();
            $table->foreignId('delegated_from_user_id')->nullable()->constrained('users', indexName: 'fk_wfa_delegated')->nullOnDelete();
            $table->enum('action', ['approved', 'rejected', 'delegated', 'commented']);
            $table->text('comments')->nullable();
            $table->timestamp('acted_at');
        });

        Schema::create('approval_delegations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('delegator_user_id')->constrained('users', indexName: 'fk_adel_delegator')->cascadeOnDelete();
            $table->foreignId('delegatee_user_id')->constrained('users', indexName: 'fk_adel_delegatee')->cascadeOnDelete();
            $table->string('module', 60)->nullable(); // NULL means all modules
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // --- DYNAMIC CONFIGURATION, FORMS, TRANSLATIONS & NOTIFICATIONS ---
        Schema::create('system_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('group', 60);
            $table->string('key', 100)->unique();
            $table->text('value')->nullable();
            $table->string('value_type', 30)->default('string');
            $table->boolean('is_encrypted')->default(false);
            $table->timestamps();
        });

        Schema::create('company_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies', indexName: 'fk_cset_company')->cascadeOnDelete();
            $table->string('key', 100);
            $table->text('value')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'key'], 'uq_company_setting_key');
        });

        Schema::create('legal_entity_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities', indexName: 'fk_leset_entity')->cascadeOnDelete();
            $table->string('key', 100);
            $table->text('value')->nullable();
            $table->timestamps();

            $table->unique(['legal_entity_id', 'key'], 'uq_legal_entity_setting_key');
        });

        Schema::create('branch_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches', indexName: 'fk_bset_branch')->cascadeOnDelete();
            $table->string('key', 100);
            $table->text('value')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'key'], 'uq_branch_setting_key');
        });

        Schema::create('custom_field_definitions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_group_id')->constrained('organization_groups', indexName: 'fk_cfd_org_group')->restrictOnDelete();
            $table->foreignId('country_id')->nullable()->constrained('countries', indexName: 'fk_cfd_country')->nullOnDelete();
            $table->foreignId('legal_entity_id')->nullable()->constrained('legal_entities', indexName: 'fk_cfd_entity')->nullOnDelete();
            $table->string('target_entity_type', 100); // person, employment, job_position, expense_claim
            $table->string('field_key', 80);
            $table->string('label', 150);
            $table->enum('data_type', ['text', 'number', 'decimal', 'date', 'boolean', 'select', 'multi_select']);
            $table->boolean('is_required')->default(false);
            $table->boolean('is_confidential')->default(false);
            $table->json('validation_rules')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organization_group_id', 'target_entity_type', 'field_key'], 'uq_custom_field_key');
        });

        Schema::create('custom_field_options', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('custom_field_definition_id')->constrained('custom_field_definitions', indexName: 'fk_cfo_definition')->cascadeOnDelete();
            $table->string('value', 100);
            $table->string('label', 150);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('custom_field_values', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('custom_field_definition_id')->constrained('custom_field_definitions', indexName: 'fk_cfv_definition')->cascadeOnDelete();
            $table->string('entity_type', 100);
            $table->unsignedBigInteger('entity_id');
            $table->text('value')->nullable();
            $table->timestamps();

            $table->unique(['custom_field_definition_id', 'entity_type', 'entity_id'], 'uq_custom_field_entity_val');
        });

        Schema::create('form_definitions', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->string('code', 80)->unique();
            $table->string('name', 150);
            $table->string('module', 60);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('form_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('form_definition_id')->constrained('form_definitions', indexName: 'fk_fv_definition')->cascadeOnDelete();
            $table->unsignedInteger('version_number')->default(1);
            $table->boolean('is_published')->default(false);
            $table->timestamps();
        });

        Schema::create('form_fields', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('form_version_id')->constrained('form_versions', indexName: 'fk_ff_version')->cascadeOnDelete();
            $table->foreignId('custom_field_definition_id')->nullable()->constrained('custom_field_definitions', indexName: 'fk_ff_custom_def')->nullOnDelete();
            $table->string('field_name', 100);
            $table->string('label', 150);
            $table->string('section_name', 100)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_required')->default(false);
            $table->timestamps();
        });

        Schema::create('translations', function (Blueprint $table): void {
            $table->id();
            $table->string('locale', 10); // en, bn
            $table->string('group', 60);
            $table->string('key', 150);
            $table->text('value');
            $table->timestamps();

            $table->unique(['locale', 'group', 'key'], 'uq_translation_locale_key');
        });

        Schema::create('notification_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 80);
            $table->string('locale', 10)->default('en');
            $table->enum('channel', ['email', 'in_app', 'both'])->default('both');
            $table->string('subject', 255);
            $table->longText('body_template');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['code', 'locale'], 'uq_notif_template_code_locale');
        });

        Schema::create('notification_logs', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('recipient_user_id')->constrained('users', indexName: 'fk_nlog_user')->cascadeOnDelete();
            $table->string('template_code', 80)->nullable();
            $table->string('channel', 20);
            $table->string('title', 255);
            $table->text('body');
            $table->json('data_payload')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['recipient_user_id', 'read_at'], 'idx_notif_user_read');
        });

        // --- CUSTOM REPORT BUILDER ---
        Schema::create('saved_reports', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('created_by_user_id')->constrained('users', indexName: 'fk_srep_user')->cascadeOnDelete();
            $table->foreignId('legal_entity_id')->nullable()->constrained('legal_entities', indexName: 'fk_srep_entity')->nullOnDelete();
            $table->string('name', 150);
            $table->string('base_dataset', 80); // employees, payroll_summary, leave_balances, attendance, documents_expiry
            $table->json('selected_columns');
            $table->json('filters')->nullable();
            $table->json('sorting')->nullable();
            $table->boolean('is_shared')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_reports');
        Schema::dropIfExists('notification_logs');
        Schema::dropIfExists('notification_templates');
        Schema::dropIfExists('translations');
        Schema::dropIfExists('form_fields');
        Schema::dropIfExists('form_versions');
        Schema::dropIfExists('form_definitions');
        Schema::dropIfExists('custom_field_values');
        Schema::dropIfExists('custom_field_options');
        Schema::dropIfExists('custom_field_definitions');
        Schema::dropIfExists('branch_settings');
        Schema::dropIfExists('legal_entity_settings');
        Schema::dropIfExists('company_settings');
        Schema::dropIfExists('system_settings');
        Schema::dropIfExists('approval_delegations');
        Schema::dropIfExists('workflow_actions');
        Schema::dropIfExists('workflow_instance_steps');
        Schema::dropIfExists('workflow_instances');
        Schema::dropIfExists('workflow_step_assignees');
        Schema::dropIfExists('workflow_conditions');
        Schema::dropIfExists('workflow_steps');
        Schema::dropIfExists('workflow_versions');
        Schema::dropIfExists('workflows');
    }
};
