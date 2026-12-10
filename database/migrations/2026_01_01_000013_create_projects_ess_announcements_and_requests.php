<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('projects')) {
            Schema::create('projects', function (Blueprint $table): void {
                $table->id();
                $table->char('uuid', 36)->unique();
                $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
                $table->foreignId('cost_centre_id')->nullable()->constrained('cost_centres')->nullOnDelete();
                $table->string('code', 50);
                $table->string('name', 150);
                $table->date('start_date')->nullable();
                $table->date('end_date')->nullable();
                $table->enum('status', ['planned', 'active', 'completed', 'on_hold'])->default('active');
                $table->timestamps();
                $table->unique(['legal_entity_id', 'code']);
            });
        }

        if (! Schema::hasTable('employee_project_assignments')) {
            Schema::create('employee_project_assignments', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
                $table->foreignId('employment_id')->constrained('employments')->cascadeOnDelete();
                $table->string('role_name', 100)->default('Contributor');
                $table->unsignedTinyInteger('allocation_percentage')->default(100);
                $table->date('effective_from');
                $table->date('effective_to')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('company_announcements')) {
            Schema::create('company_announcements', function (Blueprint $table): void {
                $table->id();
                $table->char('uuid', 36)->unique();
                $table->foreignId('legal_entity_id')->nullable()->constrained('legal_entities')->nullOnDelete();
                $table->string('title', 200);
                $table->text('body');
                $table->enum('priority', ['normal', 'important', 'urgent'])->default('normal');
                $table->foreignId('published_by_user_id')->constrained('users')->restrictOnDelete();
                $table->timestamp('published_at');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('hr_service_requests')) {
            Schema::create('hr_service_requests', function (Blueprint $table): void {
                $table->id();
                $table->char('uuid', 36)->unique();
                $table->foreignId('employment_id')->constrained('employments')->cascadeOnDelete();
                $table->string('category', 80); // bank_update, noc_letter, salary_certificate, profile_change, general
                $table->string('subject', 200);
                $table->text('details');
                $table->enum('status', ['open', 'in_review', 'approved', 'rejected', 'closed'])->default('open');
                $table->text('resolution_notes')->nullable();
                $table->foreignId('resolved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_service_requests');
        Schema::dropIfExists('company_announcements');
        Schema::dropIfExists('employee_project_assignments');
        Schema::dropIfExists('projects');
    }
};
