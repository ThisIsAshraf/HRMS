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
}
