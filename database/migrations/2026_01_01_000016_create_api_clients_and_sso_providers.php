<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('api_clients')) {
            Schema::create('api_clients', function (Blueprint $table): void {
                $table->id();
                $table->char('uuid', 36)->unique();
                $table->string('name', 150);
                $table->string('key_prefix', 16);
                $table->string('key_hash', 64)->unique();
                $table->json('scopes');
                $table->boolean('is_active')->default(true);
                $table->timestamp('last_used_at')->nullable();
                $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('sso_providers')) {
            Schema::create('sso_providers', function (Blueprint $table): void {
                $table->id();
                $table->char('uuid', 36)->unique();
                $table->string('provider_key', 60)->unique(); // google, azure, okta, saml
                $table->string('display_name', 120);
                $table->string('client_id', 255);
                $table->text('encrypted_client_secret');
                $table->string('issuer_or_tenant_url', 255)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sso_providers');
        Schema::dropIfExists('api_clients');
    }
};
