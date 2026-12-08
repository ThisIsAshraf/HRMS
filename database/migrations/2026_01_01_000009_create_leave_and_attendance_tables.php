<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // --- LEAVE MANAGEMENT DOMAIN ---
        Schema::create('leave_types', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('country_id')->nullable()->constrained('countries', indexName: 'fk_lt_country')->nullOnDelete();
            $table->string('code', 50); // annual, sick, casual, unpaid, maternity, paternity, bereavement
            $table->string('name', 120);
            $table->boolean('is_paid')->default(true);
            $table->boolean('requires_attachment')->default(false);
            $table->boolean('allow_half_day')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['country_id', 'code'], 'uq_leave_type_country_code');
        });

        Schema::create('leave_policies', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('legal_entity_id')->constrained('legal_entities', indexName: 'fk_lp_legal_entity')->restrictOnDelete();
            $table->foreignId('leave_type_id')->constrained('leave_types', indexName: 'fk_lp_leave_type')->restrictOnDelete();
            $table->string('code', 50);
            $table->string('name', 150);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['legal_entity_id', 'code'], 'uq_leave_policy_code');
        });

        Schema::create('leave_policy_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('leave_policy_id')->constrained('leave_policies', indexName: 'fk_lpv_policy')->cascadeOnDelete();
            $table->unsignedInteger('version_number')->default(1);
            $table->decimal('annual_entitlement_days', 6, 2);
            $table->enum('accrual_frequency', ['upfront_yearly', 'monthly', 'biweekly', 'per_worked_days'])->default('monthly');
            $table->boolean('allow_carry_forward')->default(false);
            $table->decimal('max_carry_forward_days', 6, 2)->default(0);
            $table->unsignedInteger('carry_forward_expiry_months')->nullable();
            $table->boolean('allow_encashment')->default(false);
            $table->decimal('max_encashment_days', 6, 2)->default(0);
            $table->boolean('allow_negative_balance')->default(false);
            $table->unsignedInteger('min_service_days_eligibility')->default(0);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();

            $table->unique(['leave_policy_id', 'version_number'], 'uq_leave_policy_version');
        });

        Schema::create('leave_policy_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employment_id')->constrained('employments', indexName: 'fk_lpa_employment')->cascadeOnDelete();
            $table->foreignId('leave_policy_id')->constrained('leave_policies', indexName: 'fk_lpa_policy')->restrictOnDelete();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();

            $table->index(['employment_id', 'effective_from'], 'idx_lpa_emp_dates');
        });

        Schema::create('leave_entitlements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employment_id')->constrained('employments', indexName: 'fk_le_employment')->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained('leave_types', indexName: 'fk_le_leave_type')->restrictOnDelete();
            $table->foreignId('leave_policy_version_id')->constrained('leave_policy_versions', indexName: 'fk_le_policy_ver')->restrictOnDelete();
            $table->unsignedSmallInteger('leave_year');
            $table->decimal('entitled_days', 6, 2)->default(0);
            $table->decimal('carried_forward_days', 6, 2)->default(0);
            $table->decimal('accrued_days', 6, 2)->default(0);
            $table->decimal('used_days', 6, 2)->default(0);
            $table->decimal('pending_days', 6, 2)->default(0);
            $table->decimal('encashed_days', 6, 2)->default(0);
            $table->decimal('available_balance_days', 6, 2)->default(0);
            $table->timestamps();

            $table->unique(['employment_id', 'leave_type_id', 'leave_year'], 'uq_emp_leave_year');
        });

        Schema::create('leave_accrual_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('leave_policy_version_id')->constrained('leave_policy_versions', indexName: 'fk_lar_policy_ver')->cascadeOnDelete();
            $table->decimal('accrual_units', 6, 4);
            $table->unsignedTinyInteger('accrual_day_of_month')->default(1);
            $table->boolean('prorate_mid_period_joiners')->default(true);
            $table->timestamps();
        });

        Schema::create('leave_accrual_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('leave_entitlement_id')->constrained('leave_entitlements', indexName: 'fk_lat_entitlement')->cascadeOnDelete();
            $table->date('accrual_date');
            $table->decimal('accrued_units', 6, 4);
            $table->string('reference_period', 30);
            $table->timestamps();
        });

        Schema::create('holiday_calendars', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('country_id')->constrained('countries', indexName: 'fk_hc_country')->restrictOnDelete();
            $table->foreignId('legal_entity_id')->nullable()->constrained('legal_entities', indexName: 'fk_hc_legal_entity')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches', indexName: 'fk_hc_branch')->nullOnDelete();
            $table->unsignedSmallInteger('calendar_year');
            $table->string('name', 150);
            $table->json('weekend_days'); // e.g., ["saturday","sunday"] or ["friday","saturday"]
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('public_holidays', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('holiday_calendar_id')->constrained('holiday_calendars', indexName: 'fk_ph_calendar')->cascadeOnDelete();
            $table->date('holiday_date');
            $table->string('name', 150);
            $table->enum('holiday_type', ['public', 'national', 'regional', 'company_observed', 'optional'])->default('public');
            $table->boolean('is_half_day')->default(false);
            $table->timestamps();

            $table->unique(['holiday_calendar_id', 'holiday_date'], 'uq_calendar_holiday_date');
        });

        Schema::create('holiday_calendar_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employment_id')->constrained('employments', indexName: 'fk_hca_employment')->cascadeOnDelete();
            $table->foreignId('holiday_calendar_id')->constrained('holiday_calendars', indexName: 'fk_hca_calendar')->restrictOnDelete();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();
        });

        Schema::create('leave_requests', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('employment_id')->constrained('employments', indexName: 'fk_lr_employment')->restrictOnDelete();
            $table->foreignId('leave_type_id')->constrained('leave_types', indexName: 'fk_lr_leave_type')->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('total_days', 6, 2);
            $table->text('reason')->nullable();
            $table->string('attachment_storage_key', 500)->nullable();
            $table->enum('status', ['draft', 'pending', 'approved', 'rejected', 'cancelled'])->default('pending');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->index(['employment_id', 'status', 'start_date'], 'idx_leave_req_emp_status');
        });

        Schema::create('leave_request_days', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('leave_request_id')->constrained('leave_requests', indexName: 'fk_lrd_request')->cascadeOnDelete();
            $table->date('leave_date');
            $table->enum('day_portion', ['full_day', 'first_half', 'second_half'])->default('full_day');
            $table->decimal('day_value', 4, 2)->default(1.00);
            $table->timestamps();

            $table->unique(['leave_request_id', 'leave_date'], 'uq_leave_req_day');
        });

        Schema::create('leave_request_approvals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('leave_request_id')->constrained('leave_requests', indexName: 'fk_lra_request')->cascadeOnDelete();
            $table->unsignedInteger('step_number');
            $table->foreignId('approver_user_id')->constrained('users', indexName: 'fk_lra_approver')->restrictOnDelete();
            $table->enum('decision', ['approved', 'rejected']);
            $table->text('comments')->nullable();
            $table->timestamp('decided_at');
        });

        Schema::create('leave_transactions', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('leave_entitlement_id')->constrained('leave_entitlements', indexName: 'fk_ltx_entitlement')->restrictOnDelete();
            $table->foreignId('leave_request_id')->nullable()->constrained('leave_requests', indexName: 'fk_ltx_request')->nullOnDelete();
            $table->enum('transaction_type', ['opening', 'accrual', 'debit_leave_taken', 'credit_cancellation', 'carry_forward', 'encashment', 'manual_adjustment', 'expiry']);
            $table->decimal('days_delta', 6, 2); // Positive for credit, negative for debit
            $table->decimal('balance_after', 6, 2);
            $table->text('remarks')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users', indexName: 'fk_ltx_user')->nullOnDelete();
            $table->timestamp('occurred_at');
        });

        Schema::create('leave_carry_forward', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employment_id')->constrained('employments', indexName: 'fk_lcf_employment')->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained('leave_types', indexName: 'fk_lcf_leave_type')->restrictOnDelete();
            $table->unsignedSmallInteger('from_year');
            $table->unsignedSmallInteger('to_year');
            $table->decimal('carried_days', 6, 2);
            $table->date('expires_on_date')->nullable();
            $table->timestamps();
        });

        Schema::create('leave_encashments', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('employment_id')->constrained('employments', indexName: 'fk_lenc_employment')->restrictOnDelete();
            $table->foreignId('leave_type_id')->constrained('leave_types', indexName: 'fk_lenc_leave_type')->restrictOnDelete();
            $table->unsignedSmallInteger('leave_year');
            $table->decimal('encashed_days', 6, 2);
            $table->foreignId('currency_id')->constrained('currencies', indexName: 'fk_lenc_currency')->restrictOnDelete();
            $table->decimal('payout_amount', 19, 4);
            $table->enum('status', ['pending', 'approved', 'paid', 'rejected'])->default('pending');
            $table->timestamps();
        });

        // --- ATTENDANCE & WORKING SCHEDULE DOMAIN ---
        Schema::create('attendance_sources', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique(); // web_portal, mobile_pwa, biometric_device, api_import, manual_entry
            $table->string('name', 100);
            $table->timestamps();
        });

        Schema::create('attendance_devices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches', indexName: 'fk_adev_branch')->restrictOnDelete();
            $table->string('device_code', 60)->unique();
            $table->string('name', 150);
            $table->string('ip_address', 45)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_heartbeat_at')->nullable();
            $table->timestamps();
        });

        Schema::create('shifts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities', indexName: 'fk_shf_legal_entity')->restrictOnDelete();
            $table->string('code', 50);
            $table->string('name', 120);
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedInteger('break_duration_minutes')->default(60);
            $table->unsignedInteger('grace_late_minutes')->default(15);
            $table->unsignedInteger('grace_early_minutes')->default(15);
            $table->boolean('is_overnight')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['legal_entity_id', 'code'], 'uq_shift_entity_code');
        });

        Schema::create('shift_patterns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities', indexName: 'fk_sp_legal_entity')->restrictOnDelete();
            $table->string('name', 150);
            $table->json('weekly_schedule'); // Maps mon..sun -> shift_id or null (off day)
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('shift_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employment_id')->constrained('employments', indexName: 'fk_sa_employment')->cascadeOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('shifts', indexName: 'fk_sa_shift')->nullOnDelete();
            $table->foreignId('shift_pattern_id')->nullable()->constrained('shift_patterns', indexName: 'fk_sa_pattern')->nullOnDelete();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();
        });

        Schema::create('attendance_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employment_id')->constrained('employments', indexName: 'fk_ar_employment')->cascadeOnDelete();
            $table->foreignId('attendance_source_id')->constrained('attendance_sources', indexName: 'fk_ar_source')->restrictOnDelete();
            $table->foreignId('attendance_device_id')->nullable()->constrained('attendance_devices', indexName: 'fk_ar_device')->nullOnDelete();
            $table->date('work_date');
            $table->timestamp('clock_in_at_utc')->nullable();
            $table->timestamp('clock_out_at_utc')->nullable();
            $table->string('work_timezone', 100);
            $table->unsignedInteger('worked_minutes')->default(0);
            $table->unsignedInteger('late_minutes')->default(0);
            $table->unsignedInteger('early_departure_minutes')->default(0);
            $table->unsignedInteger('overtime_minutes')->default(0);
            $table->enum('status', ['present', 'absent', 'half_day', 'on_leave', 'holiday', 'weekend'])->default('present');
            $table->decimal('clock_in_latitude', 10, 7)->nullable();
            $table->decimal('clock_in_longitude', 10, 7)->nullable();
            $table->timestamps();

            $table->unique(['employment_id', 'work_date'], 'uq_emp_work_date');
        });

        Schema::create('attendance_corrections', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('employment_id')->constrained('employments', indexName: 'fk_ac_employment')->cascadeOnDelete();
            $table->foreignId('attendance_record_id')->nullable()->constrained('attendance_records', indexName: 'fk_ac_record')->nullOnDelete();
            $table->date('work_date');
            $table->timestamp('requested_clock_in_utc')->nullable();
            $table->timestamp('requested_clock_out_utc')->nullable();
            $table->text('reason');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->timestamps();
        });

        Schema::create('attendance_correction_approvals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attendance_correction_id')->constrained('attendance_corrections', indexName: 'fk_aca_correction')->cascadeOnDelete();
            $table->foreignId('approver_user_id')->constrained('users', indexName: 'fk_aca_approver')->restrictOnDelete();
            $table->enum('decision', ['approved', 'rejected']);
            $table->text('comments')->nullable();
            $table->timestamp('decided_at');
        });

        Schema::create('timesheets', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('employment_id')->constrained('employments', indexName: 'fk_ts_employment')->cascadeOnDelete();
            $table->date('period_start_date');
            $table->date('period_end_date');
            $table->decimal('total_regular_hours', 7, 2)->default(0);
            $table->decimal('total_overtime_hours', 7, 2)->default(0);
            $table->enum('status', ['draft', 'submitted', 'approved', 'rejected', 'locked'])->default('draft');
            $table->timestamps();

            $table->unique(['employment_id', 'period_start_date', 'period_end_date'], 'uq_emp_timesheet_period');
        });

        Schema::create('timesheet_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('timesheet_id')->constrained('timesheets', indexName: 'fk_tse_timesheet')->cascadeOnDelete();
            $table->foreignId('cost_centre_id')->nullable()->constrained('cost_centres', indexName: 'fk_tse_cost_centre')->nullOnDelete();
            $table->date('entry_date');
            $table->decimal('regular_hours', 5, 2)->default(0);
            $table->decimal('overtime_hours', 5, 2)->default(0);
            $table->string('task_description', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('overtime_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('country_id')->constrained('countries', indexName: 'fk_otr_country')->restrictOnDelete();
            $table->foreignId('legal_entity_id')->nullable()->constrained('legal_entities', indexName: 'fk_otr_entity')->nullOnDelete();
            $table->string('code', 50);
            $table->string('name', 150);
            $table->decimal('weekday_multiplier', 4, 2)->default(1.50);
            $table->decimal('weekend_multiplier', 4, 2)->default(2.00);
            $table->decimal('holiday_multiplier', 4, 2)->default(2.00);
            $table->unsignedInteger('daily_threshold_minutes')->default(480);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('overtime_requests', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('employment_id')->constrained('employments', indexName: 'fk_otreq_employment')->cascadeOnDelete();
            $table->date('overtime_date');
            $table->decimal('requested_hours', 5, 2);
            $table->decimal('approved_hours', 5, 2)->nullable();
            $table->text('reason');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->timestamps();
        });

        Schema::create('overtime_approvals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('overtime_request_id')->constrained('overtime_requests', indexName: 'fk_ota_request')->cascadeOnDelete();
            $table->foreignId('approver_user_id')->constrained('users', indexName: 'fk_ota_approver')->restrictOnDelete();
            $table->enum('decision', ['approved', 'rejected']);
            $table->text('comments')->nullable();
            $table->timestamp('decided_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('overtime_approvals');
        Schema::dropIfExists('overtime_requests');
        Schema::dropIfExists('overtime_rules');
        Schema::dropIfExists('timesheet_entries');
        Schema::dropIfExists('timesheets');
        Schema::dropIfExists('attendance_correction_approvals');
        Schema::dropIfExists('attendance_corrections');
        Schema::dropIfExists('attendance_records');
        Schema::dropIfExists('shift_assignments');
        Schema::dropIfExists('shift_patterns');
        Schema::dropIfExists('shifts');
        Schema::dropIfExists('attendance_devices');
        Schema::dropIfExists('attendance_sources');
        Schema::dropIfExists('leave_encashments');
        Schema::dropIfExists('leave_carry_forward');
        Schema::dropIfExists('leave_transactions');
        Schema::dropIfExists('leave_request_approvals');
        Schema::dropIfExists('leave_request_days');
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('holiday_calendar_assignments');
        Schema::dropIfExists('public_holidays');
        Schema::dropIfExists('holiday_calendars');
        Schema::dropIfExists('leave_accrual_transactions');
        Schema::dropIfExists('leave_accrual_rules');
        Schema::dropIfExists('leave_entitlements');
        Schema::dropIfExists('leave_policy_assignments');
        Schema::dropIfExists('leave_policy_versions');
        Schema::dropIfExists('leave_policies');
        Schema::dropIfExists('leave_types');
    }
};
