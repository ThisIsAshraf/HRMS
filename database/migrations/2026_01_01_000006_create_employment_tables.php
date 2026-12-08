<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employment_statuses', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique(); // active, probation, on_leave, resigned, terminated, retired
            $table->string('name', 100);
            $table->boolean('is_active_workforce')->default(true);
            $table->timestamps();
        });

        Schema::create('contract_types', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('country_id')->nullable()->constrained('countries')->nullOnDelete();
            $table->string('code', 50)->unique(); // permanent, fixed_term, consultancy, internship, seasonal
            $table->string('name', 100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('termination_reasons', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique(); // voluntary_resignation, end_of_contract, redundancy, performance, misconduct, mutual_separation, intercompany_transfer
            $table->string('name', 150);
            $table->boolean('is_voluntary')->default(true);
            $table->boolean('is_eligible_for_rehire')->default(true);
            $table->timestamps();
        });

        Schema::create('employments', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('person_id')->constrained('persons')->restrictOnDelete();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('employee_number', 50);
            $table->foreignId('employment_type_id')->constrained('employment_types')->restrictOnDelete();
            $table->foreignId('employment_status_id')->constrained('employment_statuses')->restrictOnDelete();
            $table->date('hire_date');
            $table->date('employment_start_date');
            $table->date('employment_end_date')->nullable();
            $table->string('work_timezone', 100)->default('UTC');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['legal_entity_id', 'employee_number'], 'uq_employee_number');
            $table->unique(['id', 'legal_entity_id'], 'uq_employment_id_legal_entity');
            $table->index(['person_id', 'employment_status_id'], 'idx_employments_person_status');
            $table->index(['hire_date'], 'idx_employee_hire_date');
        });

        Schema::create('employment_numbers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employment_id')->constrained('employments')->cascadeOnDelete();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('employee_number', 50);
            $table->boolean('is_primary')->default(true);
            $table->date('assigned_date');
            $table->timestamps();

            $table->unique(['legal_entity_id', 'employee_number'], 'uq_emp_num_registry');
        });

        Schema::create('employment_contracts', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('employment_id')->constrained('employments')->cascadeOnDelete();
            $table->foreignId('contract_type_id')->constrained('contract_types')->restrictOnDelete();
            $table->string('contract_number', 80)->nullable();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->decimal('weekly_working_hours', 5, 2)->default(40.00);
            $table->unsignedInteger('notice_period_days')->default(30);
            $table->enum('status', ['draft', 'active', 'expired', 'terminated', 'renewed'])->default('active');
            $table->text('terms_summary')->nullable();
            $table->timestamps();
        });

        Schema::create('probation_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employment_id')->constrained('employments')->cascadeOnDelete();
            $table->date('start_date');
            $table->date('initial_end_date');
            $table->date('extended_end_date')->nullable();
            $table->date('confirmed_date')->nullable();
            $table->enum('outcome', ['pending', 'confirmed', 'extended', 'failed'])->default('pending');
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('employee_assignments', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('employment_id')->constrained('employments')->cascadeOnDelete();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->foreignId('job_position_id')->constrained('job_positions')->restrictOnDelete();
            $table->foreignId('job_grade_id')->nullable()->constrained('job_grades')->nullOnDelete();
            $table->foreignId('cost_centre_id')->nullable()->constrained('cost_centres')->nullOnDelete();
            $table->boolean('is_primary')->default(true);
            $table->decimal('allocation_percentage', 5, 2)->default(100.00);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('change_reason', 100)->nullable();
            $table->timestamps();

            $table->index(['department_id', 'effective_from', 'effective_to'], 'idx_assignments_department_dates');
            $table->index(['employment_id', 'is_primary', 'effective_from'], 'idx_assignments_emp_primary');
        });

        Schema::create('assignment_managers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_assignment_id')->constrained('employee_assignments')->cascadeOnDelete();
            $table->foreignId('manager_employment_id')->constrained('employments')->restrictOnDelete();
            $table->enum('reporting_type', ['primary', 'dotted_line', 'functional'])->default('primary');
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();

            $table->index(['manager_employment_id', 'effective_from', 'effective_to'], 'idx_mgr_reporting_dates');
        });

        Schema::create('employee_status_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employment_id')->constrained('employments')->cascadeOnDelete();
            $table->foreignId('from_status_id')->nullable()->constrained('employment_statuses')->nullOnDelete();
            $table->foreignId('to_status_id')->constrained('employment_statuses')->restrictOnDelete();
            $table->date('effective_date');
            $table->text('reason')->nullable();
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('employee_transfers', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('person_id')->constrained('persons')->restrictOnDelete();
            $table->foreignId('from_employment_id')->constrained('employments')->restrictOnDelete();
            $table->foreignId('to_employment_id')->nullable()->constrained('employments')->nullOnDelete();
            $table->enum('transfer_type', ['internal_branch', 'internal_department', 'intercompany_country']);
            $table->date('effective_date');
            $table->enum('status', ['pending', 'approved', 'rejected', 'completed'])->default('pending');
            $table->text('notes')->nullable();
            $table->foreignId('initiated_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('employee_promotions', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('employment_id')->constrained('employments')->cascadeOnDelete();
            $table->foreignId('from_job_position_id')->nullable()->constrained('job_positions')->nullOnDelete();
            $table->foreignId('to_job_position_id')->constrained('job_positions')->restrictOnDelete();
            $table->foreignId('from_job_grade_id')->nullable()->constrained('job_grades')->nullOnDelete();
            $table->foreignId('to_job_grade_id')->nullable()->constrained('job_grades')->nullOnDelete();
            $table->date('effective_date');
            $table->enum('status', ['pending', 'approved', 'rejected', 'applied'])->default('pending');
            $table->text('justification')->nullable();
            $table->timestamps();
        });

        Schema::create('employee_terminations', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('employment_id')->constrained('employments')->restrictOnDelete();
            $table->foreignId('termination_reason_id')->constrained('termination_reasons')->restrictOnDelete();
            $table->date('resignation_submitted_date')->nullable();
            $table->date('last_working_date');
            $table->date('termination_effective_date');
            $table->boolean('is_eligible_for_rehire')->default(true);
            $table->enum('status', ['initiated', 'clearance_pending', 'approved', 'completed'])->default('initiated');
            $table->text('remarks')->nullable();
            $table->foreignId('processed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('rehire_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('person_id')->constrained('persons')->restrictOnDelete();
            $table->foreignId('previous_employment_id')->constrained('employments')->restrictOnDelete();
            $table->foreignId('new_employment_id')->constrained('employments')->restrictOnDelete();
            $table->date('rehire_date');
            $table->boolean('recognize_prior_service')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rehire_records');
        Schema::dropIfExists('employee_terminations');
        Schema::dropIfExists('employee_promotions');
        Schema::dropIfExists('employee_transfers');
        Schema::dropIfExists('employee_status_history');
        Schema::dropIfExists('assignment_managers');
        Schema::dropIfExists('employee_assignments');
        Schema::dropIfExists('probation_periods');
        Schema::dropIfExists('employment_contracts');
        Schema::dropIfExists('employment_numbers');
        Schema::dropIfExists('employments');
        Schema::dropIfExists('termination_reasons');
        Schema::dropIfExists('contract_types');
        Schema::dropIfExists('employment_statuses');
    }
};
