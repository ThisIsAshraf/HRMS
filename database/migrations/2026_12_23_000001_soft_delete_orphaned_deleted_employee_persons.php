<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('persons') || ! Schema::hasTable('employments') || ! Schema::hasColumn('persons', 'deleted_at')) {
            return;
        }

        $now = now('UTC');

        // Soft-delete persons who have only deleted employments and zero active employments (e.g., deleted employees like Shiahb Ash)
        DB::table('persons')
            ->whereNull('persons.deleted_at')
            ->whereExists(static function ($q): void {
                $q->select(DB::raw(1))
                    ->from('employments')
                    ->whereColumn('employments.person_id', 'persons.id')
                    ->whereNotNull('employments.deleted_at');
            })
            ->whereNotExists(static function ($q): void {
                $q->select(DB::raw(1))
                    ->from('employments')
                    ->whereColumn('employments.person_id', 'persons.id')
                    ->whereNull('employments.deleted_at');
            })
            ->update([
                'deleted_at' => $now,
                'updated_at' => $now,
            ]);
    }

    public function down(): void
    {
        // Intentionally non-destructive: soft-deleted employee persons remain archived.
    }
};
