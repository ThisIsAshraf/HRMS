<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('employee_assignments') || ! Schema::hasTable('employments') || ! Schema::hasTable('departments')) {
            return;
        }

        // Index active departments per legal_entity_id by UPPER(code) and LOWER(name)
        $activeDepts = DB::table('departments')
            ->whereNull('deleted_at')
            ->get(['id', 'legal_entity_id', 'code', 'name']);

        $byEntityCode = [];
        $byEntityName = [];
        foreach ($activeDepts as $d) {
            $eid = (int) $d->legal_entity_id;
            $codeKey = strtoupper(trim((string) $d->code));
            $nameKey = strtolower(trim((string) $d->name));
            if ($codeKey !== '') {
                $byEntityCode[$eid][$codeKey] = (int) $d->id;
            }
            if ($nameKey !== '') {
                $byEntityName[$eid][$nameKey] = (int) $d->id;
            }
        }

        // Find active assignments where department belongs to a different legal entity than the employment
        $mismatches = DB::table('employee_assignments as ea')
            ->join('employments as e', 'e.id', '=', 'ea.employment_id')
            ->join('departments as d', 'd.id', '=', 'ea.department_id')
            ->whereNull('e.deleted_at')
            ->whereNull('ea.effective_to')
            ->whereColumn('d.legal_entity_id', '!=', 'e.legal_entity_id')
            ->get([
                'ea.id as assignment_id',
                'e.legal_entity_id as target_entity_id',
                'd.code as dept_code',
                'd.name as dept_name',
            ]);

        $now = now('UTC');
        foreach ($mismatches as $row) {
            $targetEntityId = (int) $row->target_entity_id;
            $codeKey = strtoupper(trim((string) $row->dept_code));
            $nameKey = strtolower(trim((string) $row->dept_name));

            $matchedDeptId = $byEntityCode[$targetEntityId][$codeKey]
                ?? $byEntityName[$targetEntityId][$nameKey]
                ?? null;

            if ($matchedDeptId !== null) {
                DB::table('employee_assignments')
                    ->where('id', (int) $row->assignment_id)
                    ->update([
                        'department_id' => $matchedDeptId,
                        'legal_entity_id' => $targetEntityId,
                        'updated_at' => $now,
                    ]);
            }
        }
    }

    public function down(): void
    {
        // Intentionally non-destructive: assignments remain aligned to their employee's legal entity.
    }
};
