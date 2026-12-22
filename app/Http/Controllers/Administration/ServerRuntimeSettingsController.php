<?php

declare(strict_types=1);

namespace App\Http\Controllers\Administration;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SecurityAuditService;
use App\Domains\Administration\Services\ServerRuntimeLimitsService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class ServerRuntimeSettingsController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SystemSettingsService $settingsService,
        private readonly ServerRuntimeLimitsService $runtimeLimits,
        private readonly SecurityAuditService $securityAudit,
    ) {}

    public function update(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        if (! $this->scopeService->hasGlobalAdminRole($user)) {
            abort(403, 'Only a Global Administrator can modify Nginx and PHP-FPM server runtime limits.');
        }

        $validated = $request->validate([
            'server_client_max_body_mb' => ['required', 'integer', 'min:16', 'max:10240'],
            'server_upload_max_filesize_mb' => ['required', 'integer', 'min:16', 'max:10240'],
            'server_post_max_size_mb' => ['required', 'integer', 'min:16', 'max:10240'],
            'server_memory_limit_mb' => ['required', 'integer', 'min:256', 'max:16384'],
            'server_max_execution_seconds' => ['required', 'integer', 'min:60', 'max:7200'],
            'server_backup_chunk_kb' => ['required', 'integer', 'min:256', 'max:16384'],
            'apply_os_config' => ['nullable', 'boolean'],
        ]);

        $uploadMb = (int) $validated['server_upload_max_filesize_mb'];
        $postMb = max($uploadMb, (int) $validated['server_post_max_size_mb']);
        $clientBodyMb = max($postMb, (int) $validated['server_client_max_body_mb']);
        $memoryMb = (int) $validated['server_memory_limit_mb'];
        $timeoutSec = (int) $validated['server_max_execution_seconds'];
        $chunkKb = (int) $validated['server_backup_chunk_kb'];

        $previous = $this->runtimeLimits->configuredLimits();

        $pairs = [
            'server_client_max_body_mb' => $clientBodyMb,
            'server_upload_max_filesize_mb' => $uploadMb,
            'server_post_max_size_mb' => $postMb,
            'server_memory_limit_mb' => $memoryMb,
            'server_max_execution_seconds' => $timeoutSec,
            'server_backup_chunk_kb' => $chunkKb,
        ];

        $this->settingsService->upsertMany('server_runtime', $pairs);
        $this->runtimeLimits->applyProcessRuntimeOverrides();

        $applyOs = (bool) ($validated['apply_os_config'] ?? true);
        $osOutcome = [
            'applied' => false,
            'mode' => 'db_only',
            'message' => 'Saved to HRMS database and applied to active Laravel runtime.',
        ];

        try {
            if ($applyOs) {
                $osOutcome = $this->runtimeLimits->requestOsApply($pairs);
            }
        } catch (Throwable $e) {
            $this->securityAudit->recordMutation(
                actorUserId: $user->id,
                legalEntityId: null,
                auditableType: 'system_settings',
                auditableId: 1,
                action: 'settings.server_limits.updated',
                oldValues: $previous,
                newValues: [...$pairs, 'os_apply_mode' => 'failed', 'error' => $e->getMessage()],
            );

            return redirect()->back()->with('error', "Settings saved to DB, but OS Nginx/PHP-FPM reload failed: {$e->getMessage()}");
        }

        $this->securityAudit->recordMutation(
            actorUserId: $user->id,
            legalEntityId: null,
            auditableType: 'system_settings',
            auditableId: 1,
            action: 'settings.server_limits.updated',
            oldValues: $previous,
            newValues: [...$pairs, 'os_apply_mode' => $osOutcome['mode']],
        );

        return redirect()->back()->with('success', $osOutcome['message']);
    }
}
