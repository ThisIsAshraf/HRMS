<?php

declare(strict_types=1);

namespace App\Http\Controllers\Ess;

use App\Domains\Administration\Services\EssChangeNotificationService;
use App\Domains\Administration\Services\EssChangeRequestService;
use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Documents\Services\DocumentManagementService;
use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EssPortalController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SystemSettingsService $settingsService,
        private readonly DocumentManagementService $documentService,
        private readonly EssChangeNotificationService $essNotifier,
        private readonly EssChangeRequestService $essChangeRequests,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $perPage = $this->settingsService->perPage();

        $canManageHr = $this->scopeService->hasGlobalScope($user)
            || $this->userHasPermission($user, 'employee.update')
            || $this->userHasPermission($user, 'org.manage');

        $canPublishAnnouncements = $this->scopeService->hasGlobalScope($user)
            || $this->userHasPermission($user, 'org.manage');
        $allowedEntityIds = $this->scopeService->allowedLegalEntityIds($user);

        $myEmployment = $user->person_id !== null
            ? DB::table('employments')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
                ->leftJoin('employee_assignments as ea', static function ($join): void {
                    $join->on('ea.employment_id', '=', 'employments.id')
                        ->where('ea.is_primary', '=', true)
                        ->whereNull('ea.effective_to');
                })
                ->leftJoin('departments', 'departments.id', '=', 'ea.department_id')
                ->leftJoin('branches', 'branches.id', '=', 'ea.branch_id')
                ->leftJoin('job_positions', 'job_positions.id', '=', 'ea.job_position_id')
                ->where('employments.person_id', $user->person_id)
                ->whereNull('employments.deleted_at')
                ->select([
                    'employments.*',
                    'persons.first_name',
                    'persons.middle_name',
                    'persons.last_name',
                    'persons.preferred_name',
                    'persons.marital_status',
                    'persons.blood_group',
                    'persons.gender_code',
                    'persons.date_of_birth',
                    'persons.profile_photo_path',
                    'legal_entities.code as legal_entity_code',
                    'legal_entities.legal_name',
                    'departments.name as department_name',
                    'branches.name as branch_name',
                    'job_positions.title as position_title',
                ])
                ->first()
            : null;

        $empId = $myEmployment !== null ? (int) $myEmployment->id : 0;
        $personId = $myEmployment !== null ? (int) $myEmployment->person_id : 0;

        $contacts = $personId > 0
            ? DB::table('person_contact_details')
                ->join('contact_types', 'contact_types.id', '=', 'person_contact_details.contact_type_id')
                ->where('person_contact_details.person_id', $personId)
                ->pluck('person_contact_details.value', 'contact_types.code')
                ->all()
            : [];

        $addresses = $personId > 0
            ? DB::table('person_addresses')
                ->join('address_types', 'address_types.id', '=', 'person_addresses.address_type_id')
                ->leftJoin('countries', 'countries.id', '=', 'person_addresses.country_id')
                ->where('person_addresses.person_id', $personId)
                ->select([
                    'person_addresses.id',
                    'address_types.code as type_code',
                    'address_types.name as type_name',
                    'person_addresses.country_id',
                    'countries.name as country_name',
                    'person_addresses.address_line_1',
                    'person_addresses.address_line_2',
                    'person_addresses.postal_code',
                ])
                ->get()
            : collect();

        $emergencyContacts = $personId > 0
            ? DB::table('emergency_contacts')
                ->leftJoin('relationships', 'relationships.id', '=', 'emergency_contacts.relationship_id')
                ->where('emergency_contacts.person_id', $personId)
                ->select(['emergency_contacts.id', 'emergency_contacts.name', 'emergency_contacts.phone', 'relationships.name as relationship_name'])
                ->get()
            : collect();

        $dependents = $personId > 0
            ? DB::table('dependents')
                ->leftJoin('relationships', 'relationships.id', '=', 'dependents.relationship_id')
                ->where('dependents.person_id', $personId)
                ->select(['dependents.id', 'dependents.full_name', 'dependents.date_of_birth', 'relationships.name as relationship_name'])
                ->get()
            : collect();

        $bankAccounts = $empId > 0
            ? DB::table('employee_bank_accounts')
                ->leftJoin('banks', 'banks.id', '=', 'employee_bank_accounts.bank_id')
                ->leftJoin('currencies', 'currencies.id', '=', 'employee_bank_accounts.currency_id')
                ->where('employee_bank_accounts.employment_id', $empId)
                ->whereNull('employee_bank_accounts.deleted_at')
                ->select([
                    'employee_bank_accounts.id',
                    'employee_bank_accounts.account_holder_name',
                    DB::raw('COALESCE(banks.name, "Bank Account") as bank_name'),
                    'employee_bank_accounts.masked_account_number',
                    'employee_bank_accounts.swift_bic',
                    'employee_bank_accounts.country_routing_details',
                    'employee_bank_accounts.verification_status',
                    'employee_bank_accounts.is_primary',
                    'currencies.code as currency_code',
                ])
                ->orderByDesc('employee_bank_accounts.is_primary')
                ->orderByDesc('employee_bank_accounts.id')
                ->get()
            : collect();

        $myChangeRequests = $empId > 0 && Schema::hasTable('ess_change_requests')
            ? DB::table('ess_change_requests as ecr')
                ->join('employments', 'employments.id', '=', 'ecr.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
                ->leftJoin('users as reviewer', 'reviewer.id', '=', 'ecr.reviewed_by_user_id')
                ->where('ecr.employment_id', $empId)
                ->select([
                    'ecr.*',
                    'employments.uuid as employment_uuid',
                    'employments.employee_number',
                    'persons.first_name',
                    'persons.last_name',
                    'legal_entities.code as legal_entity_code',
                    'reviewer.name as reviewed_by_name',
                ])
                ->orderByDesc('ecr.id')
                ->paginate($perPage, ['*'], 'change_requests_page')
                ->withQueryString()
                ->through(fn ($row): array => $this->essChangeRequests->formatRequestForUi($row))
            : null;

        $avatarPath = (string) (DB::table('system_settings')
            ->where('group', 'user_profile')
            ->where('key', "user_{$user->id}_avatar")
            ->value('value') ?? '');

        $resolvedAvatarUrl = null;
        if ($avatarPath !== '' && Storage::disk('public')->exists($avatarPath)) {
            $resolvedAvatarUrl = asset('storage/' . ltrim($avatarPath, '/'));
        } elseif ($myEmployment !== null && ! empty($myEmployment->profile_photo_path)) {
            $resolvedAvatarUrl = "/employees/{$myEmployment->uuid}/photo";
        }

        $announcements = DB::table('company_announcements')
            ->leftJoin('legal_entities', 'legal_entities.id', '=', 'company_announcements.legal_entity_id')
            ->when($myEmployment !== null && ! $canManageHr, static function ($q) use ($myEmployment): void {
                $q->whereNull('company_announcements.legal_entity_id')
                    ->orWhere('company_announcements.legal_entity_id', (int) $myEmployment->legal_entity_id);
            })
            ->select(['company_announcements.*', 'legal_entities.code as legal_entity_code'])
            ->orderByDesc('company_announcements.published_at')
            ->paginate($perPage, ['*'], 'announcements_page')
            ->withQueryString();

        $hrRequests = DB::table('hr_service_requests')
            ->join('employments', 'employments.id', '=', 'hr_service_requests.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->when(! $canManageHr, fn ($q) => $q->where('hr_service_requests.employment_id', $empId))
            ->when($canManageHr && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->select(['hr_service_requests.*', 'employments.employee_number', 'persons.first_name', 'persons.last_name'])
            ->orderByDesc('hr_service_requests.id')
            ->paginate($perPage, ['*'], 'requests_page')
            ->withQueryString();

        $myPayslips = $empId > 0
            ? DB::table('payslips')
                ->join('payroll_items', 'payroll_items.id', '=', 'payslips.payroll_item_id')
                ->join('currencies', 'currencies.id', '=', 'payroll_items.currency_id')
                ->where('payslips.employment_id', $empId)
                ->select(['payslips.uuid', 'payslips.payslip_number', 'payroll_items.net_pay_amount', 'currencies.code as currency_code'])
                ->orderByDesc('payslips.id')
                ->paginate($perPage, ['*'], 'payslips_page')
                ->withQueryString()
            : null;

        $myDocuments = $empId > 0
            ? DB::table('employee_documents')
                ->join('document_types', 'document_types.id', '=', 'employee_documents.document_type_id')
                ->where('employee_documents.employment_id', $empId)
                ->whereNull('employee_documents.deleted_at')
                ->select(['employee_documents.uuid', 'employee_documents.title', 'employee_documents.expiry_date', 'document_types.name as type_name'])
                ->orderByDesc('employee_documents.id')
                ->paginate($perPage, ['*'], 'documents_page')
                ->withQueryString()
            : null;

        $myLeaveBalances = $empId > 0
            ? DB::table('leave_entitlements')
                ->join('leave_types', 'leave_types.id', '=', 'leave_entitlements.leave_type_id')
                ->where('leave_entitlements.employment_id', $empId)
                ->select(['leave_entitlements.id', 'leave_types.name as leave_type_name', 'leave_entitlements.available_balance_days'])
                ->get()
            : collect();

        $myAttendance = $empId > 0
            ? DB::table('attendance_records')
                ->where('employment_id', $empId)
                ->orderByDesc('work_date')
                ->paginate($perPage, ['*'], 'attendance_page')
                ->withQueryString()
            : null;

        return Inertia::render('Ess/Index', [
            'canManageHr' => $canManageHr,
            'canPublishAnnouncements' => $canPublishAnnouncements,
            'avatarUrl' => $resolvedAvatarUrl,
            'myEmployment' => $myEmployment,
            'contacts' => $contacts,
            'addresses' => $addresses,
            'emergencyContacts' => $emergencyContacts,
            'dependents' => $dependents,
            'bankAccounts' => $bankAccounts,
            'myChangeRequests' => $myChangeRequests,
            'countries' => DB::table('countries')->select(['id', 'iso2', 'name'])->orderBy('name')->get(),
            'documentTypes' => DB::table('document_types')->select(['id', 'code', 'name'])->orderBy('name')->get(),
            'relationships' => DB::table('relationships')->select(['id', 'code', 'name'])->orderBy('id')->get(),
            'legalEntities' => $canPublishAnnouncements
                ? DB::table('legal_entities')
                    ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('id', $allowedEntityIds))
                    ->select(['id', 'code', 'legal_name'])
                    ->get()
                : [],
            'announcements' => $announcements,
            'hrRequests' => $hrRequests,
            'myPayslips' => $myPayslips,
            'myDocuments' => $myDocuments,
            'myLeaveBalances' => $myLeaveBalances,
            'myAttendance' => $myAttendance,
        ]);
    }

    public function storeAnnouncement(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.manage');

        $validated = $request->validate([
            'legal_entity_id' => ['nullable', 'integer', 'exists:legal_entities,id'],
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string'],
            'priority' => ['required', 'in:normal,important,urgent'],
        ]);

        DB::table('company_announcements')->insert([
            'uuid' => (string) Str::uuid(),
            'legal_entity_id' => $validated['legal_entity_id'] ?: null,
            'title' => $validated['title'],
            'body' => $validated['body'],
            'priority' => $validated['priority'],
            'published_by_user_id' => $user->id,
            'published_at' => now('UTC'),
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Company announcement published.');
    }

    public function storeHrRequest(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $emp = $this->resolveOwnedEmployment($user);
        abort_if($emp === null, 403, 'No employee profile linked to your account.');

        $validated = $request->validate([
            'category' => ['required', 'string', 'max:80'],
            'subject' => ['required', 'string', 'max:200'],
            'details' => ['required', 'string'],
        ]);

        DB::table('hr_service_requests')->insert([
            'uuid' => (string) Str::uuid(),
            'employment_id' => (int) $emp->id,
            'category' => $validated['category'],
            'subject' => $validated['subject'],
            'details' => $validated['details'],
            'status' => 'open',
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        $this->essNotifier->notifyChange($user, $emp, 'profile', 'New HR Service Request Submitted', [
            'Category' => $validated['category'],
            'Subject' => $validated['subject'],
            'Details' => $validated['details'],
        ]);

        return redirect()->back()->with('success', 'HR self-service request submitted.');
    }

    public function resolveHrRequest(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'employee.update');

        $validated = $request->validate([
            'status' => ['required', 'in:approved,rejected,closed'],
            'resolution_notes' => ['nullable', 'string'],
        ]);

        DB::table('hr_service_requests')->where('uuid', $uuid)->update([
            'status' => $validated['status'],
            'resolution_notes' => $validated['resolution_notes'] ?? 'Processed by HR',
            'resolved_by_user_id' => $user->id,
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', "HR request marked as {$validated['status']}.");
    }

    /**
     * ESS Personal & Address Update:
     *  - Name fields (first_name, middle_name, last_name, preferred_name) save IMMEDIATELY without approval.
     *  - Any other changed fields (marital_status, blood_group, personal_email, phone, present/permanent addresses)
     *    require Global HR or Manager approval (when enabled in Site Settings).
     */
    public function updateProfile(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $emp = $this->resolveOwnedEmployment($user);
        abort_if($emp === null, 403, 'No employee profile linked to your account.');

        $validated = $request->validate([
            'first_name' => ['nullable', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'preferred_name' => ['nullable', 'string', 'max:100'],
            'marital_status' => ['nullable', 'string', 'max:30'],
            'blood_group' => ['nullable', 'string', 'max:15'],
            'personal_email' => ['nullable', 'email', 'max:191'],
            'phone' => ['nullable', 'string', 'max:40'],
            'present_country_id' => ['nullable', 'integer', 'exists:countries,id'],
            'present_address' => ['nullable', 'string', 'max:255'],
            'present_city' => ['nullable', 'string', 'max:255'],
            'present_postal_code' => ['nullable', 'string', 'max:30'],
            'permanent_country_id' => ['nullable', 'integer', 'exists:countries,id'],
            'permanent_address' => ['nullable', 'string', 'max:255'],
            'permanent_city' => ['nullable', 'string', 'max:255'],
            'permanent_postal_code' => ['nullable', 'string', 'max:30'],
        ]);

        $personId = (int) $emp->person_id;
        $person = DB::table('persons')->where('id', $personId)->first();
        abort_if($person === null, 404);
        $now = now('UTC');

        // 1. Direct-save Name fields (no approval required)
        $nameUpdates = [];
        $nameChangedLabels = [];

        $incomingFirst = array_key_exists('first_name', $validated) && trim((string) $validated['first_name']) !== ''
            ? trim((string) $validated['first_name'])
            : (string) $person->first_name;
        if ($incomingFirst !== (string) $person->first_name) {
            $nameUpdates['first_name'] = $incomingFirst;
            $nameChangedLabels['First Name'] = "{$person->first_name} → {$incomingFirst}";
        }

        foreach (['middle_name' => 'Middle Name', 'last_name' => 'Last Name', 'preferred_name' => 'Preferred Name'] as $col => $lbl) {
            if (! array_key_exists($col, $validated)) {
                continue;
            }
            $newVal = trim((string) ($validated[$col] ?? ''));
            $oldVal = trim((string) ($person->{$col} ?? ''));
            if ($newVal !== $oldVal) {
                $nameUpdates[$col] = $newVal !== '' ? $newVal : null;
                $nameChangedLabels[$lbl] = ($oldVal !== '' ? $oldVal : '(empty)') . ' → ' . ($newVal !== '' ? $newVal : '(cleared)');
            }
        }

        $nameUpdated = false;
        if ($nameUpdates !== []) {
            $nameUpdates['updated_at'] = $now;
            DB::table('persons')->where('id', $personId)->update($nameUpdates);

            $updatedFirst = (string) ($nameUpdates['first_name'] ?? $person->first_name);
            $updatedMiddle = array_key_exists('middle_name', $nameUpdates) ? (string) ($nameUpdates['middle_name'] ?? '') : (string) ($person->middle_name ?? '');
            $updatedLast = array_key_exists('last_name', $nameUpdates) ? (string) ($nameUpdates['last_name'] ?? '') : (string) ($person->last_name ?? '');
            $newFullName = trim(implode(' ', array_filter([$updatedFirst, $updatedMiddle, $updatedLast])));

            if ($newFullName !== '') {
                DB::table('users')->where('person_id', $personId)->whereNull('deleted_at')->update([
                    'name' => $newFullName,
                    'updated_at' => $now,
                ]);
            }

            $this->essNotifier->notifyChange($user, $emp, 'profile', 'Employee Name Updated via ESS', $nameChangedLabels);
            $nameUpdated = true;
        }

        // 2. Detect actual changes to approval-governed Profile, Contact & Address fields
        $currentContacts = DB::table('person_contact_details')
            ->join('contact_types', 'contact_types.id', '=', 'person_contact_details.contact_type_id')
            ->where('person_contact_details.person_id', $personId)
            ->pluck('person_contact_details.value', 'contact_types.code')
            ->all();

        $currentAddresses = DB::table('person_addresses')
            ->join('address_types', 'address_types.id', '=', 'person_addresses.address_type_id')
            ->where('person_addresses.person_id', $personId)
            ->get([
                'address_types.code as type_code',
                'person_addresses.country_id',
                'person_addresses.address_line_1',
                'person_addresses.address_line_2',
                'person_addresses.postal_code',
            ])
            ->keyBy('type_code');

        $otherPayload = [];
        $otherDisplay = [];

        $curMarital = trim((string) ($person->marital_status ?? ''));
        $newMarital = trim((string) ($validated['marital_status'] ?? ''));
        if (array_key_exists('marital_status', $validated) && $newMarital !== $curMarital) {
            $otherPayload['marital_status'] = $newMarital;
            $otherDisplay['Marital Status'] = ($curMarital !== '' ? $curMarital : '—') . ' → ' . ($newMarital !== '' ? $newMarital : '—');
        }

        $curBlood = trim((string) ($person->blood_group ?? ''));
        $newBlood = trim((string) ($validated['blood_group'] ?? ''));
        if (array_key_exists('blood_group', $validated) && $newBlood !== $curBlood) {
            $otherPayload['blood_group'] = $newBlood;
            $otherDisplay['Blood Group'] = ($curBlood !== '' ? $curBlood : '—') . ' → ' . ($newBlood !== '' ? $newBlood : '—');
        }

        $curEmail = trim((string) ($currentContacts['personal_email'] ?? ''));
        $newEmail = trim((string) ($validated['personal_email'] ?? ''));
        if (array_key_exists('personal_email', $validated) && $newEmail !== '' && strtolower($newEmail) !== strtolower($curEmail)) {
            $otherPayload['personal_email'] = $newEmail;
            $otherDisplay['Personal Email'] = ($curEmail !== '' ? $curEmail : '—') . " → {$newEmail}";
        }

        $curPhone = preg_replace('/^(\d+)\.0+$/', '$1', trim((string) ($currentContacts['mobile'] ?? $currentContacts['mobile_phone'] ?? ''))) ?? '';
        $newPhone = preg_replace('/^(\d+)\.0+$/', '$1', trim((string) ($validated['phone'] ?? ''))) ?? '';
        if (array_key_exists('phone', $validated) && $newPhone !== '' && $newPhone !== $curPhone) {
            $otherPayload['phone'] = $newPhone;
            $otherDisplay['Mobile Phone'] = ($curPhone !== '' ? $curPhone : '—') . " → {$newPhone}";
        }

        foreach (['present' => 'Present Address', 'permanent' => 'Permanent Address'] as $prefix => $label) {
            $existing = $currentAddresses->get($prefix);
            $oldLine1 = trim((string) ($existing->address_line_1 ?? ''));
            $oldCity = trim((string) ($existing->address_line_2 ?? ''));
            $oldPostal = trim((string) ($existing->postal_code ?? ''));
            $oldCountry = (int) ($existing->country_id ?? 0);

            $newLine1 = trim((string) ($validated["{$prefix}_address"] ?? ''));
            $newCity = trim((string) ($validated["{$prefix}_city"] ?? ''));
            $newPostal = trim((string) ($validated["{$prefix}_postal_code"] ?? ''));
            $newCountry = (int) ($validated["{$prefix}_country_id"] ?? $oldCountry);

            if ($newLine1 !== '' && ($newLine1 !== $oldLine1 || $newCity !== $oldCity || $newPostal !== $oldPostal || ($oldCountry > 0 && $newCountry !== $oldCountry))) {
                $otherPayload["{$prefix}_country_id"] = $newCountry;
                $otherPayload["{$prefix}_address"] = $newLine1;
                $otherPayload["{$prefix}_city"] = $newCity;
                $otherPayload["{$prefix}_postal_code"] = $newPostal;

                $oldSummary = trim(implode(', ', array_filter([$oldLine1, $oldCity, $oldPostal]))) ?: '—';
                $newSummary = trim(implode(', ', array_filter([$newLine1, $newCity, $newPostal])));
                $otherDisplay[$label] = "{$oldSummary} → {$newSummary}";
            }
        }

        if ($otherPayload === []) {
            return redirect()->back()->with(
                'success',
                $nameUpdated ? 'Your name has been updated immediately.' : 'No profile changes were detected.'
            );
        }

        if ($this->essChangeRequests->requiresApproval('profile')) {
            $this->essChangeRequests->submitRequest(
                $user,
                $emp,
                'profile',
                'update_profile',
                'Personal Profile, Contact & Address Update',
                $otherPayload,
                $otherDisplay,
            );

            $msg = $nameUpdated
                ? 'Your name was updated immediately. Your other profile/contact/address changes were submitted for Global HR / Manager approval.'
                : 'Your profile/contact/address changes have been submitted for Global HR / Manager approval before taking effect.';

            return redirect()->back()->with('success', $msg);
        }

        $this->essChangeRequests->applyRequestPayload('update_profile', $emp, $otherPayload, $user->id, false);
        $this->essNotifier->notifyChange($user, $emp, 'profile', 'Personal Profile, Contact & Address Updated', $otherDisplay);

        return redirect()->back()->with('success', 'Your personal profile, contacts, and addresses have been updated.');
    }

    public function updateAvatar(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $emp = $this->resolveOwnedEmployment($user);

        $validated = $request->validate([
            'avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        /** @var UploadedFile $file */
        $file = $validated['avatar'];
        $oldPath = (string) (DB::table('system_settings')
            ->where('group', 'user_profile')
            ->where('key', "user_{$user->id}_avatar")
            ->value('value') ?? '');

        if ($oldPath !== '' && Storage::disk('public')->exists($oldPath)) {
            Storage::disk('public')->delete($oldPath);
        }

        $storedPublicPath = $file->store("avatars/{$user->uuid}", 'public');
        @chmod(Storage::disk('public')->path($storedPublicPath), 0664);

        DB::table('system_settings')->updateOrInsert(
            ['group' => 'user_profile', 'key' => "user_{$user->id}_avatar"],
            [
                'value' => $storedPublicPath,
                'value_type' => 'string',
                'is_encrypted' => false,
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]
        );

        if ($emp !== null) {
            $personId = (int) $emp->person_id;
            $oldPersonPhoto = (string) (DB::table('persons')->where('id', $personId)->value('profile_photo_path') ?? '');
            if ($oldPersonPhoto !== '' && Storage::disk('local')->exists($oldPersonPhoto)) {
                Storage::disk('local')->delete($oldPersonPhoto);
            }

            $personUuid = (string) (DB::table('persons')->where('id', $personId)->value('uuid') ?: $user->uuid);
            $ext = $file->getClientOriginalExtension() ?: 'jpg';
            $privatePhotoPath = "private/photos/{$personUuid}_" . Str::random(8) . ".{$ext}";
            $bytes = file_get_contents(Storage::disk('public')->path($storedPublicPath));
            if ($bytes !== false) {
                Storage::disk('local')->put($privatePhotoPath, $bytes);
                DB::table('persons')->where('id', $personId)->update([
                    'profile_photo_path' => $privatePhotoPath,
                    'updated_at' => now('UTC'),
                ]);
            }

            $this->essNotifier->notifyChange($user, $emp, 'profile', 'Employee Profile Photo Updated', [
                'File Name' => $file->getClientOriginalName(),
            ]);
        }

        return redirect()->back()->with('success', 'Profile photo updated immediately across ESS and Admin directory.');
    }

    public function destroyAvatar(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $emp = $this->resolveOwnedEmployment($user);
        $now = now('UTC');

        $oldPublicPath = (string) (DB::table('system_settings')
            ->where('group', 'user_profile')
            ->where('key', "user_{$user->id}_avatar")
            ->value('value') ?? '');

        if ($oldPublicPath !== '' && Storage::disk('public')->exists($oldPublicPath)) {
            Storage::disk('public')->delete($oldPublicPath);
        }

        DB::table('system_settings')
            ->where('group', 'user_profile')
            ->where('key', "user_{$user->id}_avatar")
            ->delete();

        if ($emp !== null) {
            $personId = (int) $emp->person_id;
            $oldPersonPhoto = (string) (DB::table('persons')->where('id', $personId)->value('profile_photo_path') ?? '');
            if ($oldPersonPhoto !== '' && Storage::disk('local')->exists($oldPersonPhoto)) {
                Storage::disk('local')->delete($oldPersonPhoto);
            }

            DB::table('persons')->where('id', $personId)->update([
                'profile_photo_path' => null,
                'updated_at' => $now,
            ]);

            $this->essNotifier->notifyChange($user, $emp, 'profile', 'Employee Profile Photo Removed', [
                'Action' => 'Removed by employee via ESS',
            ]);
        }

        return redirect()->back()->with('success', 'Profile photo removed immediately across ESS and Admin directory.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        if (! Hash::check($validated['current_password'], (string) $user->password)) {
            return redirect()->back()->with('error', 'Current password is incorrect.');
        }

        DB::table('users')->where('id', $user->id)->update([
            'password' => Hash::make($validated['password']),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Your login password has been updated.');
    }

    public function updateBankDetails(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $emp = $this->resolveOwnedEmployment($user);
        abort_if($emp === null, 403, 'No employee profile linked to your account.');

        $validated = $request->validate([
            'account_holder_name' => ['required', 'string', 'max:150'],
            'bank_name' => ['required', 'string', 'max:150'],
            'account_number' => ['required', 'string', 'max:60'],
            'swift_bic' => ['nullable', 'string', 'max:30'],
            'routing_code' => ['nullable', 'string', 'max:40'],
            'branch_address' => ['nullable', 'string', 'max:255'],
        ]);

        $rawAccount = preg_replace('/\s+/', '', trim($validated['account_number'])) ?? trim($validated['account_number']);
        $masked = strlen($rawAccount) > 4
            ? str_repeat('*', max(4, strlen($rawAccount) - 4)) . substr($rawAccount, -4)
            : $rawAccount;

        $payload = [
            'account_holder_name' => trim($validated['account_holder_name']),
            'bank_name' => trim($validated['bank_name']),
            'encrypted_account_number' => Crypt::encryptString($rawAccount),
            'swift_bic' => $validated['swift_bic'] ?? null,
            'routing_code' => $validated['routing_code'] ?? null,
            'branch_address' => $validated['branch_address'] ?? null,
        ];

        $display = [
            'Account Holder' => $payload['account_holder_name'],
            'Bank Name' => $payload['bank_name'],
            'Masked Account' => $masked,
            'SWIFT / BIC' => (string) ($validated['swift_bic'] ?? ''),
            'Routing / Branch' => trim(implode(' | ', array_filter([
                ! empty($validated['routing_code']) ? 'Routing: ' . trim((string) $validated['routing_code']) : null,
                ! empty($validated['branch_address']) ? 'Branch: ' . trim((string) $validated['branch_address']) : null,
            ]))),
        ];

        if ($this->essChangeRequests->requiresApproval('bank')) {
            $this->essChangeRequests->submitRequest(
                $user,
                $emp,
                'bank',
                'add_bank',
                'Add New Primary Payroll Bank Account',
                $payload,
                $display,
            );

            return redirect()->back()->with('success', 'New bank account request submitted for Global HR / Manager approval before taking effect.');
        }

        $this->essChangeRequests->applyRequestPayload('add_bank', $emp, $payload, $user->id, false);
        $this->essNotifier->notifyChange($user, $emp, 'bank', 'New Primary Bank Account Added', $display);

        return redirect()->back()->with('success', 'New primary bank account saved.');
    }

    public function editBankAccount(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $emp = $this->resolveOwnedEmployment($user);
        abort_if($emp === null, 403);

        $account = DB::table('employee_bank_accounts')
            ->where('id', $id)
            ->where('employment_id', (int) $emp->id)
            ->whereNull('deleted_at')
            ->first();
        abort_if($account === null, 404);

        $validated = $request->validate([
            'account_holder_name' => ['required', 'string', 'max:150'],
            'bank_name' => ['required', 'string', 'max:150'],
            'account_number' => ['nullable', 'string', 'max:60'],
            'swift_bic' => ['nullable', 'string', 'max:30'],
            'routing_code' => ['nullable', 'string', 'max:40'],
            'branch_address' => ['nullable', 'string', 'max:255'],
        ]);

        $payload = [
            'bank_account_id' => $id,
            'account_holder_name' => trim($validated['account_holder_name']),
            'bank_name' => trim($validated['bank_name']),
            'swift_bic' => $validated['swift_bic'] ?? null,
            'routing_code' => $validated['routing_code'] ?? null,
            'branch_address' => $validated['branch_address'] ?? null,
        ];

        $masked = (string) $account->masked_account_number;
        if (! empty($validated['account_number'])) {
            $rawAccount = preg_replace('/\s+/', '', trim((string) $validated['account_number'])) ?? trim((string) $validated['account_number']);
            $masked = strlen($rawAccount) > 4
                ? str_repeat('*', max(4, strlen($rawAccount) - 4)) . substr($rawAccount, -4)
                : $rawAccount;
            $payload['encrypted_account_number'] = Crypt::encryptString($rawAccount);
        }

        $display = [
            'Account Holder' => $payload['account_holder_name'],
            'Bank Name' => $payload['bank_name'],
            'Account' => "{$account->masked_account_number} → {$masked}",
            'SWIFT / BIC' => (string) ($validated['swift_bic'] ?? ''),
        ];

        if ($this->essChangeRequests->requiresApproval('bank')) {
            $this->essChangeRequests->submitRequest(
                $user,
                $emp,
                'bank',
                'edit_bank',
                'Update Registered Bank Account Details',
                $payload,
                $display,
            );

            return redirect()->back()->with('success', 'Bank account update request submitted for Global HR / Manager approval.');
        }

        $this->essChangeRequests->applyRequestPayload('edit_bank', $emp, $payload, $user->id, false);
        $this->essNotifier->notifyChange($user, $emp, 'bank', 'Existing Bank Account Details Updated', $display);

        return redirect()->back()->with('success', 'Bank account updated.');
    }

    public function setPrimaryBankAccount(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $emp = $this->resolveOwnedEmployment($user);
        abort_if($emp === null, 403);

        $account = DB::table('employee_bank_accounts')
            ->where('id', $id)
            ->where('employment_id', (int) $emp->id)
            ->whereNull('deleted_at')
            ->first();
        abort_if($account === null, 404);

        $payload = ['bank_account_id' => $id];
        $display = [
            'New Primary Account' => (string) $account->masked_account_number,
            'Account Holder' => (string) $account->account_holder_name,
        ];

        if ($this->essChangeRequests->requiresApproval('bank')) {
            $this->essChangeRequests->submitRequest(
                $user,
                $emp,
                'bank',
                'set_primary_bank',
                'Switch Primary Payroll Bank Account',
                $payload,
                $display,
            );

            return redirect()->back()->with('success', 'Primary bank account switch submitted for Global HR / Manager approval.');
        }

        $this->essChangeRequests->applyRequestPayload('set_primary_bank', $emp, $payload, $user->id, false);
        $this->essNotifier->notifyChange($user, $emp, 'bank', 'Primary Payroll Bank Account Switched', $display);

        return redirect()->back()->with('success', 'Primary payroll bank account updated.');
    }

    public function destroyBankAccount(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $emp = $this->resolveOwnedEmployment($user);
        abort_if($emp === null, 403);

        $account = DB::table('employee_bank_accounts')
            ->where('id', $id)
            ->where('employment_id', (int) $emp->id)
            ->whereNull('deleted_at')
            ->first();
        abort_if($account === null, 404);

        $payload = ['bank_account_id' => $id];
        $display = [
            'Account to Remove' => (string) $account->masked_account_number,
            'Account Holder' => (string) $account->account_holder_name,
        ];

        if ($this->essChangeRequests->requiresApproval('bank')) {
            $this->essChangeRequests->submitRequest(
                $user,
                $emp,
                'bank',
                'delete_bank',
                'Remove / Archive Payroll Bank Account',
                $payload,
                $display,
            );

            return redirect()->back()->with('success', 'Bank account removal request submitted for Global HR / Manager approval.');
        }

        $this->essChangeRequests->applyRequestPayload('delete_bank', $emp, $payload, $user->id, false);
        $this->essNotifier->notifyChange($user, $emp, 'bank', 'Bank Account Removed by Employee', $display);

        return redirect()->back()->with('success', 'Bank account removed from your active payroll accounts.');
    }

    public function uploadDocument(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $emp = $this->resolveOwnedEmployment($user);
        abort_if($emp === null, 403, 'No employee profile linked to your account.');

        $validated = $request->validate([
            'document_type_id' => ['required', 'integer', 'exists:document_types,id'],
            'title' => ['required', 'string', 'max:180'],
            'expiry_date' => ['nullable', 'date'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:10240'],
        ]);

        /** @var Employment $employmentModel */
        $employmentModel = Employment::findOrFail((int) $emp->id);

        /** @var UploadedFile $file */
        $file = $validated['file'];
        $this->documentService->uploadDocument($employmentModel, $file, $validated, $user->id);

        $docTypeName = (string) (DB::table('document_types')->where('id', (int) $validated['document_type_id'])->value('name') ?? 'Document');

        $this->essNotifier->notifyChange($user, $emp, 'profile', 'New Employee Vault Document Uploaded', [
            'Document Type' => $docTypeName,
            'Title' => $validated['title'],
            'Expiry Date' => (string) ($validated['expiry_date'] ?? 'N/A'),
        ]);

        return redirect()->back()->with('success', 'Personal document uploaded securely to your vault.');
    }

    public function downloadDocument(Request $request, string $uuid): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        $emp = $this->resolveOwnedEmployment($user);
        abort_if($emp === null, 403);

        $doc = DB::table('employee_documents')
            ->where('uuid', $uuid)
            ->where('employment_id', (int) $emp->id)
            ->whereNull('deleted_at')
            ->first();
        abort_if($doc === null, 404);

        $version = DB::table('document_versions')
            ->where('employee_document_id', (int) $doc->id)
            ->orderByDesc('version_number')
            ->first();
        abort_if($version === null, 404);

        $disk = (string) ($version->disk ?: 'local');
        $key = (string) $version->storage_key;

        /** @var \Illuminate\Filesystem\FilesystemAdapter $adapter */
        $adapter = Storage::disk($disk);
        abort_unless($adapter->exists($key), 404);

        return $adapter->download(
            $key,
            (string) $version->original_filename,
            ['Content-Type' => (string) ($version->mime_type ?: 'application/octet-stream')]
        );
    }

    public function storeFamilyMember(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $emp = $this->resolveOwnedEmployment($user);
        abort_if($emp === null, 403, 'No employee profile linked to your account.');

        $validated = $request->validate([
            'type' => ['required', 'in:emergency,dependent'],
            'name' => ['required', 'string', 'max:150'],
            'relationship_id' => ['required', 'integer', 'exists:relationships,id'],
            'phone' => ['nullable', 'string', 'max:40'],
            'date_of_birth' => ['nullable', 'date'],
        ]);

        $relName = (string) (DB::table('relationships')->where('id', (int) $validated['relationship_id'])->value('name') ?? 'Family');
        $isEmergency = $validated['type'] === 'emergency';
        $actionType = $isEmergency ? 'add_emergency' : 'add_dependent';
        $summary = $isEmergency ? 'Add Emergency Contact' : 'Add Family Dependent';

        $display = $isEmergency
            ? [
                'Contact Name' => trim($validated['name']),
                'Relationship' => $relName,
                'Phone Number' => trim((string) ($validated['phone'] ?? '')),
            ]
            : [
                'Dependent Name' => trim($validated['name']),
                'Relationship' => $relName,
                'Date of Birth' => (string) ($validated['date_of_birth'] ?? 'N/A'),
            ];

        if ($this->essChangeRequests->requiresApproval('emergency')) {
            $this->essChangeRequests->submitRequest(
                $user,
                $emp,
                'emergency',
                $actionType,
                $summary,
                $validated,
                $display,
            );

            return redirect()->back()->with('success', "{$summary} request submitted for Global HR / Manager approval.");
        }

        $this->essChangeRequests->applyRequestPayload($actionType, $emp, $validated, $user->id, false);
        $this->essNotifier->notifyChange($user, $emp, 'emergency', $summary, $display);

        return redirect()->back()->with('success', 'Family / emergency contact added.');
    }

    public function destroyFamilyMember(Request $request, string $type, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $emp = $this->resolveOwnedEmployment($user);
        abort_if($emp === null, 403);

        abort_unless(in_array($type, ['emergency', 'dependent'], true), 404);
        $personId = (int) $emp->person_id;

        if ($type === 'emergency') {
            $old = DB::table('emergency_contacts')->where('id', $id)->where('person_id', $personId)->first();
            abort_if($old === null, 404);
            $actionType = 'delete_emergency';
            $summary = 'Remove Emergency Contact';
            $display = ['Contact Name' => (string) $old->name, 'Phone' => (string) ($old->phone ?? '')];
        } else {
            $old = DB::table('dependents')->where('id', $id)->where('person_id', $personId)->first();
            abort_if($old === null, 404);
            $actionType = 'delete_dependent';
            $summary = 'Remove Family Dependent';
            $display = ['Dependent Name' => (string) $old->full_name];
        }

        $payload = ['record_id' => $id];

        if ($this->essChangeRequests->requiresApproval('emergency')) {
            $this->essChangeRequests->submitRequest(
                $user,
                $emp,
                'emergency',
                $actionType,
                $summary,
                $payload,
                $display,
            );

            return redirect()->back()->with('success', "{$summary} request submitted for Global HR / Manager approval.");
        }

        $this->essChangeRequests->applyRequestPayload($actionType, $emp, $payload, $user->id, false);
        $this->essNotifier->notifyChange($user, $emp, 'emergency', $summary, $display);

        return redirect()->back()->with('success', 'Record removed.');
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

    private function userHasPermission(User $user, string $permissionCode): bool
    {
        return DB::table('user_roles')
            ->join('role_permissions', 'role_permissions.role_id', '=', 'user_roles.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('user_roles.user_id', $user->id)
            ->where('permissions.code', $permissionCode)
            ->exists();
    }
}
