<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('api_clients')) {
            Schema::table('api_clients', function (Blueprint $table): void {
                if (! Schema::hasColumn('api_clients', 'system_type')) {
                    $table->string('system_type', 40)->default('universal')->after('name');
                }
                if (! Schema::hasColumn('api_clients', 'legal_entity_ids')) {
                    $table->json('legal_entity_ids')->nullable()->after('scopes');
                }
                if (! Schema::hasColumn('api_clients', 'ip_allowlist')) {
                    $table->string('ip_allowlist', 500)->nullable()->after('legal_entity_ids');
                }
                if (! Schema::hasColumn('api_clients', 'rate_limit_per_min')) {
                    $table->unsignedInteger('rate_limit_per_min')->default(120)->after('ip_allowlist');
                }
                if (! Schema::hasColumn('api_clients', 'expires_at')) {
                    $table->timestamp('expires_at')->nullable()->after('rate_limit_per_min');
                }
                if (! Schema::hasColumn('api_clients', 'webhook_url')) {
                    $table->string('webhook_url', 500)->nullable()->after('expires_at');
                }
                if (! Schema::hasColumn('api_clients', 'webhook_secret')) {
                    $table->string('webhook_secret', 128)->nullable()->after('webhook_url');
                }
                if (! Schema::hasColumn('api_clients', 'webhook_events')) {
                    $table->json('webhook_events')->nullable()->after('webhook_secret');
                }
                if (! Schema::hasColumn('api_clients', 'last_webhook_at')) {
                    $table->timestamp('last_webhook_at')->nullable()->after('last_used_at');
                }
                if (! Schema::hasColumn('api_clients', 'last_webhook_status')) {
                    $table->string('last_webhook_status', 60)->nullable()->after('last_webhook_at');
                }
            });
        }

        if (! Schema::hasTable('api_idempotency_keys')) {
            Schema::create('api_idempotency_keys', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('api_client_id');
                $table->string('idempotency_key', 128);
                $table->string('request_hash', 64);
                $table->unsignedSmallInteger('response_status');
                $table->longText('response_body');
                $table->timestamp('created_at')->nullable();
                $table->timestamp('expires_at')->nullable();

                $table->unique(['api_client_id', 'idempotency_key']);
                $table->index('expires_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('api_idempotency_keys');
    }
};
