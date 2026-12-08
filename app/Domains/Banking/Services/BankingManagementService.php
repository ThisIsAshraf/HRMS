<?php

declare(strict_types=1);

namespace App\Domains\Banking\Services;

use App\Domains\Banking\Models\Bank;
use App\Domains\Banking\Models\EmployeeBankAccount;
use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\Identity\Models\PersonIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class BankingManagementService
{
    /**
     * Validate country-specific routing identifiers and store an encrypted employee bank account.
     *
     * @param  array<string, mixed>  $data
     */
    public function addBankAccount(Employment $employment, array $data, int $actorUserId, bool $autoVerify = false): EmployeeBankAccount
    {
        return DB::transaction(function () use ($employment, $data, $actorUserId, $autoVerify): EmployeeBankAccount {
            /** @var Bank $bank */
            $bank = Bank::findOrFail((int) $data['bank_id']);
            $countryIso2 = (string) DB::table('countries')->where('id', $bank->country_id)->value('iso2');

            /** @var array<string, mixed> $routing */
            $routing = is_array($data['country_routing_details'] ?? null) ? $data['country_routing_details'] : [];
            $this->validateCountryRoutingRules($countryIso2, $data, $routing);

            $rawAccountNumber = (string) $data['account_number'];
            $maskedAccount = PersonIdentifier::makeMaskedValue($rawAccountNumber);
            $accountHash = PersonIdentifier::makeBlindIndex($rawAccountNumber);

            $isPrimary = (bool) ($data['is_primary'] ?? true);
            if ($isPrimary) {
                EmployeeBankAccount::where('employment_id', $employment->id)
                    ->where('is_primary', true)
                    ->update(['is_primary' => false]);
            }

            $account = EmployeeBankAccount::create([
                'employment_id' => $employment->id,
                'bank_id' => $bank->id,
                'bank_branch_id' => $data['bank_branch_id'] ?? null,
                'bank_account_type_id' => (int) $data['bank_account_type_id'],
                'currency_id' => (int) $data['currency_id'],
                'account_holder_name' => (string) $data['account_holder_name'],
                'encrypted_account_number' => $rawAccountNumber,
                'account_number_hash' => $accountHash,
                'masked_account_number' => $maskedAccount,
                'encrypted_iban' => ! empty($data['iban']) ? (string) $data['iban'] : null,
                'swift_bic' => $data['swift_bic'] ?? $bank->swift_bic,
                'country_routing_details' => $routing,
                'is_primary' => $isPrimary,
                'verification_status' => $autoVerify ? 'verified' : 'pending',
                'is_active' => true,
            ]);

            DB::table('bank_account_change_history')->insert([
                'employee_bank_account_id' => $account->id,
                'changed_by_user_id' => $actorUserId,
                'approved_by_user_id' => $autoVerify ? $actorUserId : null,
                'change_type' => 'created',
                'previous_masked_account' => null,
                'new_masked_account' => $maskedAccount,
                'reason' => $data['reason'] ?? 'Initial bank account setup',
                'changed_at' => now('UTC'),
            ]);

            return $account;
        });
    }

    public function verifyBankAccount(EmployeeBankAccount $account, string $status, int $verifierUserId, ?string $remarks = null): void
    {
        DB::transaction(function () use ($account, $status, $verifierUserId, $remarks): void {
            $account->update([
                'verification_status' => $status,
                'is_active' => $status === 'verified',
            ]);

            DB::table('bank_account_verifications')->insert([
                'employee_bank_account_id' => $account->id,
                'status' => $status,
                'verification_method' => 'manual_hr',
                'verified_by_user_id' => $verifierUserId,
                'remarks' => $remarks,
                'verified_at' => now('UTC'),
            ]);

            DB::table('bank_account_change_history')->insert([
                'employee_bank_account_id' => $account->id,
                'changed_by_user_id' => $verifierUserId,
                'approved_by_user_id' => $verifierUserId,
                'change_type' => 'updated',
                'previous_masked_account' => $account->masked_account_number,
                'new_masked_account' => $account->masked_account_number,
                'reason' => "Verification {$status}: {$remarks}",
                'changed_at' => now('UTC'),
            ]);
        });
    }

    /**
     * Country-specific banking validation rules (Section 9).
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $routing
     */
    private function validateCountryRoutingRules(string $countryIso2, array $data, array $routing): void
    {
        switch ($countryIso2) {
            case 'US':
                $aba = (string) ($routing['aba_routing_number'] ?? '');
                if (! preg_match('/^\d{9}$/', $aba)) {
                    throw new InvalidArgumentException('USA bank accounts require a valid 9-digit ABA routing number.');
                }
                break;

            case 'IN':
                $ifsc = strtoupper((string) ($routing['ifsc_code'] ?? ''));
                if (! preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $ifsc)) {
                    throw new InvalidArgumentException('India bank accounts require a valid 11-character IFSC code.');
                }
                break;

            case 'BD':
                if (empty($data['bank_branch_id']) && empty($routing['routing_number'])) {
                    throw new InvalidArgumentException('Bangladesh bank accounts require a bank branch or BEFTN routing number.');
                }
                break;

            case 'PE':
                $cci = (string) ($routing['cci_number'] ?? '');
                if ($cci !== '' && ! preg_match('/^\d{20}$/', $cci)) {
                    throw new InvalidArgumentException('Peru CCI interbank code must be 20 digits.');
                }
                break;
        }
    }
}
