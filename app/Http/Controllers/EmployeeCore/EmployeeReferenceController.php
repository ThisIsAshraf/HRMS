<?php

declare(strict_types=1);

namespace App\Http\Controllers\EmployeeCore;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SecurityAuditService;
use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\EmployeeCore\Services\EmployeeReferenceService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EmployeeReferenceController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SecurityAuditService $securityAudit,
        private readonly EmployeeReferenceService $referenceService,
    ) {}

    public function store(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->authorizeEmployeeWrite($user, (int) $employment->legal_entity_id);

        $cfg = $this->referenceService->settings();
        $activeCount = DB::table('person_references')
            ->where('person_id', $employment->person_id)
            ->whereNull('deleted_at')
            ->count();

        if ($cfg['max_count'] > 0 && $activeCount >= $cfg['max_count']) {
            throw ValidationException::withMessages([
                'full_name' => "Maximum configured references ({$cfg['max_count']}) reached. Adjust this limit in Site Settings → Reference Types & Rules.",
            ]);
        }

        $validated = $this->validateReference($request, null, $cfg['require_email_or_phone']);
        $now = now('UTC');
        $status = (string) ($validated['verification_status'] ?? 'pending');
        $refCode = $this->referenceService->generateNextReferenceCode();

        $recordData = [
            'uuid' => (string) Str::uuid(),
            'reference_code' => $refCode,
            'person_id' => (int) $employment->person_id,
            'employment_id' => (int) $employment->id,
            'full_name' => trim($validated['full_name']),
            'relationship_type' => (string) $validated['relationship_type'],
            'company_organization' => $this->nullableTrim($validated['company_organization'] ?? null),
            'job_title' => $this->nullableTrim($validated['job_title'] ?? null),
            'email' => $this->nullableLowerTrim($validated['email'] ?? null),
            'phone' => $this->nullableTrim($validated['phone'] ?? null),
            'known_duration' => $this->nullableTrim($validated['known_duration'] ?? null),
            'verification_status' => $status,
            'verified_at' => $status === 'verified' ? $now : null,
            'verified_by_user_id' => $status === 'verified' ? $user->id : null,
            'notes' => $this->nullableTrim($validated['notes'] ?? null),
            'created_by_user_id' => $user->id,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        DB::table('person_references')->insert($recordData);

        $this->securityAudit->recordMutation(
            actorUserId: $user->id,
            legalEntityId: (int) $employment->legal_entity_id,
            auditableType: 'employment',
            auditableId: (int) $employment->id,
            action: 'employee.reference.created',
            oldValues: [],
            newValues: [
                'reference_code' => $refCode,
                'full_name' => $recordData['full_name'],
                'relationship_type' => $recordData['relationship_type'],
                'company_organization' => $recordData['company_organization'],
                'verification_status' => $status,
            ],
        );

        return redirect()->back()->with('success', "Reference {$refCode} ({$recordData['full_name']}) added.");
    }

    public function update(Request $request, string $uuid, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->authorizeEmployeeWrite($user, (int) $employment->legal_entity_id);

        $existing = DB::table('person_references')
            ->where('id', $id)
            ->where('person_id', $employment->person_id)
            ->whereNull('deleted_at')
            ->first();

        abort_if($existing === null, 404, 'Employee reference record not found.');

        $cfg = $this->referenceService->settings();
        $validated = $this->validateReference(
            $request,
            (string) $existing->relationship_type,
            $cfg['require_email_or_phone'],
        );

        $now = now('UTC');
        $newStatus = (string) ($validated['verification_status'] ?? $existing->verification_status ?? 'pending');
        $oldStatus = (string) ($existing->verification_status ?? 'pending');

        $verifiedAt = $existing->verified_at;
        $verifiedBy = $existing->verified_by_user_id;
        if ($newStatus === 'verified' && $oldStatus !== 'verified') {
            $verifiedAt = $now;
            $verifiedBy = $user->id;
        } elseif ($newStatus !== 'verified') {
            $verifiedAt = null;
            $verifiedBy = null;
        }

        $updatePayload = [
            'full_name' => trim($validated['full_name']),
            'relationship_type' => (string) $validated['relationship_type'],
            'company_organization' => $this->nullableTrim($validated['company_organization'] ?? null),
            'job_title' => $this->nullableTrim($validated['job_title'] ?? null),
            'email' => $this->nullableLowerTrim($validated['email'] ?? null),
            'phone' => $this->nullableTrim($validated['phone'] ?? null),
            'known_duration' => $this->nullableTrim($validated['known_duration'] ?? null),
            'verification_status' => $newStatus,
            'verified_at' => $verifiedAt,
            'verified_by_user_id' => $verifiedBy,
            'notes' => $this->nullableTrim($validated['notes'] ?? null),
            'updated_at' => $now,
        ];

        $oldSnapshot = $this->referenceService->snapshotRow($existing);

        DB::table('person_references')
            ->where('id', $id)
            ->where('person_id', $employment->person_id)
            ->update($updatePayload);

        $this->securityAudit->recordMutation(
            actorUserId: $user->id,
            legalEntityId: (int) $employment->legal_entity_id,
            auditableType: 'employment',
            auditableId: (int) $employment->id,
            action: 'employee.reference.updated',
            oldValues: $oldSnapshot,
            newValues: [
                'reference_code' => (string) $existing->reference_code,
                'full_name' => $updatePayload['full_name'],
                'relationship_type' => $updatePayload['relationship_type'],
                'company_organization' => $updatePayload['company_organization'],
                'job_title' => $updatePayload['job_title'],
                'email' => $updatePayload['email'],
                'phone' => $updatePayload['phone'],
                'known_duration' => $updatePayload['known_duration'],
                'verification_status' => $updatePayload['verification_status'],
                'notes' => $updatePayload['notes'],
            ],
        );

        return redirect()->back()->with('success', "Reference {$existing->reference_code} updated.");
    }

    public function destroy(Request $request, string $uuid, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->authorizeEmployeeWrite($user, (int) $employment->legal_entity_id);

        $existing = DB::table('person_references')
            ->where('id', $id)
            ->where('person_id', $employment->person_id)
            ->whereNull('deleted_at')
            ->first();

        abort_if($existing === null, 404, 'Employee reference record not found.');

        DB::table('person_references')
            ->where('id', $id)
            ->where('person_id', $employment->person_id)
            ->update([
                'deleted_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);

        $this->securityAudit->recordMutation(
            actorUserId: $user->id,
            legalEntityId: (int) $employment->legal_entity_id,
            auditableType: 'employment',
            auditableId: (int) $employment->id,
            action: 'employee.reference.deleted',
            oldValues: $this->referenceService->snapshotRow($existing),
            newValues: [
                'reference_code' => (string) $existing->reference_code,
                'status' => 'Deleted',
            ],
        );

        return redirect()->back()->with('success', "Reference {$existing->reference_code} deleted.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validateReference(Request $request, ?string $keepExistingTypeCode, bool $requireContact): array
    {
        $allowedTypes = $this->referenceService->allowedTypeCodesForUpdate($keepExistingTypeCode);

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'relationship_type' => ['required', 'string', 'max:80', Rule::in($allowedTypes)],
            'company_organization' => ['nullable', 'string', 'max:150'],
            'job_title' => ['nullable', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:191'],
            'phone' => ['nullable', 'string', 'max:50'],
            'known_duration' => ['nullable', 'string', 'max:80'],
            'verification_status' => ['nullable', 'string', Rule::in(EmployeeReferenceService::VERIFICATION_STATUSES)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $email = trim((string) ($validated['email'] ?? ''));
        $phone = trim((string) ($validated['phone'] ?? ''));

        if ($requireContact && $email === '' && $phone === '') {
            throw ValidationException::withMessages([
                'email' => 'Please provide at least an email address or phone number for this reference.',
                'phone' => 'Please provide at least a phone number or email address for this reference.',
            ]);
        }

        return $validated;
    }

    private function authorizeEmployeeWrite(User $user, int $legalEntityId): void
    {
        if ($this->scopeService->hasGlobalAdminRole($user)) {
            return;
        }

        $this->scopeService->authorizePermission($user, 'employee.update', $legalEntityId);
    }

    private function nullableTrim(?string $value): ?string
    {
        $clean = trim((string) ($value ?? ''));

        return $clean !== '' ? $clean : null;
    }

    private function nullableLowerTrim(?string $value): ?string
    {
        $clean = strtolower(trim((string) ($value ?? '')));

        return $clean !== '' ? $clean : null;
    }
}
