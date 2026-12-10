<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('holiday_calendars')) {
            Schema::table('holiday_calendars', function (Blueprint $table): void {
                if (! Schema::hasColumn('holiday_calendars', 'scope_level')) {
                    $table->string('scope_level', 20)->default('country')->after('legal_entity_id');
                }
                if (! Schema::hasColumn('holiday_calendars', 'branch_id')) {
                    $table->unsignedBigInteger('branch_id')->nullable()->after('scope_level');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('holiday_calendars') && Schema::hasColumn('holiday_calendars', 'scope_level')) {
            Schema::table('holiday_calendars', function (Blueprint $table): void {
                $table->dropColumn('scope_level');
            });
        }
    }
};
