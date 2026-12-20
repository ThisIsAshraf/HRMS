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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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
            ->when(! $canManageHr, fn($q) => $q->where('hr_service_requests.employment_id', $empId))
            ->when($canManageHr && $allowedEntityIds !== null, fn($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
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
            'countries' => DB::table('countries')->select(['id', 'iso2', 'name'])->orderBy('name')->get(),
            'documentTypes' => DB::table('document_types')->select(['id', 'code', 'name'])->orderBy('name')->get(),
            'relationships' => DB::table('relationships')->select(['id', 'code', 'name'])->orderBy('id')->get(),
            'legalEntities' => $canPublishAnnouncements
                ? DB::table('legal_entities')
                ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('id', $allowedEntityIds))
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

    public function updateProfile(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $emp = $this->resolveOwnedEmployment($user);
        abort_if($emp === null, 403, 'No employee profile linked to your account.');

        $validated = $request->validate([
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
        $entityCountryId = (int) (DB::table('legal_entities')->where('id', (int) $emp->legal_entity_id)->value('country_id') ?? 1);
        $now = now('UTC');

        if ($this->essChangeRequests->requiresApproval('profile')) {
            $this->essChangeRequests->submitRequest(
                $user,
                $emp,
                'profile',
                'update_profile',
                'Personal Profile, Contact & Address Update',
                $validated,
                [
                    'Personal Email' => (string) ($validated['personal_email'] ?? ''),
                    'Mobile Phone' => preg_replace('/^(\d+)\.0+$/', '$1', trim((string) ($validated['phone'] ?? ''))) ?? '',
                    'Present Address' => trim(((string) ($validated['present_address'] ?? '')) . ' ' . ((string) ($validated['present_city'] ?? ''))),
                    'Permanent Address' => trim(((string) ($validated['permanent_address'] ?? '')) . ' ' . ((string) ($validated['permanent_city'] ?? ''))),
                ],
            );

            return redirect()->back()->with('success', 'Your profile update has been submitted for Manager/Admin approval before taking effect.');
        }

        DB::table('persons')->where('id', $personId)->update([
            'preferred_name' => $validated['preferred_name'] ?: null,
            'marital_status' => $validated['marital_status'] ?: null,
            'blood_group' => $validated['blood_group'] ?: null,
            'updated_at' => $now,
        ]);

        if (! empty($validated['personal_email'])) {
            $emailTypeId = (int) (DB::table('contact_types')->where('code', 'personal_email')->value('id')
                ?? DB::table('contact_types')->insertGetId(['code' => 'personal_email', 'name' => 'Personal Email', 'created_at' => $now, 'updated_at' => $now]));
            DB::table('person_contact_details')->updateOrInsert(
                ['person_id' => $personId, 'contact_type_id' => $emailTypeId],
                ['value' => trim($validated['personal_email']), 'is_primary' => true, 'is_verified' => false, 'updated_at' => $now, 'created_at' => $now]
            );
        }

        if (! empty($validated['phone'])) {
            $mobileTypeId = (int) (DB::table('contact_types')->whereIn('code', ['mobile', 'mobile_phone'])->value('id')
                ?? DB::table('contact_types')->insertGetId(['code' => 'mobile', 'name' => 'Mobile Phone', 'created_at' => $now, 'updated_at' => $now]));
            DB::table('person_contact_details')->updateOrInsert(
                ['person_id' => $personId, 'contact_type_id' => $mobileTypeId],
                ['value' => trim($validated['phone']), 'is_primary' => true, 'is_verified' => false, 'updated_at' => $now, 'created_at' => $now]
            );
        }

        foreach (
            [
                'present' => [
                    'name' => 'Present Address',
                    'country_id' => $validated['present_country_id'] ?? $entityCountryId,
                    'line1' => $validated['present_address'] ?? '',
                    'line2' => $validated['present_city'] ?? null,
                    'postal' => $validated['present_postal_code'] ?? null,
                    'is_primary' => false,
                ],
                'permanent' => [
                    'name' => 'Permanent Address',
                    'country_id' => $validated['permanent_country_id'] ?? $entityCountryId,
                    'line1' => $validated['permanent_address'] ?? '',
                    'line2' => $validated['permanent_city'] ?? null,
                    'postal' => $validated['permanent_postal_code'] ?? null,
                    'is_primary' => true,
                ],
            ] as $code => $addr
        ) {
            if (trim((string) $addr['line1']) === '') {
                continue;
            }
            $typeId = (int) (DB::table('address_types')->where('code', $code)->value('id')
                ?? DB::table('address_types')->insertGetId(['code' => $code, 'name' => $addr['name'], 'created_at' => $now, 'updated_at' => $now]));

            DB::table('person_addresses')->updateOrInsert(
                ['person_id' => $personId, 'address_type_id' => $typeId],
                [
                    'country_id' => (int) ($addr['country_id'] ?: $entityCountryId),
                    'address_line_1' => trim((string) $addr['line1']),
                    'address_line_2' => $addr['line2'] ?: null,
                    'postal_code' => $addr['postal'] ?: null,
                    'is_primary' => $addr['is_primary'],
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
        }

        $this->essNotifier->notifyChange($user, $emp, 'profile', 'Personal Profile, Contact & Address Updated', [
            'Preferred Name' => (string) ($validated['preferred_name'] ?? ''),
            'Marital Status' => (string) ($validated['marital_status'] ?? ''),
            'Blood Group' => (string) ($validated['blood_group'] ?? ''),
            'Personal Email' => (string) ($validated['personal_email'] ?? ''),
            'Mobile Phone' => preg_replace('/^(\d+)\.0+$/', '$1', trim((string) ($validated['phone'] ?? ''))) ?? '',
            'Present Address' => trim(((string) ($validated['present_address'] ?? '')) . ' ' . ((string) ($validated['present_city'] ?? ''))),
            'Permanent Address' => trim(((string) ($validated['permanent_address'] ?? '')) . ' ' . ((string) ($validated['permanent_city'] ?? ''))),
        ]);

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

        return redirect()->back()->with('success', 'Profile photo updated across ESS and Admin directory.');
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

        $entity = DB::table('legal_entities')->where('id', (int) $emp->legal_entity_id)->first();
        $countryId = (int) ($entity->country_id ?? 1);
        $currencyId = (int) ($entity->base_currency_id ?? 1);
        $now = now('UTC');

        $bankName = trim($validated['bank_name']);
        $bankId = (int) (DB::table('banks')->where('name', $bankName)->value('id')
            ?? DB::table('banks')->insertGetId([
                'country_id' => $countryId,
                'code' => strtoupper(Str::slug($bankName, '_')),
                'name' => $bankName,
                'swift_bic' => ! empty($validated['swift_bic']) ? strtoupper(trim($validated['swift_bic'])) : null,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]));

        $rawAccount = preg_replace('/\s+/', '', trim($validated['account_number'])) ?? trim($validated['account_number']);
        $masked = strlen($rawAccount) > 4
            ? str_repeat('*', max(4, strlen($rawAccount) - 4)) . substr($rawAccount, -4)
            : $rawAccount;

        $bankTypeId = (int) (DB::table('bank_account_types')->value('id') ?? 1);

        $routingParts = array_filter([
            ! empty($validated['routing_code']) ? 'Routing: ' . trim($validated['routing_code']) : null,
            ! empty($validated['branch_address']) ? 'Branch: ' . trim($validated['branch_address']) : null,
        ]);

        DB::table('employee_bank_accounts')
            ->where('employment_id', (int) $emp->id)
            ->whereNull('deleted_at')
            ->update(['is_primary' => false, 'updated_at' => $now]);

        $newId = DB::table('employee_bank_accounts')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'employment_id' => (int) $emp->id,
            'bank_id' => $bankId,
            'bank_account_type_id' => $bankTypeId,
            'currency_id' => $currencyId,
            'account_holder_name' => trim($validated['account_holder_name']),
            'encrypted_account_number' => encrypt($rawAccount),
            'account_number_hash' => hash('sha256', $rawAccount),
            'masked_account_number' => $masked,
            'swift_bic' => ! empty($validated['swift_bic']) ? strtoupper(trim($validated['swift_bic'])) : null,
            'country_routing_details' => $routingParts !== [] ? json_encode(['info' => implode(' | ', $routingParts)]) : null,
            'is_primary' => true,
            'verification_status' => 'pending',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('bank_account_change_history')->insert([
            'employee_bank_account_id' => $newId,
            'changed_by_user_id' => $user->id,
            'change_type' => 'created',
            'previous_masked_account' => null,
            'new_masked_account' => $masked,
            'reason' => "Added primary account ({$bankName}) via ESS",
            'changed_at' => $now,
        ]);

        $this->essNotifier->notifyChange($user, $emp, 'bank', 'New Primary Bank Account Added', [
            'Account Holder' => trim($validated['account_holder_name']),
            'Bank Name' => $bankName,
            'Masked Account' => $masked,
            'SWIFT / BIC' => (string) ($validated['swift_bic'] ?? ''),
            'Routing / Branch' => implode(' | ', $routingParts),
            'Verification Status' => 'Pending HR/Payroll Approval',
        ]);

        return redirect()->back()->with('success', 'New primary bank account saved and queued for Payroll/HR verification.');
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

        $entity = DB::table('legal_entities')->where('id', (int) $emp->legal_entity_id)->first();
        $countryId = (int) ($entity->country_id ?? 1);
        $now = now('UTC');

        $bankName = trim($validated['bank_name']);
        $bankId = (int) (DB::table('banks')->where('name', $bankName)->value('id')
            ?? DB::table('banks')->insertGetId([
                'country_id' => $countryId,
                'code' => strtoupper(Str::slug($bankName, '_')),
                'name' => $bankName,
                'swift_bic' => ! empty($validated['swift_bic']) ? strtoupper(trim($validated['swift_bic'])) : null,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]));

        $routingParts = array_filter([
            ! empty($validated['routing_code']) ? 'Routing: ' . trim($validated['routing_code']) : null,
            ! empty($validated['branch_address']) ? 'Branch: ' . trim($validated['branch_address']) : null,
        ]);

        $updates = [
            'bank_id' => $bankId,
            'account_holder_name' => trim($validated['account_holder_name']),
            'swift_bic' => ! empty($validated['swift_bic']) ? strtoupper(trim($validated['swift_bic'])) : null,
            'country_routing_details' => $routingParts !== [] ? json_encode(['info' => implode(' | ', $routingParts)]) : null,
            'verification_status' => 'pending',
            'updated_at' => $now,
        ];

        $previousMasked = (string) $account->masked_account_number;
        $masked = $previousMasked;

        if (! empty($validated['account_number'])) {
            $rawAccount = preg_replace('/\s+/', '', trim($validated['account_number'])) ?? trim($validated['account_number']);
            $masked = strlen($rawAccount) > 4
                ? str_repeat('*', max(4, strlen($rawAccount) - 4)) . substr($rawAccount, -4)
                : $rawAccount;
            $updates['encrypted_account_number'] = encrypt($rawAccount);
            $updates['account_number_hash'] = hash('sha256', $rawAccount);
            $updates['masked_account_number'] = $masked;
        }

        DB::table('employee_bank_accounts')->where('id', $id)->update($updates);

        DB::table('bank_account_change_history')->insert([
            'employee_bank_account_id' => $id,
            'changed_by_user_id' => $user->id,
            'change_type' => 'updated',
            'previous_masked_account' => $previousMasked,
            'new_masked_account' => $masked,
            'reason' => "Updated bank details ({$bankName}) via ESS",
            'changed_at' => $now,
        ]);

        $this->essNotifier->notifyChange($user, $emp, 'bank', 'Existing Bank Account Details Updated', [
            'Account Holder' => trim($validated['account_holder_name']),
            'Bank Name' => $bankName,
            'Previous Masked Account' => $previousMasked,
            'New Masked Account' => $masked,
            'SWIFT / BIC' => (string) ($validated['swift_bic'] ?? ''),
            'Routing / Branch' => implode(' | ', $routingParts),
            'Verification Status' => 'Re-queued for HR/Payroll Approval',
        ]);

        return redirect()->back()->with('success', 'Bank account updated and re-queued for Payroll verification.');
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

        $now = now('UTC');
        DB::table('employee_bank_accounts')
            ->where('employment_id', (int) $emp->id)
            ->whereNull('deleted_at')
            ->update(['is_primary' => false, 'updated_at' => $now]);

        DB::table('employee_bank_accounts')
            ->where('id', $id)
            ->update(['is_primary' => true, 'updated_at' => $now]);

        DB::table('bank_account_change_history')->insert([
            'employee_bank_account_id' => $id,
            'changed_by_user_id' => $user->id,
            'change_type' => 'activated',
            'previous_masked_account' => null,
            'new_masked_account' => (string) $account->masked_account_number,
            'reason' => 'Set as primary payroll bank account via ESS',
            'changed_at' => $now,
        ]);

        $this->essNotifier->notifyChange($user, $emp, 'bank', 'Primary Payroll Bank Account Switched', [
            'New Primary Masked Account' => (string) $account->masked_account_number,
            'Account Holder' => (string) $account->account_holder_name,
        ]);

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

        $now = now('UTC');

        // Industry-standard soft-archive: removes from employee's active list while preserving historical payroll audit FK integrity
        DB::table('employee_bank_accounts')->where('id', $id)->update([
            'is_primary' => false,
            'is_active' => false,
            'deleted_at' => $now,
            'updated_at' => $now,
        ]);

        $hasPrimary = DB::table('employee_bank_accounts')
            ->where('employment_id', (int) $emp->id)
            ->whereNull('deleted_at')
            ->where('is_primary', true)
            ->exists();

        if (! $hasPrimary) {
            $nextId = DB::table('employee_bank_accounts')
                ->where('employment_id', (int) $emp->id)
                ->whereNull('deleted_at')
                ->orderByDesc('id')
                ->value('id');
            if ($nextId !== null) {
                DB::table('employee_bank_accounts')->where('id', (int) $nextId)->update(['is_primary' => true, 'updated_at' => $now]);
            }
        }

        DB::table('bank_account_change_history')->insert([
            'employee_bank_account_id' => $id,
            'changed_by_user_id' => $user->id,
            'change_type' => 'deactivated',
            'previous_masked_account' => (string) $account->masked_account_number,
            'new_masked_account' => null,
            'reason' => 'Archived / removed by employee via ESS',
            'changed_at' => $now,
        ]);

        $this->essNotifier->notifyChange($user, $emp, 'bank', 'Bank Account Removed / Archived by Employee', [
            'Removed Masked Account' => (string) $account->masked_account_number,
            'Account Holder' => (string) $account->account_holder_name,
        ]);

        return redirect()->back()->with('success', 'Old bank account removed from your active payroll accounts.');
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
        $now = now('UTC');

        if ($validated['type'] === 'emergency') {
            DB::table('emergency_contacts')->insert([
                'person_id' => (int) $emp->person_id,
                'name' => trim($validated['name']),
                'relationship_id' => (int) $validated['relationship_id'],
                'phone' => trim((string) ($validated['phone'] ?? '')),
                'is_primary' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->essNotifier->notifyChange($user, $emp, 'emergency', 'Emergency Contact Added / Updated', [
                'Contact Name' => trim($validated['name']),
                'Relationship' => $relName,
                'Phone Number' => trim((string) ($validated['phone'] ?? '')),
            ]);
        } else {
            DB::table('dependents')->insert([
                'person_id' => (int) $emp->person_id,
                'full_name' => trim($validated['name']),
                'relationship_id' => (int) $validated['relationship_id'],
                'date_of_birth' => $validated['date_of_birth'] ?: null,
                'is_insurance_beneficiary' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->essNotifier->notifyChange($user, $emp, 'emergency', 'Family Dependent Added', [
                'Dependent Name' => trim($validated['name']),
                'Relationship' => $relName,
                'Date of Birth' => (string) ($validated['date_of_birth'] ?? 'N/A'),
            ]);
        }

        return redirect()->back()->with('success', 'Family / emergency contact added.');
    }

    public function destroyFamilyMember(Request $request, string $type, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $emp = $this->resolveOwnedEmployment($user);
        abort_if($emp === null, 403);

        $personId = (int) $emp->person_id;
        if ($type === 'emergency') {
            $old = DB::table('emergency_contacts')->where('id', $id)->where('person_id', $personId)->first();
            DB::table('emergency_contacts')->where('id', $id)->where('person_id', $personId)->delete();
            if ($old !== null) {
                $this->essNotifier->notifyChange($user, $emp, 'emergency', 'Emergency Contact Removed', [
                    'Removed Contact' => (string) $old->name,
                    'Phone' => (string) ($old->phone ?? ''),
                ]);
            }
        } elseif ($type === 'dependent') {
            $old = DB::table('dependents')->where('id', $id)->where('person_id', $personId)->first();
            DB::table('dependents')->where('id', $id)->where('person_id', $personId)->delete();
            if ($old !== null) {
                $this->essNotifier->notifyChange($user, $emp, 'emergency', 'Family Dependent Removed', [
                    'Removed Dependent' => (string) $old->full_name,
                ]);
            }
        } else {
            abort(404);
        }

        return redirect()->back()->with('success', 'Record removed.');
    }

    public function approveChangeRequest(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $reqRow = DB::table('ess_change_requests')->where('uuid', $uuid)->where('status', 'pending')->first();
        abort_if($reqRow === null, 404, 'Pending change request not found.');

        $isAdmin = $this->scopeService->hasGlobalScope($user) || $this->userHasPermission($user, 'employee.update');
        $isAssignedManager = (int) ($reqRow->manager_user_id ?? 0) === $user->id;
        abort_unless($isAdmin || $isAssignedManager, 403, 'You are not authorized to approve this change request.');

        $emp = DB::table('employments')->where('id', (int) $reqRow->employment_id)->first();
        abort_if($emp === null, 404);
        $personId = (int) $emp->person_id;
        $entityCountryId = (int) (DB::table('legal_entities')->where('id', (int) $emp->legal_entity_id)->value('country_id') ?? 1);
        $payload = json_decode((string) $reqRow->payload_json, true) ?? [];
        $now = now('UTC');

        if ($reqRow->action_type === 'update_profile') {
            DB::table('persons')->where('id', $personId)->update([
                'preferred_name' => $payload['preferred_name'] ?? null,
                'marital_status' => $payload['marital_status'] ?? null,
                'blood_group' => $payload['blood_group'] ?? null,
                'updated_at' => $now,
            ]);
            if (! empty($payload['personal_email'])) {
                $emailTypeId = (int) (DB::table('contact_types')->where('code', 'personal_email')->value('id')
                    ?? DB::table('contact_types')->insertGetId(['code' => 'personal_email', 'name' => 'Personal Email', 'created_at' => $now, 'updated_at' => $now]));
                DB::table('person_contact_details')->updateOrInsert(
                    ['person_id' => $personId, 'contact_type_id' => $emailTypeId],
                    ['value' => trim((string) $payload['personal_email']), 'is_primary' => true, 'is_verified' => true, 'updated_at' => $now, 'created_at' => $now]
                );
            }
            if (! empty($payload['phone'])) {
                $mobileTypeId = (int) (DB::table('contact_types')->whereIn('code', ['mobile', 'mobile_phone'])->value('id')
                    ?? DB::table('contact_types')->insertGetId(['code' => 'mobile', 'name' => 'Mobile Phone', 'created_at' => $now, 'updated_at' => $now]));
                DB::table('person_contact_details')->updateOrInsert(
                    ['person_id' => $personId, 'contact_type_id' => $mobileTypeId],
                    ['value' => trim((string) $payload['phone']), 'is_primary' => true, 'is_verified' => true, 'updated_at' => $now, 'created_at' => $now]
                );
            }
        }

        DB::table('ess_change_requests')->where('id', (int) $reqRow->id)->update([
            'status' => 'approved',
            'reviewed_by_user_id' => $user->id,
            'reviewed_at' => $now,
            'updated_at' => $now,
        ]);

        return redirect()->back()->with('success', 'ESS change request approved and applied.');
    }

    public function rejectChangeRequest(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $reqRow = DB::table('ess_change_requests')->where('uuid', $uuid)->where('status', 'pending')->first();
        abort_if($reqRow === null, 404, 'Pending change request not found.');

        $isAdmin = $this->scopeService->hasGlobalScope($user) || $this->userHasPermission($user, 'employee.update');
        $isAssignedManager = (int) ($reqRow->manager_user_id ?? 0) === $user->id;
        abort_unless($isAdmin || $isAssignedManager, 403, 'You are not authorized to reject this change request.');

        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        DB::table('ess_change_requests')->where('id', (int) $reqRow->id)->update([
            'status' => 'rejected',
            'reviewed_by_user_id' => $user->id,
            'reviewed_at' => now('UTC'),
            'rejection_reason' => $validated['reason'] ?? 'Rejected by Manager/Admin',
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'ESS change request rejected. No changes were applied.');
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
