<?php

declare(strict_types=1);

namespace App\Domains\Administration\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class SecurityAuditService
{
    /**
     * Build rich client telemetry (IP, proxy chain, geo headers, device, OS, browser).
     *
     * @return array<string, mixed>
     */
    public function captureTelemetry(): array
    {
        $ua = substr((string) Request::userAgent(), 0, 500);
        $ip = (string) (Request::ip() ?? '127.0.0.1');
        $forwardedFor = (string) Request::header('X-Forwarded-For', '');
        $realIp = (string) Request::header('X-Real-IP', '');

        $deviceType = 'desktop';
        if (preg_match('/bot|crawl|spider|slurp|curl|wget|python/i', $ua)) {
            $deviceType = 'bot/script';
        } elseif (preg_match('/ipad|tablet|playbook|silk/i', $ua)) {
            $deviceType = 'tablet';
        } elseif (preg_match('/mobile|iphone|ipod|android.*mobile|windows phone/i', $ua)) {
            $deviceType = 'mobile';
        }

        $osName = match (true) {
            (bool) preg_match('/windows nt 10|windows nt 11/i', $ua) => 'Windows 10/11',
            (bool) preg_match('/windows/i', $ua) => 'Windows',
            (bool) preg_match('/mac os x|macintosh/i', $ua) => 'macOS',
            (bool) preg_match('/android/i', $ua) => 'Android',
            (bool) preg_match('/iphone|ipad|ios/i', $ua) => 'iOS',
            (bool) preg_match('/linux/i', $ua) => 'Linux',
            default => 'Unknown OS',
        };

        $browserName = match (true) {
            (bool) preg_match('/edg\//i', $ua) => 'Microsoft Edge',
            (bool) preg_match('/opr\/|opera/i', $ua) => 'Opera',
            (bool) preg_match('/chrome\/|crios/i', $ua) => 'Google Chrome',
            (bool) preg_match('/firefox\/|fxios/i', $ua) => 'Mozilla Firefox',
            (bool) preg_match('/safari\//i', $ua) && ! preg_match('/chrome|chromium/i', $ua) => 'Safari',
            (bool) preg_match('/postman|insomnia|curl/i', $ua) => 'API / CLI Client',
            default => 'Unknown Browser',
        };

        $country = trim((string) (Request::header('CF-IPCountry') ?: Request::header('X-Geo-Country') ?: ''));
        $region = trim((string) (Request::header('X-Geo-Region') ?: Request::header('CF-Region') ?: ''));
        $city = trim((string) (Request::header('X-Geo-City') ?: Request::header('CF-IPCity') ?: ''));
        $timezone = trim((string) (Request::header('X-Timezone') ?: Request::header('CF-Timezone') ?: ''));
        $language = substr((string) Request::header('Accept-Language', ''), 0, 120);

        return [
            'ip' => $ip,
            'forwarded_for' => $forwardedFor !== '' ? substr($forwardedFor, 0, 255) : null,
            'real_ip' => $realIp !== '' ? substr($realIp, 0, 100) : null,
            'device_type' => $deviceType,
            'os' => $osName,
            'browser' => $browserName,
            'geo_country' => $country !== '' ? $country : null,
            'geo_region' => $region !== '' ? $region : null,
            'geo_city' => $city !== '' ? $city : null,
            'timezone' => $timezone !== '' ? $timezone : null,
            'accept_language' => $language !== '' ? $language : null,
            'method' => Request::method(),
            'path' => substr((string) Request::path(), 0, 255),
            'referer' => substr((string) Request::header('Referer', ''), 0, 255),
            'user_agent' => $ua,
        ];
    }

    public function recordLoginAttempt(
        ?int $userId,
        ?string $emailAttempted,
        string $authMethod,
        string $status,
        ?string $failureReason = null,
    ): void {
        $telemetry = $this->captureTelemetry();
        $row = [
            'user_id' => $userId,
            'email_attempted' => $emailAttempted,
            'auth_method' => $authMethod,
            'status' => $status,
            'failure_reason' => $failureReason,
            'ip_address' => $telemetry['ip'],
            'user_agent' => $telemetry['user_agent'],
            'logged_at' => now('UTC'),
        ];

        try {
            if (Schema::hasColumn('login_logs', 'device_type')) {
                $row['device_type'] = $telemetry['device_type'];
                $row['browser_name'] = $telemetry['browser'];
                $row['os_name'] = $telemetry['os'];
                $row['geo_country'] = $telemetry['geo_country'];
                $row['geo_region'] = $telemetry['geo_region'];
                $row['geo_city'] = $telemetry['geo_city'];
                $row['telemetry_json'] = (string) json_encode($telemetry);
            }
            DB::table('login_logs')->insert($row);
        } catch (Throwable) {
            DB::table('login_logs')->insert([
                'user_id' => $userId,
                'email_attempted' => $emailAttempted,
                'auth_method' => $authMethod,
                'status' => $status,
                'failure_reason' => $failureReason,
                'ip_address' => $telemetry['ip'],
                'user_agent' => $telemetry['user_agent'],
                'logged_at' => now('UTC'),
            ]);
        }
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
        $telemetry = $this->captureTelemetry();
        $payload = array_merge($metadata, ['telemetry' => $telemetry]);

        DB::table('security_events')->insert([
            'user_id' => $userId,
            'event_type' => $eventType,
            'severity' => $severity,
            'metadata' => (string) json_encode($payload),
            'ip_address' => $telemetry['ip'],
            'occurred_at' => now('UTC'),
        ]);
    }

    /**
     * Record an immutable who/what/when/where mutation audit entry.
     *
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public function recordMutation(
        ?int $actorUserId,
        ?int $legalEntityId,
        string $auditableType,
        int $auditableId,
        string $action,
        ?array $oldValues = null,
        ?array $newValues = null,
    ): void {
        $telemetry = $this->captureTelemetry();
        $row = [
            'uuid' => (string) Str::uuid(),
            'actor_user_id' => $actorUserId,
            'legal_entity_id' => $legalEntityId,
            'auditable_type' => $auditableType,
            'auditable_id' => $auditableId,
            'action' => $action,
            'new_values' => $newValues !== null ? (string) json_encode($newValues) : null,
            'ip_address' => $telemetry['ip'],
            'user_agent' => $telemetry['user_agent'],
            'occurred_at' => now('UTC'),
        ];

        try {
            if (Schema::hasColumn('audit_logs', 'old_values')) {
                $row['old_values'] = $oldValues !== null ? (string) json_encode($oldValues) : null;
            }
            if (Schema::hasColumn('audit_logs', 'telemetry_json')) {
                $row['telemetry_json'] = (string) json_encode($telemetry);
            }
            DB::table('audit_logs')->insert($row);
        } catch (Throwable) {
            unset($row['old_values'], $row['telemetry_json']);
            DB::table('audit_logs')->insert($row);
        }
    }
}
