<?php

declare(strict_types=1);

namespace App\Http\Controllers\Administration;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\EmployeeCore\Services\DemoEmployeeSandboxService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class DemoEmployeeSandboxController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly DemoEmployeeSandboxService $sandboxService,
    ) {}

    public function updatePolicy(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizeSettingsManage($user);

        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'emp_prefix' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9]+$/'],
            'email_domain' => ['required', 'string', 'max:120', 'regex:/^[A-Za-z0-9.-]+\.[A-Za-z]{2,}$/'],
            'default_name' => ['required', 'string', 'max:100'],
            'default_role' => ['required', 'in:employee,department_manager'],
            'default_signin_mode' => ['required', 'in:password_sso,password_only,sso_only'],
            'default_create_login' => ['required', 'boolean'],
            'seed_sample_data' => ['required', 'boolean'],
            'default_legal_entity_id' => ['nullable', 'integer'],
            'default_branch_id' => ['nullable', 'integer'],
            'default_department_id' => ['nullable', 'integer'],
            'default_job_position_id' => ['nullable', 'integer'],
            'default_employment_type_id' => ['nullable', 'integer'],
        ]);

        $this->sandboxService->updatePolicy($user, $validated);

        return redirect()->back()->with('success', 'Demo Sandbox policy and defaults saved.');
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizeSettingsManage($user);

        $validated = $request->validate([
            'full_name' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:191'],
            'password' => ['nullable', 'string', 'min:6', 'max:128'],
            'role_code' => ['required', 'in:employee,department_manager'],
            'signin_mode' => ['required', 'in:password_sso,password_only,sso_only'],
            'create_login' => ['required', 'boolean'],
            'seed_sample_data' => ['required', 'boolean'],
            'legal_entity_id' => ['required', 'integer'],
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'job_position_id' => ['nullable', 'integer'],
            'employment_type_id' => ['nullable', 'integer'],
        ]);

        try {
            $entry = $this->sandboxService->createDemoEmployee($user, $validated);
        } catch (Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with(
            'success',
            "Demo employee {$entry['full_name']} ({$entry['demo_ref']}) created successfully."
        );
    }

    public function destroy(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizeSettingsManage($user);

        try {
            $res = $this->sandboxService->destroyByUuid($user, $uuid);
        } catch (Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with(
            'success',
            "Demo employee {$res['demo_ref']} permanently destroyed ({$res['rows_deleted']} row(s), {$res['files_deleted']} file(s) removed)."
        );
    }

    public function destroyAll(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizeSettingsManage($user);

        try {
            $res = $this->sandboxService->destroyAll($user);
        } catch (Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        if ($res['demos_removed'] === 0) {
            return redirect()->back()->with('success', 'Demo Sandbox is already empty.');
        }

        return redirect()->back()->with(
            'success',
            "Destroyed {$res['demos_removed']} demo employee(s) ({$res['rows_deleted']} row(s), {$res['files_deleted']} file(s) removed)."
        );
    }
}
