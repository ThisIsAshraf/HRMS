<?php

declare(strict_types=1);

namespace App\Http\Controllers\EmployeeCore;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EmployeeContractManagerController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
    ) {}

    public function updateContract(Request $request, string $uuid, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        $contract = DB::table('employment_contracts')
            ->where('id', $id)
            ->where('employment_id', $employment->id)
            ->first();
        abort_if($contract === null, 404, 'Contract not found for this employee.');

        $validated = $request->validate([
            'contract_number' => ['required', 'string', 'max:60'],
            'contract_type' => ['required', 'string', 'max:60'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date'],
            'notice_period_days' => ['required', 'integer', 'min:0', 'max:365'],
            'status' => ['nullable', 'string', 'max:40'],
        ]);

        $code = strtolower(str_replace(' ', '_', trim($validated['contract_type'])));
        $contractTypeId = (int) (DB::table('contract_types')->where('code', $code)->value('id')
            ?? DB::table('contract_types')->whereRaw('LOWER(name) = ?', [strtolower(trim($validated['contract_type']))])->value('id')
            ?? $contract->contract_type_id);

        $payload = [
            'contract_type_id' => $contractTypeId,
            'contract_number' => trim($validated['contract_number']),
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'] ?: null,
            'notice_period_days' => (int) $validated['notice_period_days'],
            'updated_at' => now('UTC'),
        ];

        if (! empty($validated['status'])) {
            $payload['status'] = $validated['status'];
        }

        DB::table('employment_contracts')
            ->where('id', $id)
            ->where('employment_id', $employment->id)
            ->update($payload);

        return redirect()->back()->with('success', 'Employment contract updated.');
    }

    public function destroyContract(Request $request, string $uuid, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $isGlobalAdmin = method_exists($user, 'isGlobalAdmin')
            ? $user->isGlobalAdmin()
            : ($user->hasRole('global_admin') || $user->hasRole('Global Administrator'));
        abort_unless($isGlobalAdmin, 403, 'Only Global Administrator can delete employment contracts.');

        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        $deleted = DB::table('employment_contracts')
            ->where('id', $id)
            ->where('employment_id', $employment->id)
            ->delete();

        abort_if($deleted === 0, 404, 'Contract not found for this employee.');

        return redirect()->back()->with('success', 'Employment contract deleted.');
    }

    public function updateManager(Request $request, string $uuid, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::with('assignments')->where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        $validated = $request->validate([
            'manager_type' => ['required', 'in:primary,dotted_line,functional'],
        ]);

        $assignmentIds = $employment->assignments->pluck('id')->all();
        abort_if($assignmentIds === [], 404, 'No assignments found for this employee.');

        $row = DB::table('assignment_managers')
            ->where('id', $id)
            ->whereIn('employee_assignment_id', $assignmentIds)
            ->first();
        abort_if($row === null, 404, 'Reporting manager assignment not found.');

        $conflict = DB::table('assignment_managers')
            ->where('employee_assignment_id', $row->employee_assignment_id)
            ->where('manager_employment_id', $row->manager_employment_id)
            ->where('reporting_type', $validated['manager_type'])
            ->where('id', '!=', $id)
            ->exists();

        if ($conflict) {
            DB::table('assignment_managers')->where('id', $id)->delete();
        } else {
            DB::table('assignment_managers')
                ->where('id', $id)
                ->update([
                    'reporting_type' => $validated['manager_type'],
                    'updated_at' => now('UTC'),
                ]);
        }

        return redirect()->back()->with('success', 'Reporting manager type updated.');
    }

    public function destroyManager(Request $request, string $uuid, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $isGlobalAdmin = method_exists($user, 'isGlobalAdmin')
            ? $user->isGlobalAdmin()
            : ($user->hasRole('global_admin') || $user->hasRole('Global Administrator'));
        abort_unless($isGlobalAdmin, 403, 'Only Global Administrator can remove reporting manager records.');

        $employment = Employment::with('assignments')->where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        $assignmentIds = $employment->assignments->pluck('id')->all();
        abort_if($assignmentIds === [], 404, 'No assignments found for this employee.');

        $deleted = DB::table('assignment_managers')
            ->where('id', $id)
            ->whereIn('employee_assignment_id', $assignmentIds)
            ->delete();

        abort_if($deleted === 0, 404, 'Reporting manager assignment not found.');

        return redirect()->back()->with('success', 'Reporting manager removed.');
    }
}
