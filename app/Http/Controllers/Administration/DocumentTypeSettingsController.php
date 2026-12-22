<?php

declare(strict_types=1);

namespace App\Http\Controllers\Administration;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class DocumentTypeSettingsController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizeSettingsManage($user);

        $validated = $request->validate([
            'document_category_id' => ['required', 'integer'],
            'country_id' => ['nullable', 'integer'],
            'code' => ['nullable', 'string', 'max:80', 'unique:document_types,code'],
            'name' => ['required', 'string', 'max:150'],
            'has_expiry' => ['nullable', 'boolean'],
            'is_mandatory' => ['nullable', 'boolean'],
            'is_confidential' => ['nullable', 'boolean'],
        ]);

        $code = ! empty($validated['code'])
            ? Str::slug($validated['code'], '_')
            : Str::slug($validated['name'], '_');

        if (DB::table('document_types')->where('code', $code)->exists()) {
            $code .= '_' . substr((string) time(), -4);
        }

        DB::table('document_types')->insert([
            'document_category_id' => (int) $validated['document_category_id'],
            'country_id' => ! empty($validated['country_id']) ? (int) $validated['country_id'] : null,
            'code' => $code,
            'name' => trim($validated['name']),
            'has_expiry' => (bool) ($validated['has_expiry'] ?? false),
            'is_mandatory' => (bool) ($validated['is_mandatory'] ?? false),
            'is_confidential' => (bool) ($validated['is_confidential'] ?? false),
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Document type added.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizeSettingsManage($user);

        $exists = DB::table('document_types')->where('id', $id)->exists();
        abort_if(! $exists, 404);

        $validated = $request->validate([
            'document_category_id' => ['required', 'integer'],
            'country_id' => ['nullable', 'integer'],
            'code' => ['required', 'string', 'max:80', Rule::unique('document_types', 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:150'],
            'has_expiry' => ['nullable', 'boolean'],
            'is_mandatory' => ['nullable', 'boolean'],
            'is_confidential' => ['nullable', 'boolean'],
        ]);

        DB::table('document_types')->where('id', $id)->update([
            'document_category_id' => (int) $validated['document_category_id'],
            'country_id' => ! empty($validated['country_id']) ? (int) $validated['country_id'] : null,
            'code' => Str::slug($validated['code'], '_'),
            'name' => trim($validated['name']),
            'has_expiry' => (bool) ($validated['has_expiry'] ?? false),
            'is_mandatory' => (bool) ($validated['is_mandatory'] ?? false),
            'is_confidential' => (bool) ($validated['is_confidential'] ?? false),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Document type updated.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizeSettingsManage($user);

        if (Schema::hasTable('employee_documents')) {
            $inUse = DB::table('employee_documents')->where('document_type_id', $id)->exists();
            if ($inUse) {
                return redirect()->back()->with('error', 'Cannot delete: this document type is already used by employee documents.');
            }
        }

        DB::table('document_types')->where('id', $id)->delete();

        return redirect()->back()->with('success', 'Document type deleted.');
    }
}
