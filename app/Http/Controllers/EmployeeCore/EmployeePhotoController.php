<?php

declare(strict_types=1);

namespace App\Http\Controllers\EmployeeCore;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SecurityAuditService;
use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\EmployeeCore\Services\EmployeePhotoStorageService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class EmployeePhotoController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SecurityAuditService $securityAudit,
        private readonly EmployeePhotoStorageService $photoStorage,
    ) {}

    public function store(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $personId = (int) $employment->person_id;
        $person = DB::table('persons')->where('id', $personId)->first(['uuid', 'profile_photo_path']);
        $oldPath = (string) ($person->profile_photo_path ?? '');
        $personUuid = (string) ($person->uuid ?? $employment->uuid);

        /** @var UploadedFile $photo */
        $photo = $request->file('photo');
        $key = $this->photoStorage->storeUploadedForPerson($personId, $photo, $personUuid);

        $this->securityAudit->recordMutation(
            actorUserId: $user->id,
            legalEntityId: (int) $employment->legal_entity_id,
            auditableType: 'employment',
            auditableId: (int) $employment->id,
            action: 'employee.photo.updated',
            oldValues: ['profile_photo_path' => $oldPath !== '' ? $oldPath : null],
            newValues: ['profile_photo_path' => $key],
        );

        return redirect()->back()->with('success', 'Employee profile photograph updated across Admin and ESS.');
    }

    public function destroy(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        $personId = (int) $employment->person_id;
        $oldPath = $this->photoStorage->removeForPerson($personId);

        $this->securityAudit->recordMutation(
            actorUserId: $user->id,
            legalEntityId: (int) $employment->legal_entity_id,
            auditableType: 'employment',
            auditableId: (int) $employment->id,
            action: 'employee.photo.removed',
            oldValues: ['profile_photo_path' => $oldPath],
            newValues: ['removed_path' => $oldPath],
        );

        return redirect()->back()->with('success', 'Employee profile photo removed across Admin and ESS.');
    }
}
