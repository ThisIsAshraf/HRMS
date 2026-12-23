<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sso_providers') || ! Schema::hasColumn('sso_providers', 'issuer_or_tenant_url')) {
            return;
        }

        Schema::table('sso_providers', function (Blueprint $table): void {
            $table->text('issuer_or_tenant_url')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('sso_providers') || ! Schema::hasColumn('sso_providers', 'issuer_or_tenant_url')) {
            return;
        }

        Schema::table('sso_providers', function (Blueprint $table): void {
            $table->string('issuer_or_tenant_url', 255)->nullable()->change();
        });
    }
};
