<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ess_change_requests')) {
            Schema::create('ess_change_requests', function (Blueprint $table): void {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->unsignedBigInteger('employment_id')->index();
                $table->unsignedBigInteger('requested_by_user_id')->index();
                $table->unsignedBigInteger('manager_user_id')->nullable()->index();
                $table->string('category', 40)->index(); // bank, emergency, profile
                $table->string('action_type', 60); // update_profile, add_bank, edit_bank, set_primary_bank, delete_bank, add_family, delete_family
                $table->string('summary', 255);
                $table->longText('payload_json');
                $table->string('status', 20)->default('pending')->index(); // pending, approved, rejected
                $table->unsignedBigInteger('reviewed_by_user_id')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->text('rejection_reason')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ess_change_requests');
    }
};