<?php

declare(strict_types=1);

namespace App\Http\Controllers\Banking;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Banking\Models\EmployeeBankAccount;
use App\Domains\Banking\Services\BankingManagementService;
use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class BankingController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly BankingManagementService $bankingService,
    ) {}

    public function store(Request $request, string $employmentUuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $employmentUuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'banking.manage', $employment->legal_entity_id);

        $validated = $request->validate([
            'bank_id' => ['required', 'integer', 'exists:banks,id'],
            'bank_branch_id' => ['nullable', 'integer', 'exists:bank_branches,id'],
            'bank_account_type_id' => ['required', 'integer', 'exists:bank_account_types,id'],
            'currency_id' => ['required', 'integer', 'exists:currencies,id'],
            'account_holder_name' => ['required', 'string', 'max:200'],
            'account_number' => ['required', 'string', 'max:60'],
            'iban' => ['nullable', 'string', 'max:60'],
            'swift_bic' => ['nullable', 'string', 'max:20'],
            'country_routing_details' => ['nullable', 'array'],
            'is_primary' => ['boolean'],
        ]);

        try {
            $this->bankingService->addBankAccount($employment, $validated, $user->id, false);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                'country_routing_details' => $e->getMessage(),
            ]);
        }

        return redirect()->back()->with('success', 'Bank account encrypted and saved (pending verification).');
    }

    public function verify(Request $request, string $accountUuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $account = EmployeeBankAccount::with('employment')->where('uuid', $accountUuid)->firstOrFail();

        /** @var Employment $employment */
        $employment = $account->employment;
        $this->scopeService->authorizePermission($user, 'banking.manage', $employment->legal_entity_id);

        $validated = $request->validate([
            'status' => ['required', 'in:verified,rejected'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);

        $this->bankingService->verifyBankAccount($account, $validated['status'], $user->id, $validated['remarks'] ?? null);

        return redirect()->back()->with('success', "Bank account {$validated['status']}.");
    }

    public function update(Request $request, string $accountUuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $account = EmployeeBankAccount::with('employment')->where('uuid', $accountUuid)->firstOrFail();
        /** @var Employment $employment */
        $employment = $account->employment;
        $this->scopeService->authorizePermission($user, 'banking.manage', $employment->legal_entity_id);

        $validated = $request->validate([
            'account_holder_name' => ['required', 'string', 'max:200'],
            'account_number' => ['required', 'string', 'max:120'],
            'iban' => ['nullable', 'string', 'max:60'],
            'swift_bic' => ['nullable', 'string', 'max:20'],
            'routing_number' => ['nullable', 'string', 'max:40'],
            'is_primary' => ['nullable', 'boolean'],
        ]);

        $rawAcct = trim($validated['account_number']);
        if (preg_match('/^s:\d+:"(.*)";$/s', $rawAcct, $m)) {
            $rawAcct = $m[1];
        }
        if (preg_match('/^\+?(\d+)\.0+$/', $rawAcct, $m)) {
            $rawAcct = (str_starts_with($rawAcct, '+') ? '+' : '') . $m[1];
        }

        $oldMasked = $account->account_number_masked;
        $digits = preg_replace('/\D/', '', $rawAcct) ?? $rawAcct;
        $last4 = substr($digits, -4);
        $newMasked = $last4 !== '' ? '••••' . $last4 : $rawAcct;

        $routing = is_array($account->country_routing_details) ? $account->country_routing_details : [];
        if (! empty($validated['routing_number'])) {
            $routing['routing_number'] = trim($validated['routing_number']);
        }

        $account->forceFill([
            'account_holder_name' => trim($validated['account_holder_name']),
            'account_number_encrypted' => encrypt($rawAcct),
            'account_number_masked' => $newMasked,
            'iban' => ! empty($validated['iban']) ? trim($validated['iban']) : null,
            'swift_bic' => ! empty($validated['swift_bic']) ? strtoupper(trim($validated['swift_bic'])) : null,
            'country_routing_details' => $routing !== [] ? $routing : null,
            'is_primary' => array_key_exists('is_primary', $validated) ? (bool) $validated['is_primary'] : (bool) $account->is_primary,
        ])->save();

        \Illuminate\Support\Facades\DB::table('bank_account_change_history')->insert([
            'employee_bank_account_id' => $account->id,
            'action' => 'updated',
            'old_masked_number' => $oldMasked,
            'new_masked_number' => $newMasked,
            'changed_by_user_id' => $user->id,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Bank account updated.');
    }
}
