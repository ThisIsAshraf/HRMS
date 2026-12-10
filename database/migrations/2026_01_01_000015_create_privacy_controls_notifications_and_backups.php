<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('country_privacy_controls')) {
            Schema::create('country_privacy_controls', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('country_id')->constrained('countries')->cascadeOnDelete();
                $table->string('regulation_name', 120); // e.g. UK GDPR, CCPA, India DPDP, Bangladesh ICT Act
                $table->boolean('require_explicit_consent')->default(true);
                $table->boolean('mask_national_id_by_default')->default(true);
                $table->string('data_residency_region', 80)->default('primary-dc');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('notification_rules')) {
            Schema::create('notification_rules', function (Blueprint $table): void {
                $table->id();
                $table->char('uuid', 36)->unique();
                $table->foreignId('legal_entity_id')->nullable()->constrained('legal_entities')->nullOnDelete();
                $table->string('event_code', 80); // document_expiry, probation_end, leave_approved, payslip_published
                $table->string('channel', 40)->default('in_app_email');
                $table->unsignedSmallInteger('lead_days')->default(30);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('system_backup_snapshots')) {
            Schema::create('system_backup_snapshots', function (Blueprint $table): void {
                $table->id();
                $table->char('uuid', 36)->unique();
                $table->string('backup_label', 150);
                $table->string('storage_disk', 50)->default('local');
                $table->string('checksum_sha256', 64);
                $table->enum('status', ['verified', 'restored', 'archived'])->default('verified');
                $table->foreignId('triggered_by_user_id')->constrained('users')->restrictOnDelete();
                $table->timestamp('completed_at');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('system_backup_snapshots');
        Schema::dropIfExists('notification_rules');
        Schema::dropIfExists('country_privacy_controls');
    }
};
