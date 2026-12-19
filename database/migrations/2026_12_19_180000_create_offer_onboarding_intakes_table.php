<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offer_onboarding_intakes', static function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->uuid('offer_uuid')->index();
            $table->string('intake_token', 80)->unique();
            $table->string('status', 32)->default('pending_candidate')->index();
            $table->json('payload_json')->nullable();
            $table->text('hr_remarks')->nullable();
            $table->unsignedInteger('revision_count')->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->unsignedBigInteger('reviewed_by_user_id')->nullable()->index();
            $table->timestamp('submitted_notified_at')->nullable();
            $table->timestamp('reviewed_notified_at')->nullable();
            $table->unsignedBigInteger('person_id')->nullable()->index();
            $table->unsignedBigInteger('employment_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('offer_onboarding_intake_files', static function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('intake_id')->index();
            $table->string('file_category', 32)->index(); // photo | gov_id | checkbook_page | custom
            $table->string('field_key', 80)->nullable();
            $table->string('original_name', 255);
            $table->string('storage_disk', 32)->default('local');
            $table->string('storage_path', 500);
            $table->string('mime_type', 120);
            $table->unsignedInteger('size_bytes');
            $table->string('sha256', 64);
            $table->timestamps();

            $table->foreign('intake_id')
                ->references('id')
                ->on('offer_onboarding_intakes')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_onboarding_intake_files');
        Schema::dropIfExists('offer_onboarding_intakes');
    }
};
