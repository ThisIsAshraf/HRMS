<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('login_logs')) {
            Schema::table('login_logs', function (Blueprint $table): void {
                if (! Schema::hasColumn('login_logs', 'device_type')) {
                    $table->string('device_type', 32)->nullable()->after('user_agent');
                }
                if (! Schema::hasColumn('login_logs', 'browser_name')) {
                    $table->string('browser_name', 80)->nullable()->after('device_type');
                }
                if (! Schema::hasColumn('login_logs', 'os_name')) {
                    $table->string('os_name', 80)->nullable()->after('browser_name');
                }
                if (! Schema::hasColumn('login_logs', 'geo_country')) {
                    $table->string('geo_country', 100)->nullable()->after('os_name');
                }
                if (! Schema::hasColumn('login_logs', 'geo_region')) {
                    $table->string('geo_region', 100)->nullable()->after('geo_country');
                }
                if (! Schema::hasColumn('login_logs', 'geo_city')) {
                    $table->string('geo_city', 120)->nullable()->after('geo_region');
                }
                if (! Schema::hasColumn('login_logs', 'telemetry_json')) {
                    $table->longText('telemetry_json')->nullable()->after('geo_city');
                }
            });
        }

        if (Schema::hasTable('audit_logs')) {
            Schema::table('audit_logs', function (Blueprint $table): void {
                if (! Schema::hasColumn('audit_logs', 'old_values')) {
                    $table->longText('old_values')->nullable()->after('action');
                }
                if (! Schema::hasColumn('audit_logs', 'telemetry_json')) {
                    $table->longText('telemetry_json')->nullable()->after('user_agent');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('login_logs')) {
            Schema::table('login_logs', function (Blueprint $table): void {
                foreach (['device_type', 'browser_name', 'os_name', 'geo_country', 'geo_region', 'geo_city', 'telemetry_json'] as $col) {
                    if (Schema::hasColumn('login_logs', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('audit_logs')) {
            Schema::table('audit_logs', function (Blueprint $table): void {
                foreach (['old_values', 'telemetry_json'] as $col) {
                    if (Schema::hasColumn('audit_logs', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
