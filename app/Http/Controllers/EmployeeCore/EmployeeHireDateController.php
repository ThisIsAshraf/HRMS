<?php

declare(strict_types=1);

namespace App\Http\Controllers\EmployeeCore;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EmployeeHireDateController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SystemSettingsService $settingsService,
    ) {}

    public function update(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        $validated = $request->validate([
            'hire_date' => ['required', 'date'],
            'sync_initial_dates' => ['nullable', 'boolean'],
        ]);

        $newHireDate = CarbonImmutable::parse((string) $validated['hire_date'], 'UTC')->toDateString();
        $oldHireDate = $employment->hire_date instanceof CarbonInterface
            ? $employment->hire_date->toDateString()
            : substr((string) $employment->hire_date, 0, 10);

        if (! empty($employment->employment_end_date)) {
            $endDate = $employment->employment_end_date instanceof CarbonInterface
                ? $employment->employment_end_date->toDateString()
                : substr((string) $employment->employment_end_date, 0, 10);

            if ($endDate !== '' && $newHireDate > $endDate) {
                $formattedEnd = $this->settingsService->formatDate($endDate, (int) $employment->legal_entity_id);

                return redirect()->back()->withErrors([
                    'hire_date' => "Hire date cannot be later than employment end date ({$formattedEnd}).",
                ]);
            }
        }

        $syncInitialDates = array_key_exists('sync_initial_dates', $validated)
            ? (bool) $validated['sync_initial_dates']
            : true;

        $now = now('UTC');

        DB::transaction(function () use ($employment, $oldHireDate, $newHireDate, $syncInitialDates, $now): void {
            $empStartDate = $employment->employment_start_date instanceof CarbonInterface
                ? $employment->employment_start_date->toDateString()
                : ($employment->employment_start_date !== null ? substr((string) $employment->employment_start_date, 0, 10) : null);

            $employmentPayload = [
                'hire_date' => $newHireDate,
                'updated_at' => $now,
            ];

            if ($empStartDate === null || $empStartDate === '' || $empStartDate === $oldHireDate) {
                $employmentPayload['employment_start_date'] = $newHireDate;
            }

            DB::table('employments')
                ->where('id', $employment->id)
                ->update($employmentPayload);

            if (! $syncInitialDates) {
                return;
            }

            // 1. Sync initial assignment effective_from date
            $assignments = DB::table('employee_assignments')
                ->where('employment_id', $employment->id)
                ->orderBy('effective_from')
                ->orderBy('id')
                ->get(['id', 'effective_from', 'effective_to']);

            $syncedAssignmentIds = [];
            if ($assignments->count() === 1) {
                $only = $assignments->first();
                $effTo = $only->effective_to !== null ? substr((string) $only->effective_to, 0, 10) : null;
                if ($effTo === null || $newHireDate <= $effTo) {
                    DB::table('employee_assignments')
                        ->where('id', $only->id)
                        ->update([
                            'effective_from' => $newHireDate,
                            'updated_at' => $now,
                        ]);
                    $syncedAssignmentIds[] = (int) $only->id;
                }
            } else {
                foreach ($assignments as $a) {
                    $effFrom = substr((string) $a->effective_from, 0, 10);
                    $effTo = $a->effective_to !== null ? substr((string) $a->effective_to, 0, 10) : null;
                    if ($effFrom === $oldHireDate && ($effTo === null || $newHireDate <= $effTo)) {
                        DB::table('employee_assignments')
                            ->where('id', $a->id)
                            ->update([
                                'effective_from' => $newHireDate,
                                'updated_at' => $now,
                            ]);
                        $syncedAssignmentIds[] = (int) $a->id;
                    }
                }
            }

            // 2. Sync assignment_managers effective_from for synced initial assignments
            if ($syncedAssignmentIds !== [] && Schema::hasTable('assignment_managers')) {
                DB::table('assignment_managers')
                    ->whereIn('employee_assignment_id', $syncedAssignmentIds)
                    ->where('effective_from', $oldHireDate)
                    ->where(static function ($q) use ($newHireDate): void {
                        $q->whereNull('effective_to')->orWhere('effective_to', '>=', $newHireDate);
                    })
                    ->update([
                        'effective_from' => $newHireDate,
                        'updated_at' => $now,
                    ]);
            }

            // 3. Sync Employment Contracts whose start_date matched previous hire_date
            if (Schema::hasTable('employment_contracts')) {
                DB::table('employment_contracts')
                    ->where('employment_id', $employment->id)
                    ->where('start_date', $oldHireDate)
                    ->where(static function ($q) use ($newHireDate): void {
                        $q->whereNull('end_date')->orWhere('end_date', '>=', $newHireDate);
                    })
                    ->update([
                        'start_date' => $newHireDate,
                        'updated_at' => $now,
                    ]);
            }

            // 4. Sync effective-dated compensation & policy assignments matching previous hire_date
            $effectiveDatedTables = [
                'employee_compensations',
                'leave_policy_assignments',
                'holiday_calendar_assignments',
                'shift_assignments',
            ];

            foreach ($effectiveDatedTables as $table) {
                if (! Schema::hasTable($table)) {
                    continue;
                }
                DB::table($table)
                    ->where('employment_id', $employment->id)
                    ->where('effective_from', $oldHireDate)
                    ->where(static function ($q) use ($newHireDate): void {
                        $q->whereNull('effective_to')->orWhere('effective_to', '>=', $newHireDate);
                    })
                    ->update([
                        'effective_from' => $newHireDate,
                        'updated_at' => $now,
                    ]);
            }

            // 5. Shift unconfirmed probation period dates if start_date matched previous hire_date
            if ($oldHireDate !== '' && $oldHireDate !== $newHireDate && Schema::hasTable('probation_periods')) {
                $cols = Schema::getColumnListing('probation_periods');
                if (in_array('employment_id', $cols, true) && in_array('start_date', $cols, true)) {
                    $dayDiff = (int) CarbonImmutable::parse($oldHireDate, 'UTC')
                        ->diffInDays(CarbonImmutable::parse($newHireDate, 'UTC'), false);

                    $probations = DB::table('probation_periods')
                        ->where('employment_id', $employment->id)
                        ->where('start_date', $oldHireDate)
                        ->get();

                    foreach ($probations as $prob) {
                        $probUpdate = ['start_date' => $newHireDate];
                        if (in_array('updated_at', $cols, true)) {
                            $probUpdate['updated_at'] = $now;
                        }

                        $isConfirmed = (in_array('confirmed_date', $cols, true) && ! empty($prob->confirmed_date))
                            || (in_array('status', $cols, true) && in_array((string) ($prob->status ?? ''), ['confirmed', 'completed'], true));

                        if (! $isConfirmed && in_array('end_date', $cols, true) && ! empty($prob->end_date)) {
                            $probUpdate['end_date'] = CarbonImmutable::parse(substr((string) $prob->end_date, 0, 10), 'UTC')
                                ->addDays($dayDiff)
                                ->toDateString();
                        }

                        DB::table('probation_periods')->where('id', $prob->id)->update($probUpdate);
                    }
                }
            }
        });

        $formattedHireDate = $this->settingsService->formatDate($newHireDate, (int) $employment->legal_entity_id);

        return redirect()->back()->with('success', "Hire date updated to {$formattedHireDate}.");
    }
}
