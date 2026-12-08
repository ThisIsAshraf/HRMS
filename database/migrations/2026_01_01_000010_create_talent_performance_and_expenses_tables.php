<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // --- RECRUITMENT DOMAIN ---
        Schema::create('job_requisitions', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('legal_entity_id')->constrained('legal_entities', indexName: 'fk_jr_legal_entity')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches', indexName: 'fk_jr_branch')->nullOnDelete();
            $table->foreignId('department_id')->constrained('departments', indexName: 'fk_jr_department')->restrictOnDelete();
            $table->foreignId('job_position_id')->constrained('job_positions', indexName: 'fk_jr_position')->restrictOnDelete();
            $table->string('requisition_code', 50);
            $table->unsignedInteger('headcount_requested')->default(1);
            $table->date('target_hire_date')->nullable();
            $table->text('justification')->nullable();
            $table->enum('status', ['draft', 'pending_approval', 'approved', 'rejected', 'closed'])->default('draft');
            $table->foreignId('requested_by_user_id')->constrained('users', indexName: 'fk_jr_user')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['legal_entity_id', 'requisition_code'], 'uq_job_req_code');
        });

        Schema::create('job_openings', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('job_requisition_id')->constrained('job_requisitions', indexName: 'fk_jo_requisition')->restrictOnDelete();
            $table->string('title', 200);
            $table->string('slug', 220)->unique();
            $table->longText('description');
            $table->enum('visibility', ['internal', 'external', 'both'])->default('both');
            $table->enum('status', ['draft', 'published', 'paused', 'closed'])->default('draft');
            $table->date('published_at')->nullable();
            $table->date('closes_at')->nullable();
            $table->timestamps();
        });

        Schema::create('candidates', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('linked_person_id')->nullable()->constrained('persons', indexName: 'fk_cand_person')->nullOnDelete();
            $table->string('first_name', 100);
            $table->string('last_name', 100)->nullable();
            $table->string('primary_email', 191)->index();
            $table->string('primary_phone', 50)->nullable();
            $table->string('source', 80)->nullable(); // career_portal, linkedin, referral, agency
            $table->boolean('is_blacklisted')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('candidate_contacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('candidate_id')->constrained('candidates', indexName: 'fk_cc_candidate')->cascadeOnDelete();
            $table->string('contact_type', 40);
            $table->string('value', 255);
            $table->timestamps();
        });

        Schema::create('candidate_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('candidate_id')->constrained('candidates', indexName: 'fk_cdoc_candidate')->cascadeOnDelete();
            $table->string('document_type', 60); // cv, cover_letter, portfolio, certificate
            $table->string('disk', 50)->default('local');
            $table->string('storage_key', 500);
            $table->string('original_filename', 255);
            $table->timestamps();
        });

        Schema::create('application_stages', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique(); // applied, screening, interview_1, technical_test, final_interview, offer, hired, rejected
            $table->string('name', 100);
            $table->unsignedInteger('sort_order')->default(1);
            $table->boolean('is_terminal')->default(false);
            $table->timestamps();
        });

        Schema::create('applications', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('job_opening_id')->constrained('job_openings', indexName: 'fk_app_opening')->restrictOnDelete();
            $table->foreignId('candidate_id')->constrained('candidates', indexName: 'fk_app_candidate')->restrictOnDelete();
            $table->foreignId('current_stage_id')->constrained('application_stages', indexName: 'fk_app_stage')->restrictOnDelete();
            $table->enum('status', ['active', 'offered', 'hired', 'rejected', 'withdrawn'])->default('active');
            $table->timestamp('applied_at');
            $table->timestamps();

            $table->unique(['job_opening_id', 'candidate_id'], 'uq_opening_candidate');
        });

        Schema::create('application_stage_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('application_id')->constrained('applications', indexName: 'fk_ash_application')->cascadeOnDelete();
            $table->foreignId('from_stage_id')->nullable()->constrained('application_stages', indexName: 'fk_ash_from_stage')->nullOnDelete();
            $table->foreignId('to_stage_id')->constrained('application_stages', indexName: 'fk_ash_to_stage')->restrictOnDelete();
            $table->foreignId('changed_by_user_id')->constrained('users', indexName: 'fk_ash_user')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('changed_at');
        });

        Schema::create('interviews', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('application_id')->constrained('applications', indexName: 'fk_int_application')->cascadeOnDelete();
            $table->string('round_name', 100);
            $table->enum('interview_mode', ['in_person', 'video', 'phone'])->default('video');
            $table->timestamp('scheduled_start_utc');
            $table->timestamp('scheduled_end_utc');
            $table->string('timezone', 100);
            $table->string('meeting_link_or_location', 255)->nullable();
            $table->enum('status', ['scheduled', 'completed', 'cancelled', 'no_show'])->default('scheduled');
            $table->timestamps();
        });

        Schema::create('interview_feedback', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('interview_id')->constrained('interviews', indexName: 'fk_ifb_interview')->cascadeOnDelete();
            $table->foreignId('interviewer_user_id')->constrained('users', indexName: 'fk_ifb_user')->restrictOnDelete();
            $table->unsignedTinyInteger('rating_score')->nullable(); // 1-5
            $table->enum('recommendation', ['strong_hire', 'hire', 'neutral', 'no_hire']);
            $table->text('comments')->nullable();
            $table->timestamp('submitted_at');
        });

        Schema::create('job_offers', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('application_id')->constrained('applications', indexName: 'fk_joff_application')->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies', indexName: 'fk_joff_currency')->restrictOnDelete();
            $table->decimal('offered_gross_salary', 19, 4);
            $table->date('proposed_joining_date');
            $table->date('offer_expiry_date');
            $table->enum('status', ['draft', 'sent', 'accepted', 'declined', 'expired'])->default('draft');
            $table->string('offer_letter_storage_key', 500)->nullable();
            $table->timestamps();
        });

        // --- ONBOARDING & OFFBOARDING DOMAIN ---
        Schema::create('onboarding_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->nullable()->constrained('legal_entities', indexName: 'fk_obt_entity')->nullOnDelete();
            $table->string('name', 150);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('onboarding_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('onboarding_template_id')->constrained('onboarding_templates', indexName: 'fk_obtask_tmpl')->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('responsible_role', 60); // hr, it, manager, employee, finance
            $table->integer('due_days_offset')->default(0);
            $table->unsignedInteger('sort_order')->default(1);
            $table->timestamps();
        });

        Schema::create('employee_onboarding', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('employment_id')->constrained('employments', indexName: 'fk_eob_employment')->cascadeOnDelete();
            $table->foreignId('onboarding_template_id')->constrained('onboarding_templates', indexName: 'fk_eob_template')->restrictOnDelete();
            $table->enum('status', ['in_progress', 'completed', 'cancelled'])->default('in_progress');
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('onboarding_task_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_onboarding_id')->constrained('employee_onboarding', indexName: 'fk_obta_onboard')->cascadeOnDelete();
            $table->foreignId('onboarding_task_id')->constrained('onboarding_tasks', indexName: 'fk_obta_task')->restrictOnDelete();
            $table->foreignId('assigned_to_user_id')->nullable()->constrained('users', indexName: 'fk_obta_user')->nullOnDelete();
            $table->date('due_date')->nullable();
            $table->enum('status', ['pending', 'in_progress', 'completed', 'skipped'])->default('pending');
            $table->timestamp('completed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('offboarding_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->nullable()->constrained('legal_entities', indexName: 'fk_offt_entity')->nullOnDelete();
            $table->string('name', 150);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('employee_offboarding', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('employment_id')->constrained('employments', indexName: 'fk_eoff_employment')->restrictOnDelete();
            $table->foreignId('employee_termination_id')->constrained('employee_terminations', indexName: 'fk_eoff_term')->restrictOnDelete();
            $table->foreignId('offboarding_template_id')->nullable()->constrained('offboarding_templates', indexName: 'fk_eoff_tmpl')->nullOnDelete();
            $table->enum('status', ['in_progress', 'cleared', 'completed'])->default('in_progress');
            $table->timestamps();
        });

        Schema::create('exit_clearances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_offboarding_id')->constrained('employee_offboarding', indexName: 'fk_eclear_off')->cascadeOnDelete();
            $table->string('department_or_area', 100); // IT Assets, Finance, Admin, Line Manager
            $table->string('clearance_item', 200);
            $table->enum('status', ['pending', 'cleared', 'issues_noted'])->default('pending');
            $table->foreignId('cleared_by_user_id')->nullable()->constrained('users', indexName: 'fk_eclear_user')->nullOnDelete();
            $table->timestamp('cleared_at')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();
        });

        Schema::create('exit_interviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_offboarding_id')->constrained('employee_offboarding', indexName: 'fk_eint_off')->cascadeOnDelete();
            $table->foreignId('conducted_by_user_id')->constrained('users', indexName: 'fk_eint_user')->restrictOnDelete();
            $table->date('interview_date');
            $table->json('responses')->nullable();
            $table->text('summary_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('final_settlements', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('employee_offboarding_id')->constrained('employee_offboarding', indexName: 'fk_fset_off')->restrictOnDelete();
            $table->foreignId('payroll_run_id')->nullable()->constrained('payroll_runs', indexName: 'fk_fset_run')->nullOnDelete();
            $table->foreignId('currency_id')->constrained('currencies', indexName: 'fk_fset_currency')->restrictOnDelete();
            $table->decimal('unpaid_salary_amount', 19, 4)->default(0);
            $table->decimal('leave_encashment_amount', 19, 4)->default(0);
            $table->decimal('severance_or_gratuity_amount', 19, 4)->default(0);
            $table->decimal('deductions_amount', 19, 4)->default(0);
            $table->decimal('net_settlement_amount', 19, 4)->default(0);
            $table->enum('status', ['draft', 'approved', 'paid'])->default('draft');
            $table->timestamps();
        });

        // --- PERFORMANCE MANAGEMENT DOMAIN ---
        Schema::create('review_cycles', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('organization_group_id')->constrained('organization_groups', indexName: 'fk_rc_org_group')->restrictOnDelete();
            $table->string('name', 150);
            $table->date('period_start_date');
            $table->date('period_end_date');
            $table->enum('status', ['draft', 'active', 'calibration', 'closed'])->default('draft');
            $table->timestamps();
        });

        Schema::create('review_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('review_template_sections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('review_template_id')->constrained('review_templates', indexName: 'fk_rts_template')->cascadeOnDelete();
            $table->string('title', 150);
            $table->decimal('weight_percentage', 5, 2)->default(0);
            $table->unsignedInteger('sort_order')->default(1);
            $table->timestamps();
        });

        Schema::create('review_questions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('review_template_section_id')->constrained('review_template_sections', indexName: 'fk_rq_section')->cascadeOnDelete();
            $table->text('question_text');
            $table->enum('answer_type', ['rating_1_5', 'text', 'percentage'])->default('rating_1_5');
            $table->unsignedInteger('sort_order')->default(1);
            $table->timestamps();
        });

        Schema::create('performance_reviews', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('review_cycle_id')->constrained('review_cycles', indexName: 'fk_pr_cycle')->restrictOnDelete();
            $table->foreignId('employment_id')->constrained('employments', indexName: 'fk_pr_employment')->restrictOnDelete();
            $table->foreignId('review_template_id')->constrained('review_templates', indexName: 'fk_pr_template')->restrictOnDelete();
            $table->foreignId('reviewer_employment_id')->nullable()->constrained('employments', indexName: 'fk_pr_reviewer')->nullOnDelete();
            $table->decimal('self_rating', 4, 2)->nullable();
            $table->decimal('manager_rating', 4, 2)->nullable();
            $table->decimal('final_rating', 4, 2)->nullable();
            $table->enum('status', ['not_started', 'self_assessment', 'manager_review', 'completed'])->default('not_started');
            $table->timestamps();
        });

        Schema::create('performance_review_answers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('performance_review_id')->constrained('performance_reviews', indexName: 'fk_pra_review')->cascadeOnDelete();
            $table->foreignId('review_question_id')->constrained('review_questions', indexName: 'fk_pra_question')->restrictOnDelete();
            $table->enum('respondent_role', ['self', 'manager']);
            $table->decimal('numeric_value', 6, 2)->nullable();
            $table->text('text_value')->nullable();
            $table->timestamps();
        });

        Schema::create('performance_goals', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('employment_id')->constrained('employments', indexName: 'fk_pg_employment')->cascadeOnDelete();
            $table->foreignId('review_cycle_id')->nullable()->constrained('review_cycles', indexName: 'fk_pg_cycle')->nullOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->decimal('weight_percentage', 5, 2)->default(0);
            $table->unsignedTinyInteger('progress_percentage')->default(0);
            $table->date('due_date')->nullable();
            $table->enum('status', ['draft', 'active', 'completed', 'cancelled'])->default('active');
            $table->timestamps();
        });

        Schema::create('performance_goal_updates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('performance_goal_id')->constrained('performance_goals', indexName: 'fk_pgu_goal')->cascadeOnDelete();
            $table->unsignedTinyInteger('progress_percentage');
            $table->text('update_notes')->nullable();
            $table->foreignId('updated_by_user_id')->constrained('users', indexName: 'fk_pgu_user')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('performance_feedback', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employment_id')->constrained('employments', indexName: 'fk_pfb_employment')->cascadeOnDelete();
            $table->foreignId('given_by_user_id')->constrained('users', indexName: 'fk_pfb_user')->restrictOnDelete();
            $table->enum('feedback_type', ['praise', 'constructive', 'peer_360']);
            $table->text('comments');
            $table->boolean('is_private')->default(false);
            $table->timestamps();
        });

        Schema::create('improvement_plans', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('employment_id')->constrained('employments', indexName: 'fk_pip_employment')->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->text('objectives');
            $table->enum('status', ['active', 'extended', 'passed', 'failed'])->default('active');
            $table->foreignId('initiated_by_user_id')->constrained('users', indexName: 'fk_pip_user')->restrictOnDelete();
            $table->timestamps();
        });

        // --- TRAINING & DEVELOPMENT DOMAIN ---
        Schema::create('training_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 120);
            $table->timestamps();
        });

        Schema::create('training_courses', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('training_category_id')->constrained('training_categories', indexName: 'fk_tc_category')->restrictOnDelete();
            $table->string('code', 50)->unique();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->decimal('duration_hours', 6, 2)->default(1);
            $table->boolean('is_mandatory')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('training_sessions', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('training_course_id')->constrained('training_courses', indexName: 'fk_tses_course')->restrictOnDelete();
            $table->string('instructor_name', 150)->nullable();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('location_or_link', 255)->nullable();
            $table->unsignedInteger('max_participants')->nullable();
            $table->enum('status', ['scheduled', 'in_progress', 'completed', 'cancelled'])->default('scheduled');
            $table->timestamps();
        });

        Schema::create('training_enrollments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('training_session_id')->constrained('training_sessions', indexName: 'fk_tenr_session')->cascadeOnDelete();
            $table->foreignId('employment_id')->constrained('employments', indexName: 'fk_tenr_employment')->cascadeOnDelete();
            $table->enum('status', ['enrolled', 'attended', 'completed', 'dropped', 'no_show'])->default('enrolled');
            $table->timestamps();

            $table->unique(['training_session_id', 'employment_id'], 'uq_session_emp_enroll');
        });

        Schema::create('training_attendance', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('training_enrollment_id')->constrained('training_enrollments', indexName: 'fk_tatt_enroll')->cascadeOnDelete();
            $table->date('session_date');
            $table->boolean('is_present')->default(true);
            $table->timestamps();
        });

        Schema::create('training_assessments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('training_enrollment_id')->constrained('training_enrollments', indexName: 'fk_tass_enroll')->cascadeOnDelete();
            $table->decimal('score', 6, 2);
            $table->boolean('passed')->default(true);
            $table->timestamp('evaluated_at');
        });

        Schema::create('employee_certifications', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('employment_id')->constrained('employments', indexName: 'fk_ecert_employment')->cascadeOnDelete();
            $table->string('certification_name', 200);
            $table->string('issuing_authority', 200);
            $table->string('credential_number', 100)->nullable();
            $table->date('issued_date');
            $table->date('expiry_date')->nullable()->index('idx_cert_expiry');
            $table->string('certificate_storage_key', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('certification_renewals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_certification_id')->constrained('employee_certifications', indexName: 'fk_cren_cert')->cascadeOnDelete();
            $table->date('renewed_date');
            $table->date('new_expiry_date')->nullable();
            $table->string('certificate_storage_key', 500)->nullable();
            $table->timestamps();
        });

        // --- EXPENSES & REIMBURSEMENTS DOMAIN ---
        Schema::create('expense_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique(); // travel, medical, meals, accommodation, office_supplies, client_entertainment
            $table->string('name', 120);
            $table->boolean('requires_receipt')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('expense_policies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities', indexName: 'fk_epol_entity')->restrictOnDelete();
            $table->foreignId('expense_category_id')->constrained('expense_categories', indexName: 'fk_epol_category')->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies', indexName: 'fk_epol_currency')->restrictOnDelete();
            $table->decimal('max_claim_amount', 19, 4)->nullable();
            $table->decimal('monthly_limit_amount', 19, 4)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('expense_claims', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('employment_id')->constrained('employments', indexName: 'fk_eclm_employment')->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies', indexName: 'fk_eclm_currency')->restrictOnDelete();
            $table->string('claim_number', 60)->unique();
            $table->string('title', 200);
            $table->decimal('total_claimed_amount', 19, 4)->default(0);
            $table->decimal('total_approved_amount', 19, 4)->default(0);
            $table->enum('status', ['draft', 'submitted', 'manager_approved', 'finance_approved', 'rejected', 'reimbursed'])->default('draft');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('expense_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('expense_claim_id')->constrained('expense_claims', indexName: 'fk_eitm_claim')->cascadeOnDelete();
            $table->foreignId('expense_category_id')->constrained('expense_categories', indexName: 'fk_eitm_category')->restrictOnDelete();
            $table->date('expense_date');
            $table->string('merchant_name', 150)->nullable();
            $table->text('description');
            $table->decimal('claimed_amount', 19, 4);
            $table->decimal('approved_amount', 19, 4)->nullable();
            $table->timestamps();
        });

        Schema::create('expense_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('expense_item_id')->constrained('expense_items', indexName: 'fk_ercp_item')->cascadeOnDelete();
            $table->string('disk', 50)->default('local');
            $table->string('storage_key', 500);
            $table->string('original_filename', 255);
            $table->string('mime_type', 100);
            $table->timestamps();
        });

        Schema::create('expense_approvals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('expense_claim_id')->constrained('expense_claims', indexName: 'fk_eapp_claim')->cascadeOnDelete();
            $table->unsignedInteger('step_number');
            $table->foreignId('approver_user_id')->constrained('users', indexName: 'fk_eapp_user')->restrictOnDelete();
            $table->enum('decision', ['approved', 'rejected', 'returned']);
            $table->text('comments')->nullable();
            $table->timestamp('decided_at');
        });

        Schema::create('reimbursements', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('expense_claim_id')->constrained('expense_claims', indexName: 'fk_reimb_claim')->restrictOnDelete();
            $table->foreignId('payroll_item_id')->nullable()->constrained('payroll_items', indexName: 'fk_reimb_pay_item')->nullOnDelete();
            $table->foreignId('currency_id')->constrained('currencies', indexName: 'fk_reimb_currency')->restrictOnDelete();
            $table->decimal('amount', 19, 4);
            $table->enum('payout_channel', ['with_payroll', 'direct_bank_transfer'])->default('with_payroll');
            $table->enum('status', ['pending', 'paid'])->default('pending');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reimbursements');
        Schema::dropIfExists('expense_approvals');
        Schema::dropIfExists('expense_receipts');
        Schema::dropIfExists('expense_items');
        Schema::dropIfExists('expense_claims');
        Schema::dropIfExists('expense_policies');
        Schema::dropIfExists('expense_categories');
        Schema::dropIfExists('certification_renewals');
        Schema::dropIfExists('employee_certifications');
        Schema::dropIfExists('training_assessments');
        Schema::dropIfExists('training_attendance');
        Schema::dropIfExists('training_enrollments');
        Schema::dropIfExists('training_sessions');
        Schema::dropIfExists('training_courses');
        Schema::dropIfExists('training_categories');
        Schema::dropIfExists('improvement_plans');
        Schema::dropIfExists('performance_feedback');
        Schema::dropIfExists('performance_goal_updates');
        Schema::dropIfExists('performance_goals');
        Schema::dropIfExists('performance_review_answers');
        Schema::dropIfExists('performance_reviews');
        Schema::dropIfExists('review_questions');
        Schema::dropIfExists('review_template_sections');
        Schema::dropIfExists('review_templates');
        Schema::dropIfExists('review_cycles');
        Schema::dropIfExists('final_settlements');
        Schema::dropIfExists('exit_interviews');
        Schema::dropIfExists('exit_clearances');
        Schema::dropIfExists('employee_offboarding');
        Schema::dropIfExists('offboarding_templates');
        Schema::dropIfExists('onboarding_task_assignments');
        Schema::dropIfExists('employee_onboarding');
        Schema::dropIfExists('onboarding_tasks');
        Schema::dropIfExists('onboarding_templates');
        Schema::dropIfExists('job_offers');
        Schema::dropIfExists('interview_feedback');
        Schema::dropIfExists('interviews');
        Schema::dropIfExists('application_stage_history');
        Schema::dropIfExists('applications');
        Schema::dropIfExists('application_stages');
        Schema::dropIfExists('candidate_documents');
        Schema::dropIfExists('candidate_contacts');
        Schema::dropIfExists('candidates');
        Schema::dropIfExists('job_openings');
        Schema::dropIfExists('job_requisitions');
    }
};
