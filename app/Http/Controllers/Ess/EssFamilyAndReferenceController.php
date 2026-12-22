<?php

declare(strict_types=1);

namespace App\Http\Controllers\Ess;

use App\Domains\Administration\Services\EssChangeNotificationService;
use App\Domains\Administration\Services\EssChangeRequestService;
use App\Domains\EmployeeCore\Services\EmployeeFamilyRecordService;
use App\Domains\EmployeeCore\Services\EmployeeReferenceService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EssFamilyAndReferenceController extends Controller
{
    public function __construct(
        private readonly EssChangeRequestService $changeRequests,
        private readonly EssChangeNotificationService $essNotifier,
        private readonly EmployeeFamilyRecordService $familyService,
        private readonly EmployeeReferenceService $referenceService,
    ) {}

    public function storeFamily(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $emp = $this->resolveOwnedEmployment($user);
        abort_if($emp === null, 403, 'No employee profile linked to your account.');

        $kind = (string) $request->input('type', 'emergency');
        abort_unless(in_array($kind, ['emergency', 'dependent'], true), 422);

        $cfg = $this->familyService->settings();
        $table = $kind === 'emergency' ? 'emergency_contacts' : 'dependents';
        $maxKey = $kind === 'emergency' ? $cfg['ec_max_count'] : $cfg['dep_max_count'];
        $currentCount = DB::table($table)->where('person_id', (int) $emp->person_id)->count();

        if ($maxKey > 0 && $currentCount >= $maxKey) {
            throw ValidationException::withMessages([
                'full_name' => "Maximum configured {$kind} records ({$maxKey}) reached.",
            ]);
        }

        $validated = $this->validateFamilyPayload($request, $kind, null, false);
        $stagedPhoto = $this->stageUploadedPhoto($request);
        $relName = $this->resolveRelationshipLabel($validated);
        $fullName = trim((string) ($validated['full_name'] ?? $validated['name'] ?? ''));

        $payload = [
            'type' => $kind,
            'full_name' => $fullName,
            'name' => $fullName,
            'relationship' => $relName,
            'relationship_id' => $this->familyService->resolveRelationshipId($relName),
            'phone' => trim((string) ($validated['phone'] ?? '')),
            'address' => trim((string) ($validated['address'] ?? '')),
            'identifier_type' => trim((string) ($validated['identifier_type'] ?? '')),
            'identifier_number' => trim((string) ($validated['identifier_number'] ?? '')),
            'date_of_birth' => (string) ($validated['date_of_birth'] ?? ''),
            'is_primary' => (bool) ($validated['is_primary'] ?? ($currentCount === 0)),
            'is_beneficiary' => (bool) ($validated['is_beneficiary'] ?? true),
            'staged_photo_path' => $stagedPhoto,
        ];

        $actionType = $kind === 'emergency' ? 'add_emergency' : 'add_dependent';
        $summary = $kind === 'emergency' ? "Add Emergency Contact ({$fullName})" : "Add Family Dependent ({$fullName})";
        $display = array_filter([
            'Full Name' => $fullName,
            'Relationship' => $relName,
            'Phone Number' => $payload['phone'] ?: null,
            'Residential Address' => $payload['address'] ?: null,
            'NID / Govt ID' => $payload['identifier_number'] !== ''
                ? strtoupper($payload['identifier_type'] ?: 'NID') . ': ' . $payload['identifier_number']
                : null,
            'Date of Birth' => $kind === 'dependent' && $payload['date_of_birth'] !== '' ? $payload['date_of_birth'] : null,
            'Photo Uploaded' => $stagedPhoto !== null ? 'Yes (ready for reviewer preview)' : null,
        ], static fn ($v): bool => $v !== null && $v !== '');

        if ($this->changeRequests->requiresApproval('emergency')) {
            $this->changeRequests->submitRequest($user, $emp, 'emergency', $actionType, $summary, $payload, $display);

            return redirect()->back()->with('success', "{$summary} submitted for Global Admin / HR / Manager approval.");
        }

        $this->changeRequests->applyRequestPayload($actionType, $emp, $payload, $user->id, false);
        $this->essNotifier->notifyChange($user, $emp, 'emergency', $summary, $display);

        return redirect()->back()->with('success', "{$summary} saved.");
    }

    public function updateFamily(Request $request, string $type, int $id): RedirectResponse
    {
        abort_unless(in_array($type, ['emergency', 'dependent'], true), 404);

        /** @var User $user */
        $user = $request->user();
        $emp = $this->resolveOwnedEmployment($user);
        abort_if($emp === null, 403);

        $table = $type === 'emergency' ? 'emergency_contacts' : 'dependents';
        $existing = DB::table($table)
            ->leftJoin('relationships', 'relationships.id', '=', "{$table}.relationship_id")
            ->where("{$table}.id", $id)
            ->where("{$table}.person_id", (int) $emp->person_id)
            ->select(["{$table}.*", 'relationships.name as relationship_name'])
            ->first();

        abort_if($existing === null, 404, 'Record not found.');

        $alreadyHasPhoto = ! empty($existing->photo_path);
        $removePhoto = $request->boolean('remove_photo');
        $validated = $this->validateFamilyPayload($request, $type, (string) ($existing->identifier_type ?? ''), $alreadyHasPhoto && ! $removePhoto);

        $stagedPhoto = $this->stageUploadedPhoto($request);
        $relName = $this->resolveRelationshipLabel($validated);
        $fullName = trim((string) ($validated['full_name'] ?? $validated['name'] ?? ''));

        $payload = [
            'record_id' => $id,
            'type' => $type,
            'full_name' => $fullName,
            'name' => $fullName,
            'relationship' => $relName,
            'relationship_id' => $this->familyService->resolveRelationshipId($relName),
            'phone' => trim((string) ($validated['phone'] ?? '')),
            'address' => trim((string) ($validated['address'] ?? '')),
            'identifier_type' => trim((string) ($validated['identifier_type'] ?? '')),
            'identifier_number' => trim((string) ($validated['identifier_number'] ?? '')),
            'date_of_birth' => (string) ($validated['date_of_birth'] ?? ''),
            'is_primary' => array_key_exists('is_primary', $validated) ? (bool) $validated['is_primary'] : (bool) ($existing->is_primary ?? false),
            'is_beneficiary' => array_key_exists('is_beneficiary', $validated) ? (bool) $validated['is_beneficiary'] : (bool) ($existing->is_insurance_beneficiary ?? true),
            'remove_photo' => $removePhoto,
            'staged_photo_path' => $stagedPhoto,
        ];

        $oldName = (string) ($existing->name ?? $existing->full_name ?? '');
        $code = (string) ($existing->record_code ?? strtoupper($type) . '-' . $id);
        $display = [
            'Record Code' => $code,
            'Full Name' => $oldName !== $fullName ? "{$oldName} → {$fullName}" : $fullName,
            'Relationship' => ((string) ($existing->relationship_name ?? '—')) !== $relName
                ? ((string) ($existing->relationship_name ?? '—')) . " → {$relName}"
                : $relName,
        ];

        $oldPhone = trim((string) ($existing->phone ?? ''));
        if ($oldPhone !== $payload['phone']) {
            $display['Phone'] = ($oldPhone ?: '—') . ' → ' . ($payload['phone'] ?: '—');
        }
        $oldAddr = trim((string) ($existing->address ?? ''));
        if ($oldAddr !== $payload['address']) {
            $display['Address'] = ($oldAddr ?: '—') . ' → ' . ($payload['address'] ?: '—');
        }
        $oldIdNum = trim((string) ($existing->identifier_number ?? ''));
        if ($oldIdNum !== $payload['identifier_number'] || ((string) ($existing->identifier_type ?? '')) !== $payload['identifier_type']) {
            $oldIdLabel = $oldIdNum !== '' ? strtoupper((string) ($existing->identifier_type ?: 'ID')) . ': ' . $oldIdNum : '—';
            $newIdLabel = $payload['identifier_number'] !== '' ? strtoupper($payload['identifier_type'] ?: 'NID') . ': ' . $payload['identifier_number'] : '—';
            $display['NID / Govt ID'] = "{$oldIdLabel} → {$newIdLabel}";
        }
        if ($stagedPhoto !== null) {
            $display['Photo'] = 'New photo uploaded (pending approval)';
        } elseif ($removePhoto) {
            $display['Photo'] = 'Remove current photo';
        }

        $actionType = $type === 'emergency' ? 'edit_emergency' : 'edit_dependent';
        $summary = ($type === 'emergency' ? 'Update Emergency Contact' : 'Update Family Dependent') . " ({$code})";

        if ($this->changeRequests->requiresApproval('emergency')) {
            $this->changeRequests->submitRequest($user, $emp, 'emergency', $actionType, $summary, $payload, $display);

            return redirect()->back()->with('success', "{$summary} submitted for Global Admin / HR / Manager approval.");
        }

        $this->changeRequests->applyRequestPayload($actionType, $emp, $payload, $user->id, false);
        $this->essNotifier->notifyChange($user, $emp, 'emergency', $summary, $display);

        return redirect()->back()->with('success', "{$summary} updated.");
    }

    public function destroyFamily(Request $request, string $type, int $id): RedirectResponse
    {
        abort_unless(in_array($type, ['emergency', 'dependent'], true), 404);

        /** @var User $user */
        $user = $request->user();
        $emp = $this->resolveOwnedEmployment($user);
        abort_if($emp === null, 403);

        $table = $type === 'emergency' ? 'emergency_contacts' : 'dependents';
        $existing = DB::table($table)
            ->where('id', $id)
            ->where('person_id', (int) $emp->person_id)
            ->first();
        abort_if($existing === null, 404);

        $name = (string) ($existing->name ?? $existing->full_name ?? '');
        $code = (string) ($existing->record_code ?? strtoupper($type) . '-' . $id);
        $actionType = $type === 'emergency' ? 'delete_emergency' : 'delete_dependent';
        $summary = ($type === 'emergency' ? 'Remove Emergency Contact' : 'Remove Family Dependent') . " ({$code})";
        $payload = ['record_id' => $id];
        $display = array_filter([
            'Record Code' => $code,
            'Full Name' => $name,
            'Phone' => (string) ($existing->phone ?? ''),
            'NID / Govt ID' => (string) ($existing->identifier_number ?? ''),
        ]);

        if ($this->changeRequests->requiresApproval('emergency')) {
            $this->changeRequests->submitRequest($user, $emp, 'emergency', $actionType, $summary, $payload, $display);

            return redirect()->back()->with('success', "{$summary} removal request submitted for Global Admin / HR / Manager approval.");
        }

        $this->changeRequests->applyRequestPayload($actionType, $emp, $payload, $user->id, false);
        $this->essNotifier->notifyChange($user, $emp, 'emergency', $summary, $display);

        return redirect()->back()->with('success', "{$summary} removed.");
    }

    public function storeReference(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $emp = $this->resolveOwnedEmployment($user);
        abort_if($emp === null, 403, 'No employee profile linked to your account.');

        $cfg = $this->referenceService->settings();
        $activeCount = DB::table('person_references')
            ->where('person_id', (int) $emp->person_id)
            ->whereNull('deleted_at')
            ->count();

        if ($cfg['max_count'] > 0 && $activeCount >= $cfg['max_count']) {
            throw ValidationException::withMessages([
                'full_name' => "Maximum configured references ({$cfg['max_count']}) reached.",
            ]);
        }

        $validated = $this->validateReferencePayload($request, null, $cfg['require_email_or_phone']);
        $fullName = trim($validated['full_name']);
        $typeLabel = $this->referenceTypeLabel((string) $validated['relationship_type']);

        $display = array_filter([
            'Reference Name' => $fullName,
            'Reference Type' => $typeLabel,
            'Company / Organization' => trim((string) ($validated['company_organization'] ?? '')),
            'Job Title' => trim((string) ($validated['job_title'] ?? '')),
            'Email' => trim((string) ($validated['email'] ?? '')),
            'Phone' => trim((string) ($validated['phone'] ?? '')),
            'Duration Known' => trim((string) ($validated['known_duration'] ?? '')),
        ]);

        $summary = "Add Employee Reference ({$fullName})";

        if ($this->changeRequests->requiresApproval('reference')) {
            $this->changeRequests->submitRequest($user, $emp, 'reference', 'add_reference', $summary, $validated, $display);

            return redirect()->back()->with('success', "{$summary} submitted for Global Admin / HR / Manager approval.");
        }

        $this->changeRequests->applyRequestPayload('add_reference', $emp, $validated, $user->id, false);
        $this->essNotifier->notifyChange($user, $emp, 'reference', $summary, $display);

        return redirect()->back()->with('success', "{$summary} added.");
    }

    public function updateReference(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $emp = $this->resolveOwnedEmployment($user);
        abort_if($emp === null, 403);

        $existing = DB::table('person_references')
            ->where('id', $id)
            ->where('person_id', (int) $emp->person_id)
            ->whereNull('deleted_at')
            ->first();
        abort_if($existing === null, 404, 'Reference record not found.');

        $cfg = $this->referenceService->settings();
        $validated = $this->validateReferencePayload($request, (string) $existing->relationship_type, $cfg['require_email_or_phone']);
        $payload = [...$validated, 'record_id' => $id];

        $fullName = trim($validated['full_name']);
        $code = (string) $existing->reference_code;
        $newTypeLabel = $this->referenceTypeLabel((string) $validated['relationship_type']);
        $oldTypeLabel = $this->referenceTypeLabel((string) $existing->relationship_type);

        $display = [
            'Reference Code' => $code,
            'Full Name' => $existing->full_name !== $fullName ? "{$existing->full_name} → {$fullName}" : $fullName,
            'Reference Type' => $oldTypeLabel !== $newTypeLabel ? "{$oldTypeLabel} → {$newTypeLabel}" : $newTypeLabel,
        ];

        foreach (['company_organization' => 'Company', 'job_title' => 'Job Title', 'email' => 'Email', 'phone' => 'Phone', 'known_duration' => 'Duration'] as $col => $lbl) {
            $oldVal = trim((string) ($existing->{$col} ?? ''));
            $newVal = trim((string) ($validated[$col] ?? ''));
            if ($oldVal !== $newVal) {
                $display[$lbl] = ($oldVal ?: '—') . ' → ' . ($newVal ?: '—');
            }
        }

        $summary = "Update Employee Reference ({$code})";

        if ($this->changeRequests->requiresApproval('reference')) {
            $this->changeRequests->submitRequest($user, $emp, 'reference', 'edit_reference', $summary, $payload, $display);

            return redirect()->back()->with('success', "{$summary} submitted for Global Admin / HR / Manager approval.");
        }

        $this->changeRequests->applyRequestPayload('edit_reference', $emp, $payload, $user->id, false);
        $this->essNotifier->notifyChange($user, $emp, 'reference', $summary, $display);

        return redirect()->back()->with('success', "{$summary} updated.");
    }

    public function destroyReference(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $emp = $this->resolveOwnedEmployment($user);
        abort_if($emp === null, 403);

        $existing = DB::table('person_references')
            ->where('id', $id)
            ->where('person_id', (int) $emp->person_id)
            ->whereNull('deleted_at')
            ->first();
        abort_if($existing === null, 404, 'Reference record not found.');

        $code = (string) $existing->reference_code;
        $summary = "Remove Employee Reference ({$code})";
        $payload = ['record_id' => $id];
        $display = array_filter([
            'Reference Code' => $code,
            'Full Name' => (string) $existing->full_name,
            'Company' => (string) ($existing->company_organization ?? ''),
            'Contact' => trim(implode(' · ', array_filter([(string) ($existing->email ?? ''), (string) ($existing->phone ?? '')]))),
        ]);

        if ($this->changeRequests->requiresApproval('reference')) {
            $this->changeRequests->submitRequest($user, $emp, 'reference', 'delete_reference', $summary, $payload, $display);

            return redirect()->back()->with('success', "{$summary} removal request submitted for Global Admin / HR / Manager approval.");
        }

        $this->changeRequests->applyRequestPayload('delete_reference', $emp, $payload, $user->id, false);
        $this->essNotifier->notifyChange($user, $emp, 'reference', $summary, $display);

        return redirect()->back()->with('success', "{$summary} removed.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validateFamilyPayload(Request $request, string $kind, ?string $keepIdType, bool $alreadyHasPhoto): array
    {
        $cfg = $this->familyService->settings();
        $maxPhotoKb = $cfg['max_photo_mb'] * 1024;
        $allowedIdTypes = $this->familyService->allowedIdentifierTypeCodes($keepIdType);

        if (! $request->filled('full_name') && $request->filled('name')) {
            $request->merge(['full_name' => $request->input('name')]);
        }

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'relationship' => ['nullable', 'string', 'max:80'],
            'relationship_id' => ['nullable', 'integer', 'exists:relationships,id'],
            'phone' => ($kind === 'emergency' || $cfg['require_dependent_phone'])
                ? ['required', 'string', 'max:50']
                : ['nullable', 'string', 'max:50'],
            'address' => $cfg['require_address']
                ? ['required', 'string', 'max:1000']
                : ['nullable', 'string', 'max:1000'],
            'identifier_type' => ['nullable', 'string', 'max:60', Rule::in($allowedIdTypes)],
            'identifier_number' => $cfg['require_identifier']
                ? ['required', 'string', 'max:120']
                : ['nullable', 'string', 'max:120'],
            'date_of_birth' => ['nullable', 'date'],
            'is_primary' => ['nullable', 'boolean'],
            'is_beneficiary' => ['nullable', 'boolean'],
            'remove_photo' => ['nullable', 'boolean'],
            'photo' => ($cfg['require_photo'] && ! $alreadyHasPhoto)
                ? ['required', 'image', 'mimes:jpg,jpeg,png,webp', "max:{$maxPhotoKb}"]
                : ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', "max:{$maxPhotoKb}"],
        ]);

        if (! empty($validated['identifier_number']) && empty($validated['identifier_type'])) {
            $validated['identifier_type'] = $allowedIdTypes[0] ?? 'nid';
        }

        return $validated;
    }

    /**
     * @return array<string, mixed>
     */
    private function validateReferencePayload(Request $request, ?string $keepType, bool $requireContact): array
    {
        $allowedTypes = $this->referenceService->allowedTypeCodesForUpdate($keepType);

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'relationship_type' => ['required', 'string', 'max:80', Rule::in($allowedTypes)],
            'company_organization' => ['nullable', 'string', 'max:150'],
            'job_title' => ['nullable', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:191'],
            'phone' => ['nullable', 'string', 'max:50'],
            'known_duration' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:1500'],
        ]);

        $email = trim((string) ($validated['email'] ?? ''));
        $phone = trim((string) ($validated['phone'] ?? ''));
        if ($requireContact && $email === '' && $phone === '') {
            throw ValidationException::withMessages([
                'email' => 'Please provide at least an email address or phone number for this reference.',
            ]);
        }

        return $validated;
    }

    private function stageUploadedPhoto(Request $request): ?string
    {
        if (! $request->hasFile('photo')) {
            return null;
        }

        /** @var UploadedFile $file */
        $file = $request->file('photo');
        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $filename = 'ess_' . now('UTC')->format('YmdHis') . '_' . Str::lower(Str::random(12)) . '.' . $ext;
        $file->storeAs('ess_staged_photos', $filename, 'local');

        return "ess_staged_photos/{$filename}";
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function resolveRelationshipLabel(array $validated): string
    {
        if (! empty($validated['relationship'])) {
            return trim((string) $validated['relationship']);
        }
        if (! empty($validated['relationship_id'])) {
            $found = DB::table('relationships')->where('id', (int) $validated['relationship_id'])->value('name');
            if ($found) {
                return (string) $found;
            }
        }

        return 'Spouse';
    }

    private function referenceTypeLabel(string $code): string
    {
        foreach ($this->referenceService->settings()['types'] as $t) {
            if ($t['code'] === $code) {
                return $t['name'];
            }
        }

        return ucwords(str_replace('_', ' ', $code));
    }

    private function resolveOwnedEmployment(User $user): ?object
    {
        if ($user->person_id === null) {
            return null;
        }

        return DB::table('employments')
            ->where('person_id', $user->person_id)
            ->whereNull('deleted_at')
            ->first();
    }
}
