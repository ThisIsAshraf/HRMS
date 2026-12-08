<?php

declare(strict_types=1);

namespace App\Domains\Administration\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;

class SecurityAuditService
{
    public function recordLoginAttempt(
        ?int $userId,
        ?string $emailAttempted,
        string $authMethod,
        string $status,
        ?string $failureReason = null,
    ): void {
        DB::table('login_logs')->insert([
            'user_id' => $userId,
            'email_attempted' => $emailAttempted,
            'auth_method' => $authMethod,
            'status' => $status,
            'failure_reason' => $failureReason,
            'ip_address' => Request::ip(),
            'user_agent' => substr((string) Request::userAgent(), 0, 500),
            'logged_at' => now('UTC'),
        ]);
    }

    public function recordSensitiveDataAccess(
        int $userId,
        ?int $legalEntityId,
        string $resourceType,
        ?int $resourceId,
        string $accessType,
    ): void {
        DB::table('data_access_logs')->insert([
            'user_id' => $userId,
            'legal_entity_id' => $legalEntityId,
            'resource_type' => $resourceType,
            'resource_id' => $resourceId,
            'access_type' => $accessType,
            'ip_address' => Request::ip(),
            'accessed_at' => now('UTC'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function recordSecurityEvent(
        ?int $userId,
        string $eventType,
        string $severity = 'medium',
        array $metadata = [],
    ): void {
        DB::table('security_events')->insert([
            'user_id' => $userId,
            'event_type' => $eventType,
            'severity' => $severity,
            'metadata' => json_encode($metadata),
            'ip_address' => Request::ip(),
            'occurred_at' => now('UTC'),
        ]);
    }
}
