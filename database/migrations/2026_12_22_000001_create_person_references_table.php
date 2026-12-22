<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('person_references')) {
            return;
        }

        Schema::create('person_references', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('reference_code', 60)->unique();
            $table->foreignId('person_id')->constrained('persons')->cascadeOnDelete();
            $table->foreignId('employment_id')->nullable()->constrained('employments')->nullOnDelete();
            $table->string('full_name', 150);
            $table->string('relationship_type', 80);
            $table->string('company_organization', 150)->nullable();
            $table->string('job_title', 150)->nullable();
            $table->string('email', 191)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('known_duration', 80)->nullable();
            $table->string('verification_status', 30)->default('pending');
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['person_id', 'deleted_at'], 'idx_person_refs_person_active');
            $table->index(['employment_id', 'deleted_at'], 'idx_person_refs_emp_active');
            $table->index('verification_status', 'idx_person_refs_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('person_references');
    }
};
