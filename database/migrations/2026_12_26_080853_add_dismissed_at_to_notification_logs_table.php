<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('notification_logs') || Schema::hasColumn('notification_logs', 'dismissed_at')) {
            return;
        }

        Schema::table('notification_logs', function (Blueprint $table): void {
            $table->timestamp('dismissed_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('notification_logs') || ! Schema::hasColumn('notification_logs', 'dismissed_at')) {
            return;
        }

        Schema::table('notification_logs', function (Blueprint $table): void {
            $table->dropColumn('dismissed_at');
        });
    }
};
