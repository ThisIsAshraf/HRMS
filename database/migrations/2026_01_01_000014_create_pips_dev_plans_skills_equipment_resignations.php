<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('onboarding_equipment_assignments')) {
            Schema::create('onboarding_equipment_assignments', function (Blueprint $table): void {
                $table->id();
                $table->char('uuid', 36)->unique();
                $table->foreignId('employment_id')->constrained('employments')->cascadeOnDelete();
                $table->string('item_type', 60); // laptop, id_badge, sso_account, phone, access_card
                $table->string('asset_tag_or_identifier', 120);
                $table->date('assigned_date');
                $table->date('returned_date')->nullable();
                $table->enum('status', ['assigned', 'returned', 'lost'])->default('assigned');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('performance_improvement_plans')) {
            Schema::create('performance_improvement_plans', function (Blueprint $table): void {
                $table->id();
                $table->char('uuid', 36)->unique();
                $table->foreignId('employment_id')->constrained('employments')->cascadeOnDelete();
                $table->string('title', 200);
                $table->text('improvement_areas');
                $table->text('success_criteria');
                $table->date('start_date');
                $table->date('end_date');
                $table->enum('status', ['active', 'completed_success', 'extended', 'failed'])->default('active');
                $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('employee_development_plans')) {
            Schema::create('employee_development_plans', function (Blueprint $table): void {
                $table->id();
                $table->char('uuid', 36)->unique();
                $table->foreignId('employment_id')->constrained('employments')->cascadeOnDelete();
                $table->string('target_role_or_skill', 200);
                $table->text('action_plan');
                $table->date('target_date')->nullable();
                $table->enum('status', ['in_progress', 'completed', 'deferred'])->default('in_progress');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('skills')) {
            Schema::create('skills', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 60)->unique();
                $table->string('name', 150);
                $table->string('category', 100)->default('Technical');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('employee_skills')) {
            Schema::create('employee_skills', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('employment_id')->constrained('employments')->cascadeOnDelete();
                $table->foreignId('skill_id')->constrained('skills')->cascadeOnDelete();
                $table->unsignedTinyInteger('proficiency_level')->default(3); // 1=Beginner .. 5=Expert
                $table->boolean('is_verified')->default(false);
                $table->timestamps();
                $table->unique(['employment_id', 'skill_id']);
            });
        }

        if (! Schema::hasTable('resignation_requests')) {
            Schema::create('resignation_requests', function (Blueprint $table): void {
                $table->id();
                $table->char('uuid', 36)->unique();
                $table->foreignId('employment_id')->constrained('employments')->cascadeOnDelete();
                $table->date('resignation_date');
                $table->date('proposed_last_working_date');
                $table->text('reason');
                $table->enum('status', ['submitted', 'accepted', 'withdrawn', 'rejected'])->default('submitted');
                $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('resignation_requests');
        Schema::dropIfExists('employee_skills');
        Schema::dropIfExists('skills');
        Schema::dropIfExists('employee_development_plans');
        Schema::dropIfExists('performance_improvement_plans');
        Schema::dropIfExists('onboarding_equipment_assignments');
    }
};
