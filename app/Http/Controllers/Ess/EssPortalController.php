<?php

declare(strict_types=1);

namespace App\Http\Controllers\Ess;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class EssPortalController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $allowedEntityIds = $this->scopeService->allowedLegalEntityIds($user);

        // Resolve linked person/employment or fallback to first accessible employment for admin preview
        $myEmployment = $user->person_id !== null
            ? DB::table('employments')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
                ->where('employments.person_id', $user->person_id)
                ->select(['employments.*', 'persons.first_name', 'persons.last_name', 'legal_entities.code as legal_entity_code', 'legal_entities.legal_name'])
                ->first()
            : DB::table('employments')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->select(['employments.*', 'persons.first_name', 'persons.last_name', 'legal_entities.code as legal_entity_code', 'legal_entities.legal_name'])
                ->first();

        $empId = $myEmployment !== null ? (int) $myEmployment->id : 0;

        $announcements = DB::table('company_announcements')
            ->leftJoin('legal_entities', 'legal_entities.id', '=', 'company_announcements.legal_entity_id')
            ->select(['company_announcements.*', 'legal_entities.code as legal_entity_code'])
            ->orderByDesc('company_announcements.published_at')
            ->limit(15)
            ->get();

        $hrRequests = DB::table('hr_service_requests')
            ->join('employments', 'employments.id', '=', 'hr_service_requests.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->select(['hr_service_requests.*', 'employments.employee_number', 'persons.first_name', 'persons.last_name'])
            ->orderByDesc('hr_service_requests.id')
            ->limit(25)
            ->get();

        $myPayslips = $empId > 0
            ? DB::table('payslips')
                ->join('payroll_items', 'payroll_items.id', '=', 'payslips.payroll_item_id')
                ->join('currencies', 'currencies.id', '=', 'payroll_items.currency_id')
                ->where('payslips.employment_id', $empId)
                ->select(['payslips.uuid', 'payslips.payslip_number', 'payroll_items.net_pay_amount', 'currencies.code as currency_code'])
                ->orderByDesc('payslips.id')
                ->get()
            : collect();

        $myDocuments = $empId > 0
            ? DB::table('employee_documents')
                ->join('document_types', 'document_types.id', '=', 'employee_documents.document_type_id')
                ->where('employee_documents.employment_id', $empId)
                ->select(['employee_documents.uuid', 'employee_documents.title', 'employee_documents.expiry_date', 'document_types.name as type_name'])
                ->get()
            : collect();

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
                ->limit(10)
                ->get()
            : collect();

        return Inertia::render('Ess/Index', [
            'myEmployment' => $myEmployment,
            'legalEntities' => DB::table('legal_entities')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('id', $allowedEntityIds))
                ->select(['id', 'code', 'legal_name'])
                ->get(),
            'employments' => DB::table('employments')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->whereNull('employments.deleted_at')
                ->select(['employments.id', 'employments.employee_number', 'persons.first_name', 'persons.last_name'])
                ->get(),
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
        $validated = $request->validate([
            'employment_id' => ['required', 'integer', 'exists:employments,id'],
            'category' => ['required', 'string', 'max:80'],
            'subject' => ['required', 'string', 'max:200'],
            'details' => ['required', 'string'],
        ]);

        DB::table('hr_service_requests')->insert([
            'uuid' => (string) Str::uuid(),
            'employment_id' => (int) $validated['employment_id'],
            'category' => $validated['category'],
            'subject' => $validated['subject'],
            'details' => $validated['details'],
            'status' => 'open',
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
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
        $validated = $request->validate([
            'employment_id' => ['required', 'integer', 'exists:employments,id'],
            'preferred_name' => ['nullable', 'string', 'max:100'],
            'marital_status' => ['nullable', 'string', 'max:30'],
            'phone' => ['nullable', 'string', 'max:40'],
        ]);

        $emp = DB::table('employments')->where('id', (int) $validated['employment_id'])->first();
        abort_if($emp === null, 404);
        $this->scopeService->authorizeLegalEntity($user, (int) $emp->legal_entity_id, 'ess_profile_update');

        DB::table('persons')->where('id', (int) $emp->person_id)->update([
            'preferred_name' => $validated['preferred_name'] ?? null,
            'marital_status' => $validated['marital_status'] ?? null,
            'updated_at' => now('UTC'),
        ]);

        if (! empty($validated['phone'])) {
            $typeId = (int) (DB::table('contact_types')->where('code', 'mobile_phone')->value('id') ?? 1);
            DB::table('person_contact_details')->updateOrInsert(
                ['person_id' => (int) $emp->person_id, 'contact_type_id' => $typeId],
                ['value' => $validated['phone'], 'is_primary' => true, 'is_verified' => true, 'updated_at' => now('UTC'), 'created_at' => now('UTC')]
            );
        }

        return redirect()->back()->with('success', 'Self-service profile details updated.');
    }
}