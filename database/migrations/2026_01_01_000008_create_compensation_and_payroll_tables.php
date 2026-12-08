<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // --- COMPENSATION DOMAIN ---
        Schema::create('pay_frequencies', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 100);
            $table->unsignedTinyInteger('periods_per_year');
            $table->timestamps();
        });

        Schema::create('pay_grades', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_group_id')->constrained('organization_groups', indexName: 'fk_pay_grades_org_group')->restrictOnDelete();
            $table->string('code', 50);
            $table->string('name', 150);
            $table->timestamps();

            $table->unique(['organization_group_id', 'code'], 'uq_pay_grade_code');
        });

        Schema::create('pay_grade_ranges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pay_grade_id')->constrained('pay_grades', indexName: 'fk_pgr_pay_grade')->cascadeOnDelete();
            $table->foreignId('country_id')->constrained('countries', indexName: 'fk_pgr_country')->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies', indexName: 'fk_pgr_currency')->restrictOnDelete();
            $table->decimal('min_amount', 19, 4);
            $table->decimal('mid_amount', 19, 4);
            $table->decimal('max_amount', 19, 4);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();
        });

        Schema::create('component_types', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 100);
            $table->timestamps();
        });

        Schema::create('calculation_methods', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 100);
            $table->timestamps();
        });

        Schema::create('salary_components', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->nullable()->constrained('legal_entities', indexName: 'fk_sal_comp_entity')->nullOnDelete();
            $table->foreignId('country_id')->nullable()->constrained('countries', indexName: 'fk_sal_comp_country')->nullOnDelete();
            $table->foreignId('component_type_id')->constrained('component_types', indexName: 'fk_sal_comp_type')->restrictOnDelete();
            $table->foreignId('calculation_method_id')->constrained('calculation_methods', indexName: 'fk_sal_comp_method')->restrictOnDelete();
            $table->string('code', 60);
            $table->string('name', 150);
            $table->boolean('is_taxable')->default(true);
            $table->boolean('is_statutory')->default(false);
            $table->boolean('is_pro_rated')->default(true);
            $table->text('formula_expression')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['country_id', 'code'], 'idx_salary_comp_country_code');
        });

        Schema::create('salary_structures', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('legal_entity_id')->constrained('legal_entities', indexName: 'fk_sal_struct_entity')->restrictOnDelete();
            $table->foreignId('pay_frequency_id')->constrained('pay_frequencies', indexName: 'fk_sal_struct_freq')->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies', indexName: 'fk_sal_struct_curr')->restrictOnDelete();
            $table->string('code', 50);
            $table->string('name', 150);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['legal_entity_id', 'code'], 'uq_salary_structure_code');
        });

        Schema::create('salary_structure_components', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('salary_structure_id')->constrained('salary_structures', indexName: 'fk_ssc_structure')->cascadeOnDelete();
            $table->foreignId('salary_component_id')->constrained('salary_components', indexName: 'fk_ssc_component')->restrictOnDelete();
            $table->decimal('default_value', 19, 4)->default(0);
            $table->unsignedInteger('sequence_order')->default(1);
            $table->timestamps();

            $table->unique(['salary_structure_id', 'salary_component_id'], 'uq_struct_comp');
        });

        Schema::create('employee_compensations', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->unsignedBigInteger('employment_id');
            $table->unsignedBigInteger('legal_entity_id');
            $table->foreignId('salary_structure_id')->constrained('salary_structures', indexName: 'fk_ec_structure')->restrictOnDelete();
            $table->foreignId('pay_grade_id')->nullable()->constrained('pay_grades', indexName: 'fk_ec_pay_grade')->nullOnDelete();
            $table->foreignId('pay_frequency_id')->constrained('pay_frequencies', indexName: 'fk_ec_pay_freq')->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies', indexName: 'fk_ec_currency')->restrictOnDelete();
            $table->decimal('basic_salary_amount', 19, 4);
            $table->decimal('gross_salary_amount', 19, 4);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->enum('status', ['draft', 'approved', 'active', 'superseded'])->default('active');
            $table->timestamps();

            $table->foreign(['employment_id', 'legal_entity_id'], 'fk_emp_comp_legal_entity')
                ->references(['id', 'legal_entity_id'])
                ->on('employments')
                ->restrictOnDelete();

            $table->index(['employment_id', 'effective_from', 'effective_to'], 'idx_emp_comp_dates');
        });

        Schema::create('employee_compensation_components', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_compensation_id')->constrained('employee_compensations', indexName: 'fk_ecc_emp_comp')->cascadeOnDelete();
            $table->foreignId('salary_component_id')->constrained('salary_components', indexName: 'fk_ecc_sal_comp')->restrictOnDelete();
            $table->decimal('amount', 19, 4);
            $table->decimal('percentage', 8, 4)->nullable();
            $table->timestamps();

            $table->unique(['employee_compensation_id', 'salary_component_id'], 'uq_emp_comp_component');
        });

        Schema::create('salary_revision_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employment_id')->constrained('employments', indexName: 'fk_srh_employment')->cascadeOnDelete();
            $table->foreignId('previous_compensation_id')->nullable()->constrained('employee_compensations', indexName: 'fk_srh_prev_comp')->nullOnDelete();
            $table->foreignId('new_compensation_id')->constrained('employee_compensations', indexName: 'fk_srh_new_comp')->restrictOnDelete();
            $table->string('revision_reason', 100);
            $table->decimal('previous_gross_amount', 19, 4)->nullable();
            $table->decimal('new_gross_amount', 19, 4);
            $table->decimal('increment_percentage', 8, 4)->nullable();
            $table->date('effective_date');
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users', indexName: 'fk_srh_approved_by')->nullOnDelete();
            $table->timestamps();
        });

        // --- TAX & STATUTORY DOMAIN ---
        Schema::create('statutory_authorities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('country_id')->constrained('countries', indexName: 'fk_stat_auth_country')->restrictOnDelete();
            $table->string('code', 50);
            $table->string('name', 200);
            $table->timestamps();

            $table->unique(['country_id', 'code'], 'uq_stat_auth_code');
        });

        Schema::create('statutory_schemes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('country_id')->constrained('countries', indexName: 'fk_stat_sch_country')->restrictOnDelete();
            $table->foreignId('statutory_authority_id')->constrained('statutory_authorities', indexName: 'fk_stat_sch_auth')->restrictOnDelete();
            $table->string('code', 60);
            $table->string('name', 200);
            $table->enum('scheme_type', ['income_tax', 'social_security', 'provident_fund', 'health_insurance', 'labor_welfare']);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['country_id', 'code'], 'uq_stat_scheme_code');
        });

        Schema::create('tax_rule_sets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('country_id')->constrained('countries', indexName: 'fk_trs_country')->restrictOnDelete();
            $table->foreignId('statutory_scheme_id')->constrained('statutory_schemes', indexName: 'fk_trs_scheme')->restrictOnDelete();
            $table->string('version_code', 50);
            $table->string('name', 150);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->json('rule_config')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['statutory_scheme_id', 'version_code'], 'uq_tax_rule_version');
        });

        Schema::create('tax_brackets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tax_rule_set_id')->constrained('tax_rule_sets', indexName: 'fk_tb_rule_set')->cascadeOnDelete();
            $table->string('filing_status', 50)->default('default');
            $table->decimal('min_income_amount', 19, 4);
            $table->decimal('max_income_amount', 19, 4)->nullable();
            $table->decimal('tax_rate_percentage', 8, 4);
            $table->decimal('base_tax_amount', 19, 4)->default(0);
            $table->unsignedInteger('bracket_order')->default(1);
            $table->timestamps();
        });

        Schema::create('statutory_contribution_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('statutory_scheme_id')->constrained('statutory_schemes', indexName: 'fk_scr_scheme')->cascadeOnDelete();
            $table->string('version_code', 50);
            $table->decimal('employee_rate_percentage', 8, 4)->default(0);
            $table->decimal('employer_rate_percentage', 8, 4)->default(0);
            $table->decimal('wage_ceiling_amount', 19, 4)->nullable();
            $table->decimal('wage_floor_amount', 19, 4)->nullable();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->json('additional_rules')->nullable();
            $table->timestamps();
        });

        Schema::create('tax_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employment_id')->constrained('employments', indexName: 'fk_tp_employment')->cascadeOnDelete();
            $table->foreignId('country_id')->constrained('countries', indexName: 'fk_tp_country')->restrictOnDelete();
            $table->string('tax_identification_number', 100)->nullable();
            $table->string('filing_status', 50)->default('single');
            $table->unsignedTinyInteger('tax_dependents_count')->default(0);
            $table->boolean('is_tax_exempt')->default(false);
            $table->json('country_tax_declarations')->nullable();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();
        });

        Schema::create('payroll_calendar_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities', indexName: 'fk_pcr_legal_entity')->cascadeOnDelete();
            $table->foreignId('pay_frequency_id')->constrained('pay_frequencies', indexName: 'fk_pcr_pay_freq')->restrictOnDelete();
            $table->unsignedTinyInteger('cutoff_day')->default(25);
            $table->unsignedTinyInteger('pay_day')->default(30);
            $table->enum('rounding_mode', ['half_up', 'floor', 'ceil', 'nearest_integer'])->default('half_up');
            $table->unsignedTinyInteger('rounding_precision')->default(2);
            $table->timestamps();
        });

        Schema::create('payroll_calculation_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('country_id')->constrained('countries', indexName: 'fk_pcalc_country')->restrictOnDelete();
            $table->string('rule_code', 80);
            $table->string('name', 150);
            $table->string('handler_class', 255);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['country_id', 'rule_code', 'effective_from'], 'uq_payroll_calc_rule');
        });

        Schema::create('payroll_rule_parameters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payroll_calculation_rule_id')->constrained('payroll_calculation_rules', indexName: 'fk_prp_calc_rule')->cascadeOnDelete();
            $table->string('param_key', 80);
            $table->string('param_value', 255);
            $table->string('data_type', 30)->default('decimal');
            $table->timestamps();

            $table->unique(['payroll_calculation_rule_id', 'param_key'], 'uq_payroll_rule_param');
        });

        // --- PAYROLL PROCESSING DOMAIN ---
        Schema::create('payroll_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities', indexName: 'fk_pp_legal_entity')->restrictOnDelete();
            $table->foreignId('pay_frequency_id')->constrained('pay_frequencies', indexName: 'fk_pp_pay_freq')->restrictOnDelete();
            $table->string('code', 50);
            $table->string('name', 120);
            $table->date('period_start_date');
            $table->date('period_end_date');
            $table->date('pay_date');
            $table->enum('status', ['open', 'processing', 'closed', 'locked'])->default('open');
            $table->timestamps();

            $table->unique(['legal_entity_id', 'code'], 'uq_payroll_period_code');
        });

        Schema::create('payroll_runs', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('legal_entity_id')->constrained('legal_entities', indexName: 'fk_pr_legal_entity')->restrictOnDelete();
            $table->foreignId('payroll_period_id')->constrained('payroll_periods', indexName: 'fk_pr_period')->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies', indexName: 'fk_pr_currency')->restrictOnDelete();
            $table->string('run_number', 60);
            $table->enum('run_type', ['regular', 'bonus', 'off_cycle', 'final_settlement'])->default('regular');
            $table->enum('status', ['draft', 'calculated', 'under_review', 'approved', 'finalized', 'cancelled'])->default('draft');
            $table->decimal('total_gross_amount', 19, 4)->default(0);
            $table->decimal('total_deductions_amount', 19, 4)->default(0);
            $table->decimal('total_net_amount', 19, 4)->default(0);
            $table->decimal('total_employer_cost_amount', 19, 4)->default(0);
            $table->json('rule_versions_snapshot')->nullable();
            $table->foreignId('calculated_by_user_id')->nullable()->constrained('users', indexName: 'fk_pr_calc_by')->nullOnDelete();
            $table->timestamp('calculated_at')->nullable();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users', indexName: 'fk_pr_approved_by')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();

            $table->unique(['legal_entity_id', 'run_number'], 'uq_payroll_run_number');
            $table->unique(['id', 'legal_entity_id'], 'uq_payroll_run_id_legal_entity');
            $table->index(['payroll_period_id', 'status'], 'idx_payroll_period_status');
        });

        Schema::create('payroll_run_employees', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('payroll_run_id');
            $table->unsignedBigInteger('employment_id');
            $table->unsignedBigInteger('legal_entity_id');
            $table->foreignId('employee_compensation_id')->constrained('employee_compensations', indexName: 'fk_pre_emp_comp')->restrictOnDelete();
            $table->enum('status', ['included', 'excluded', 'on_hold', 'calculated', 'approved'])->default('included');
            $table->decimal('worked_days', 6, 2)->default(0);
            $table->decimal('paid_leave_days', 6, 2)->default(0);
            $table->decimal('unpaid_leave_days', 6, 2)->default(0);
            $table->decimal('overtime_hours', 8, 2)->default(0);
            $table->timestamps();

            $table->unique(['payroll_run_id', 'employment_id'], 'uq_payroll_run_emp');
            $table->foreign(['payroll_run_id', 'legal_entity_id'], 'fk_run_emp_run_entity')
                ->references(['id', 'legal_entity_id'])
                ->on('payroll_runs')
                ->cascadeOnDelete();
            $table->foreign(['employment_id', 'legal_entity_id'], 'fk_run_emp_employment_entity')
                ->references(['id', 'legal_entity_id'])
                ->on('employments')
                ->restrictOnDelete();
        });

        Schema::create('payroll_items', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('payroll_run_employee_id')->constrained('payroll_run_employees', indexName: 'fk_pi_run_emp')->cascadeOnDelete();
            $table->foreignId('currency_id')->constrained('currencies', indexName: 'fk_pi_currency')->restrictOnDelete();
            $table->decimal('exchange_rate_snapshot', 19, 8)->default(1.00000000);
            $table->decimal('basic_amount', 19, 4)->default(0);
            $table->decimal('total_earnings_amount', 19, 4)->default(0);
            $table->decimal('total_deductions_amount', 19, 4)->default(0);
            $table->decimal('tax_amount', 19, 4)->default(0);
            $table->decimal('statutory_employee_amount', 19, 4)->default(0);
            $table->decimal('statutory_employer_amount', 19, 4)->default(0);
            $table->decimal('net_pay_amount', 19, 4)->default(0);
            $table->json('calculation_trace')->nullable();
            $table->timestamps();
        });

        Schema::create('payroll_item_components', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payroll_item_id')->constrained('payroll_items', indexName: 'fk_pic_item')->cascadeOnDelete();
            $table->foreignId('salary_component_id')->nullable()->constrained('salary_components', indexName: 'fk_pic_sal_comp')->nullOnDelete();
            $table->foreignId('statutory_scheme_id')->nullable()->constrained('statutory_schemes', indexName: 'fk_pic_stat_scheme')->nullOnDelete();
            $table->string('component_code', 60);
            $table->string('component_name', 150);
            $table->enum('entry_type', ['earning', 'deduction', 'tax', 'statutory_employee', 'statutory_employer']);
            $table->decimal('amount', 19, 4);
            $table->boolean('is_taxable')->default(true);
            $table->timestamps();
        });

        Schema::create('payroll_adjustment_types', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 120);
            $table->enum('effect', ['addition', 'deduction']);
            $table->boolean('is_taxable')->default(true);
            $table->timestamps();
        });

        Schema::create('payroll_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('employment_id')->constrained('employments', indexName: 'fk_pa_employment')->restrictOnDelete();
            $table->foreignId('payroll_period_id')->constrained('payroll_periods', indexName: 'fk_pa_period')->restrictOnDelete();
            $table->foreignId('payroll_adjustment_type_id')->constrained('payroll_adjustment_types', indexName: 'fk_pa_adj_type')->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies', indexName: 'fk_pa_currency')->restrictOnDelete();
            $table->decimal('amount', 19, 4);
            $table->text('description');
            $table->enum('status', ['pending', 'approved', 'rejected', 'applied'])->default('pending');
            $table->foreignId('created_by_user_id')->constrained('users', indexName: 'fk_pa_created_by')->restrictOnDelete();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users', indexName: 'fk_pa_approved_by')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('payroll_approvals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained('payroll_runs', indexName: 'fk_pappr_run')->cascadeOnDelete();
            $table->unsignedInteger('step_number');
            $table->foreignId('approver_user_id')->constrained('users', indexName: 'fk_pappr_user')->restrictOnDelete();
            $table->enum('decision', ['approved', 'rejected', 'returned_for_revision']);
            $table->text('comments')->nullable();
            $table->timestamp('decided_at');
        });

        Schema::create('payroll_payment_methods', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 100);
            $table->timestamps();
        });

        Schema::create('payroll_payment_batches', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('payroll_run_id')->constrained('payroll_runs', indexName: 'fk_ppb_run')->restrictOnDelete();
            $table->foreignId('payroll_payment_method_id')->constrained('payroll_payment_methods', indexName: 'fk_ppb_method')->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies', indexName: 'fk_ppb_currency')->restrictOnDelete();
            $table->string('batch_reference', 80)->unique();
            $table->decimal('total_amount', 19, 4);
            $table->enum('status', ['draft', 'initiated', 'partially_confirmed', 'confirmed', 'failed'])->default('draft');
            $table->timestamp('initiated_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payroll_payments', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('payroll_payment_batch_id')->constrained('payroll_payment_batches', indexName: 'fk_ppay_batch')->cascadeOnDelete();
            $table->foreignId('payroll_item_id')->constrained('payroll_items', indexName: 'fk_ppay_item')->restrictOnDelete();
            $table->foreignId('employee_bank_account_id')->nullable()->constrained('employee_bank_accounts', indexName: 'fk_ppay_bank_acct')->nullOnDelete();
            $table->foreignId('currency_id')->constrained('currencies', indexName: 'fk_ppay_currency')->restrictOnDelete();
            $table->decimal('amount', 19, 4);
            $table->string('bank_transaction_reference', 120)->nullable();
            $table->enum('status', ['pending', 'initiated', 'confirmed', 'failed'])->default('pending');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payslips', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('payroll_item_id')->constrained('payroll_items', indexName: 'fk_ps_item')->restrictOnDelete();
            $table->foreignId('employment_id')->constrained('employments', indexName: 'fk_ps_employment')->restrictOnDelete();
            $table->string('payslip_number', 80)->unique();
            $table->unsignedInteger('current_version')->default(1);
            $table->boolean('is_published')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payslip_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payslip_id')->constrained('payslips', indexName: 'fk_psv_payslip')->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->string('disk', 50)->default('local');
            $table->string('storage_key', 500);
            $table->json('snapshot_payload');
            $table->timestamp('generated_at');

            $table->unique(['payslip_id', 'version_number'], 'uq_payslip_version');
        });

        Schema::create('payroll_reconciliations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained('payroll_runs', indexName: 'fk_prec_run')->restrictOnDelete();
            $table->foreignId('reconciled_by_user_id')->constrained('users', indexName: 'fk_prec_user')->restrictOnDelete();
            $table->decimal('expected_total_amount', 19, 4);
            $table->decimal('disbursed_total_amount', 19, 4);
            $table->decimal('variance_amount', 19, 4);
            $table->enum('status', ['matched', 'variance_noted', 'resolved']);
            $table->text('notes')->nullable();
            $table->timestamp('reconciled_at');
        });

        // --- EXTERNAL PAYROLL INTEGRATION DOMAIN ---
        Schema::create('payroll_providers', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 150);
            $table->string('integration_mode', 40);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('payroll_integrations', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('legal_entity_id')->constrained('legal_entities', indexName: 'fk_pint_entity')->cascadeOnDelete();
            $table->foreignId('payroll_provider_id')->constrained('payroll_providers', indexName: 'fk_pint_provider')->restrictOnDelete();
            $table->text('encrypted_credentials')->nullable();
            $table->json('settings')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['legal_entity_id', 'payroll_provider_id'], 'uq_entity_payroll_provider');
        });

        Schema::create('payroll_mappings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payroll_integration_id')->constrained('payroll_integrations', indexName: 'fk_pmap_integration')->cascadeOnDelete();
            $table->string('mapping_type', 50);
            $table->string('internal_code', 100);
            $table->string('external_code', 100);
            $table->json('transform_rules')->nullable();
            $table->timestamps();
        });

        Schema::create('payroll_exports', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('payroll_integration_id')->constrained('payroll_integrations', indexName: 'fk_pexp_integration')->restrictOnDelete();
            $table->foreignId('payroll_period_id')->constrained('payroll_periods', indexName: 'fk_pexp_period')->restrictOnDelete();
            $table->string('file_format', 20);
            $table->string('storage_key', 500)->nullable();
            $table->enum('status', ['pending', 'exported', 'acknowledged', 'failed'])->default('pending');
            $table->foreignId('exported_by_user_id')->constrained('users', indexName: 'fk_pexp_user')->restrictOnDelete();
            $table->timestamp('exported_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payroll_imports', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('payroll_integration_id')->constrained('payroll_integrations', indexName: 'fk_pimp_integration')->restrictOnDelete();
            $table->foreignId('payroll_period_id')->constrained('payroll_periods', indexName: 'fk_pimp_period')->restrictOnDelete();
            $table->string('storage_key', 500);
            $table->enum('status', ['uploaded', 'validated', 'imported', 'failed'])->default('uploaded');
            $table->unsignedInteger('rows_processed')->default(0);
            $table->json('validation_errors')->nullable();
            $table->foreignId('imported_by_user_id')->constrained('users', indexName: 'fk_pimp_user')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('payroll_sync_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payroll_integration_id')->constrained('payroll_integrations', indexName: 'fk_psl_integration')->cascadeOnDelete();
            $table->string('sync_type', 50);
            $table->enum('status', ['success', 'partial', 'failed']);
            $table->text('message')->nullable();
            $table->timestamp('synced_at');
        });

        Schema::create('payroll_webhook_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payroll_integration_id')->nullable()->constrained('payroll_integrations', indexName: 'fk_pwe_integration')->nullOnDelete();
            $table->string('external_event_id', 150)->unique();
            $table->string('event_type', 100);
            $table->json('payload');
            $table->enum('processing_status', ['received', 'processed', 'failed'])->default('received');
            $table->timestamp('received_at');
            $table->timestamp('processed_at')->nullable();
        });

        Schema::create('external_identifiers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payroll_integration_id')->constrained('payroll_integrations', indexName: 'fk_extid_integration')->cascadeOnDelete();
            $table->string('entity_type', 80);
            $table->unsignedBigInteger('internal_id');
            $table->string('external_id', 150);
            $table->timestamps();

            $table->unique(['payroll_integration_id', 'entity_type', 'internal_id'], 'uq_ext_id_internal');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('external_identifiers');
        Schema::dropIfExists('payroll_webhook_events');
        Schema::dropIfExists('payroll_sync_logs');
        Schema::dropIfExists('payroll_imports');
        Schema::dropIfExists('payroll_exports');
        Schema::dropIfExists('payroll_mappings');
        Schema::dropIfExists('payroll_integrations');
        Schema::dropIfExists('payroll_providers');
        Schema::dropIfExists('payroll_reconciliations');
        Schema::dropIfExists('payslip_versions');
        Schema::dropIfExists('payslips');
        Schema::dropIfExists('payroll_payments');
        Schema::dropIfExists('payroll_payment_batches');
        Schema::dropIfExists('payroll_payment_methods');
        Schema::dropIfExists('payroll_approvals');
        Schema::dropIfExists('payroll_adjustments');
        Schema::dropIfExists('payroll_adjustment_types');
        Schema::dropIfExists('payroll_item_components');
        Schema::dropIfExists('payroll_items');
        Schema::dropIfExists('payroll_run_employees');
        Schema::dropIfExists('payroll_runs');
        Schema::dropIfExists('payroll_periods');
        Schema::dropIfExists('payroll_rule_parameters');
        Schema::dropIfExists('payroll_calculation_rules');
        Schema::dropIfExists('payroll_calendar_rules');
        Schema::dropIfExists('tax_profiles');
        Schema::dropIfExists('statutory_contribution_rules');
        Schema::dropIfExists('tax_brackets');
        Schema::dropIfExists('tax_rule_sets');
        Schema::dropIfExists('statutory_schemes');
        Schema::dropIfExists('statutory_authorities');
        Schema::dropIfExists('salary_revision_history');
        Schema::dropIfExists('employee_compensation_components');
        Schema::dropIfExists('employee_compensations');
        Schema::dropIfExists('salary_structure_components');
        Schema::dropIfExists('salary_structures');
        Schema::dropIfExists('salary_components');
        Schema::dropIfExists('calculation_methods');
        Schema::dropIfExists('component_types');
        Schema::dropIfExists('pay_grade_ranges');
        Schema::dropIfExists('pay_grades');
        Schema::dropIfExists('pay_frequencies');
    }
};
