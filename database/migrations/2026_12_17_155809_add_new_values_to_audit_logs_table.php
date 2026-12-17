<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn("audit_logs", "new_values")) {
            Schema::table("audit_logs", function (Blueprint $table): void {
                $table->longText("new_values")->nullable()->after("action");
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn("audit_logs", "new_values")) {
            Schema::table("audit_logs", function (Blueprint $table): void {
                $table->dropColumn("new_values");
            });
        }
    }
};