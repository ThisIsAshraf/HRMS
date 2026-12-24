<?php

declare(strict_types=1);

namespace App\Http\Controllers\Ess;

use App\Domains\Administration\Services\EssChangeRequestService;
use App\Domains\Administration\Services\EssFamilyAndReferenceChangeService;
use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class EssChangeRequestController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly EssChangeRequestService $changeRequests,
        private readonly EssFamilyAndReferenceChangeService $familyRefChanges,
    ) {}

    public function approve(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $approvedReq = DB::transaction(function () use ($user, $uuid): object {
            $reqRow = DB::table('ess_change_requests')
                ->where('uuid', $uuid)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->first();
            abort_if($reqRow === null, 404, 'Pending ESS change request not found.');

            $emp = DB::table('employments')->where('id', (int) $reqRow->employment_id)->first();
            abort_if($emp === null, 404, 'Employee record not found.');

            abort_unless($this->canReviewRequest($user, $reqRow, $emp), 403, 'You are not authorized to approve this ESS change request.');

            $rawPayload = json_decode((string) $reqRow->payload_json, true);
            $rawPayload = is_array($rawPayload) ? $rawPayload : [];

            $this->changeRequests->applyRequestPayload(
                (string) $reqRow->action_type,
                $emp,
                $rawPayload,
                $user->id,
                true,
            );

            $now = now('UTC');
            DB::table('ess_change_requests')->where('id', (int) $reqRow->id)->update([
                'status' => 'approved',
                'reviewed_by_user_id' => $user->id,
                'reviewed_at' => $now,
                'updated_at' => $now,
            ]);

            return $reqRow;
        });

        $this->notifyRequester(
            (int) $approvedReq->requested_by_user_id,
            "ESS Request Approved: {$approvedReq->summary}",
            "Your self-service change request ({$approvedReq->summary}) was approved by {$user->name} and has been applied to your profile.",
        );

        return redirect()->back()->with('success', 'ESS change request approved and synced across Employee 360° and ESS.');
    }

    public function reject(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $reqRow = DB::table('ess_change_requests')
            ->where('uuid', $uuid)
            ->where('status', 'pending')
            ->first();
        abort_if($reqRow === null, 404, 'Pending ESS change request not found.');

        $emp = DB::table('employments')->where('id', (int) $reqRow->employment_id)->first();
        abort_if($emp === null, 404, 'Employee record not found.');

        abort_unless($this->canReviewRequest($user, $reqRow, $emp), 403, 'You are not authorized to reject this ESS change request.');

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $rawPayload = json_decode((string) $reqRow->payload_json, true);
        if (is_array($rawPayload)) {
            $this->familyRefChanges->cleanupStagedFiles($rawPayload);
        }

        $reason = trim((string) ($validated['reason'] ?? '')) ?: 'Rejected by HR / Manager';
        $now = now('UTC');

        DB::table('ess_change_requests')->where('id', (int) $reqRow->id)->update([
            'status' => 'rejected',
            'reviewed_by_user_id' => $user->id,
            'reviewed_at' => $now,
            'rejection_reason' => $reason,
            'updated_at' => $now,
        ]);

        $this->notifyRequester(
            (int) $reqRow->requested_by_user_id,
            "ESS Request Rejected: {$reqRow->summary}",
            "Your self-service change request ({$reqRow->summary}) was rejected by {$user->name}. Reason: {$reason}",
        );

        return redirect()->back()->with('success', 'ESS change request rejected. No changes were applied.');
    }

    public function destroy(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $reqRow = DB::table('ess_change_requests')->where('uuid', $uuid)->first();
        abort_if($reqRow === null, 404, 'ESS change request not found.');

        $isOwnerPending = (int) $reqRow->requested_by_user_id === $user->id && (string) $reqRow->status === 'pending';
        $isHrAdmin = $this->scopeService->hasGlobalScope($user) || $this->userHasPermission($user, 'employee.update');
        abort_unless($isOwnerPending || $isHrAdmin, 403, 'You are not authorized to delete this ESS change request.');

        if ((string) $reqRow->status === 'pending') {
            $rawPayload = json_decode((string) $reqRow->payload_json, true);
            if (is_array($rawPayload)) {
                $this->familyRefChanges->cleanupStagedFiles($rawPayload);
            }
        }

        DB::table('ess_change_requests')->where('id', (int) $reqRow->id)->delete();

        return redirect()->back()->with('success', $isOwnerPending && ! $isHrAdmin ? 'Your pending ESS request has been withdrawn.' : 'ESS change request deleted.');
    }

    public function stagedPhoto(Request $request, string $uuid): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        $reqRow = DB::table('ess_change_requests')->where('uuid', $uuid)->first();
        abort_if($reqRow === null, 404);

        $emp = DB::table('employments')->where('id', (int) $reqRow->employment_id)->first();
        abort_if($emp === null, 404);

        $isOwner = (int) $reqRow->requested_by_user_id === (int) $user->id;
        abort_unless($isOwner || $this->canReviewRequest($user, $reqRow, $emp), 403);

        $decoded = json_decode((string) $reqRow->payload_json, true);
        $data = is_array($decoded['data'] ?? null) ? $decoded['data'] : (is_array($decoded) ? $decoded : []);
        $path = trim((string) ($data['staged_photo_path'] ?? ''));

        abort_if($path === '' || ! str_starts_with($path, 'ess_staged_photos/') || ! Storage::disk('local')->exists($path), 404);

        /** @var \Illuminate\Filesystem\FilesystemAdapter $adapter */
        $adapter = Storage::disk('local');

        return $adapter->response($path, null, [
            'Cache-Control' => 'private, max-age=600',
        ]);
    }

    public function canReviewRequest(User $user, object $reqRow, object $emp): bool
    {
        if ($this->scopeService->hasGlobalScope($user)) {
            return true;
        }

        if ($this->userHasPermission($user, 'employee.update') && $this->scopeService->canAccessLegalEntity($user, (int) $emp->legal_entity_id)) {
            return true;
        }

        if ((int) ($reqRow->manager_user_id ?? 0) === (int) $user->id) {
            return true;
        }

        $managedIds = $this->scopeService->managedEmploymentIdsWithDelegations($user);

        return in_array((int) $emp->id, $managedIds, true);
    }

    private function userHasPermission(User $user, string $permissionCode): bool
    {
        return DB::table('user_roles')
            ->join('role_permissions', 'role_permissions.role_id', '=', 'user_roles.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('user_roles.user_id', $user->id)
            ->whereNull('user_roles.effective_to')
            ->where('permissions.code', $permissionCode)
            ->exists();
    }

    private function notifyRequester(int $recipientUserId, string $title, string $body): void
    {
        if ($recipientUserId <= 0 || ! Schema::hasTable('notification_logs')) {
            return;
        }

        try {
            $now = now('UTC');
            DB::table('notification_logs')->insert([
                'uuid' => (string) Str::uuid(),
                'recipient_user_id' => $recipientUserId,
                'template_code' => 'ess_change_decision',
                'channel' => 'in_app',
                'title' => substr($title, 0, 255),
                'body' => $body,
                'sent_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (Throwable) {
            // Never fail approval/rejection if notification write fails
        }
    }
}
