<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_groups', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->string('name', 200);
            $table->string('code', 50)->unique();
            $table->string('registration_number', 100)->nullable();
            $table->foreignId('default_currency_id')->nullable()->constrained('currencies')->nullOnDelete();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('companies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_group_id')->constrained('organization_groups')->restrictOnDelete();
            $table->foreignId('parent_company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->char('uuid', 36)->unique();
            $table->string('name', 200);
            $table->string('code', 50);
            $table->string('company_type', 50); // parent, subsidiary, holding
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_group_id', 'code'], 'uq_company_code');
        });

        Schema::create('legal_entities', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('country_id')->constrained('countries')->restrictOnDelete();
            $table->string('code', 50);
            $table->string('legal_name', 255);
            $table->string('registration_number', 100)->nullable();
            $table->string('tax_registration_number', 100)->nullable();
            $table->foreignId('base_currency_id')->constrained('currencies')->restrictOnDelete();
            $table->string('timezone', 100);
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'code'], 'uq_legal_entity_code');
        });

        Schema::create('branches', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('country_id')->constrained('countries')->restrictOnDelete();
            $table->foreignId('state_province_id')->nullable()->constrained('states_provinces')->nullOnDelete();
            $table->foreignId('city_id')->nullable()->constrained('cities')->nullOnDelete();
            $table->string('code', 50);
            $table->string('name', 200);
            $table->string('timezone', 100);
            $table->text('address')->nullable();
            $table->boolean('is_head_office')->default(false);
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['legal_entity_id', 'code'], 'uq_branch_code');
        });

        Schema::create('locations', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('code', 50);
            $table->string('name', 200);
            $table->string('location_type', 50)->default('office'); // office, remote, client_site, warehouse
            $table->text('address')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['branch_id', 'code'], 'uq_location_code');
        });

        Schema::create('departments', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('parent_department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->string('code', 50);
            $table->string('name', 200);
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['legal_entity_id', 'code'], 'uq_department_code');
        });

        Schema::create('teams', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->string('code', 50);
            $table->string('name', 200);
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['department_id', 'code'], 'uq_team_code');
        });

        Schema::create('cost_centres', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('code', 50);
            $table->string('name', 200);
            $table->string('project_code', 50)->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();

            $table->unique(['legal_entity_id', 'code'], 'uq_cost_centre_code');
        });

        Schema::create('job_families', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_group_id')->constrained('organization_groups')->restrictOnDelete();
            $table->string('code', 50);
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organization_group_id', 'code'], 'uq_job_family_code');
        });

        Schema::create('job_grades', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_group_id')->constrained('organization_groups')->restrictOnDelete();
            $table->string('code', 50);
            $table->string('name', 150);
            $table->unsignedInteger('rank_order')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organization_group_id', 'code'], 'uq_job_grade_code');
        });

        Schema::create('job_positions', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('job_family_id')->nullable()->constrained('job_families')->nullOnDelete();
            $table->foreignId('job_grade_id')->nullable()->constrained('job_grades')->nullOnDelete();
            $table->string('code', 50);
            $table->string('title', 200);
            $table->unsignedInteger('headcount_limit')->default(1);
            $table->text('description')->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['legal_entity_id', 'code'], 'uq_job_position_code');
        });

        Schema::create('employment_types', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique(); // full_time, part_time, contract, intern, temporary
            $table->string('name', 100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('organizational_relationships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_group_id')->constrained('organization_groups')->restrictOnDelete();
            $table->string('parent_type', 100);
            $table->unsignedBigInteger('parent_id');
            $table->string('child_type', 100);
            $table->unsignedBigInteger('child_id');
            $table->string('relationship_type', 50); // owns, reports_to, dotted_line, cost_allocation
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();

            $table->index(['parent_type', 'parent_id', 'effective_from'], 'idx_org_rel_parent_dates');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organizational_relationships');
        Schema::dropIfExists('employment_types');
        Schema::dropIfExists('job_positions');
        Schema::dropIfExists('job_grades');
        Schema::dropIfExists('job_families');
        Schema::dropIfExists('cost_centres');
        Schema::dropIfExists('teams');
        Schema::dropIfExists('departments');
        Schema::dropIfExists('locations');
        Schema::dropIfExists('branches');
        Schema::dropIfExists('legal_entities');
        Schema::dropIfExists('companies');
        Schema::dropIfExists('organization_groups');
    }
};
