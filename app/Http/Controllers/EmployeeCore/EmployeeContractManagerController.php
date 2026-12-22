<?php

declare(strict_types=1);

namespace App\Http\Controllers\EmployeeCore;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SecurityAuditService;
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
        private readonly SecurityAuditService $securityAudit,
    ) {}

    public function updateContract(Request $request, string $uuid, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->authorizeEmployeeWrite($user, (int) $employment->legal_entity_id);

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

        $this->securityAudit->recordMutation(
            actorUserId: $user->id,
            legalEntityId: (int) $employment->legal_entity_id,
            auditableType: 'employment',
            auditableId: (int) $employment->id,
            action: 'employee.contract.updated',
            oldValues: [
                'contract_number' => (string) ($contract->contract_number ?? ''),
                'start_date' => (string) ($contract->start_date ?? ''),
                'end_date' => $contract->end_date ? (string) $contract->end_date : null,
                'notice_period_days' => (int) ($contract->notice_period_days ?? 0),
            ],
            newValues: [
                'contract_number' => $payload['contract_number'],
                'start_date' => $payload['start_date'],
                'end_date' => $payload['end_date'],
                'notice_period_days' => $payload['notice_period_days'],
            ],
        );

        return redirect()->back()->with('success', 'Employment contract updated.');
    }

    public function destroyContract(Request $request, string $uuid, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->authorizeEmployeeWrite($user, (int) $employment->legal_entity_id);

        $contract = DB::table('employment_contracts')
            ->where('id', $id)
            ->where('employment_id', $employment->id)
            ->first();

        abort_if($contract === null, 404, 'Contract not found for this employee.');

        DB::table('employment_contracts')
            ->where('id', $id)
            ->where('employment_id', $employment->id)
            ->delete();

        $this->securityAudit->recordMutation(
            actorUserId: $user->id,
            legalEntityId: (int) $employment->legal_entity_id,
            auditableType: 'employment',
            auditableId: (int) $employment->id,
            action: 'employee.contract.deleted',
            oldValues: [
                'contract_number' => (string) ($contract->contract_number ?? "Contract #{$id}"),
                'start_date' => (string) ($contract->start_date ?? ''),
            ],
            newValues: [
                'contract_number' => 'Deleted',
            ],
        );

        return redirect()->back()->with('success', 'Employment contract deleted.');
    }

    public function updateManager(Request $request, string $uuid, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->authorizeEmployeeWrite($user, (int) $employment->legal_entity_id);

        $validated = $request->validate([
            'manager_type' => ['required', 'in:primary,dotted_line,functional'],
        ]);

        $assignmentIds = DB::table('employee_assignments')
            ->where('employment_id', $employment->id)
            ->pluck('id')
            ->map(static fn ($aid): int => (int) $aid)
            ->all();
        abort_if($assignmentIds === [], 404, 'No assignments found for this employee.');

        $row = DB::table('assignment_managers')
            ->where('id', $id)
            ->whereIn('employee_assignment_id', $assignmentIds)
            ->first();
        abort_if($row === null, 404, 'Reporting manager assignment not found.');

        $mgrLabel = $this->describeManagerEmployment((int) $row->manager_employment_id);
        $oldType = (string) $row->reporting_type;
        $newType = (string) $validated['manager_type'];

        $conflict = DB::table('assignment_managers')
            ->where('employee_assignment_id', $row->employee_assignment_id)
            ->where('manager_employment_id', $row->manager_employment_id)
            ->where('reporting_type', $newType)
            ->where('id', '!=', $id)
            ->exists();

        if ($conflict) {
            DB::table('assignment_managers')->where('id', $id)->delete();
        } else {
            DB::table('assignment_managers')
                ->where('id', $id)
                ->update([
                    'reporting_type' => $newType,
                    'updated_at' => now('UTC'),
                ]);
        }

        $this->securityAudit->recordMutation(
            actorUserId: $user->id,
            legalEntityId: (int) $employment->legal_entity_id,
            auditableType: 'employment',
            auditableId: (int) $employment->id,
            action: 'employee.manager.updated',
            oldValues: [
                'reporting_manager' => $mgrLabel,
                'reporting_type' => $oldType,
            ],
            newValues: [
                'reporting_manager' => $mgrLabel,
                'reporting_type' => $newType,
            ],
        );

        return redirect()->back()->with('success', 'Reporting manager type updated.');
    }

    public function destroyManager(Request $request, string $uuid, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->authorizeEmployeeWrite($user, (int) $employment->legal_entity_id);

        $assignmentIds = DB::table('employee_assignments')
            ->where('employment_id', $employment->id)
            ->pluck('id')
            ->map(static fn ($aid): int => (int) $aid)
            ->all();
        abort_if($assignmentIds === [], 404, 'No assignments found for this employee.');

        $row = DB::table('assignment_managers')
            ->where('id', $id)
            ->whereIn('employee_assignment_id', $assignmentIds)
            ->first();
        abort_if($row === null, 404, 'Reporting manager assignment not found.');

        $mgrLabel = $this->describeManagerEmployment((int) $row->manager_employment_id);
        $oldType = (string) $row->reporting_type;

        DB::table('assignment_managers')
            ->where('id', $id)
            ->whereIn('employee_assignment_id', $assignmentIds)
            ->delete();

        $this->securityAudit->recordMutation(
            actorUserId: $user->id,
            legalEntityId: (int) $employment->legal_entity_id,
            auditableType: 'employment',
            auditableId: (int) $employment->id,
            action: 'employee.manager.removed',
            oldValues: [
                'reporting_manager' => "{$mgrLabel} ({$oldType})",
            ],
            newValues: [
                'reporting_manager' => 'Removed',
            ],
        );

        return redirect()->back()->with('success', 'Reporting manager removed.');
    }

    private function authorizeEmployeeWrite(User $user, int $legalEntityId): void
    {
        if ($this->scopeService->hasGlobalAdminRole($user)) {
            return;
        }

        $this->scopeService->authorizePermission($user, 'employee.update', $legalEntityId);
    }

    private function describeManagerEmployment(int $managerEmploymentId): string
    {
        $mgr = DB::table('employments as e')
            ->join('persons as p', 'p.id', '=', 'e.person_id')
            ->where('e.id', $managerEmploymentId)
            ->first(['e.employee_number', 'p.first_name', 'p.middle_name', 'p.last_name']);

        if ($mgr === null) {
            return "Manager #{$managerEmploymentId}";
        }

        $name = trim(implode(' ', array_filter([$mgr->first_name, $mgr->middle_name, $mgr->last_name])));

        return "{$name} ({$mgr->employee_number})";
    }
}
