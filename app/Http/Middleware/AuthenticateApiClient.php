<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiClient
{
    public function handle(Request $request, Closure $next, string ...$requiredScopes): Response
    {
        $rawToken = $this->extractToken($request);
        if ($rawToken === null || $rawToken === '') {
            return response()->json([
                'error' => 'unauthorized',
                'message' => 'Missing API token. Provide Authorization: Bearer <token> or X-API-Key: <token>.',
            ], 401);
        }

        $hash = hash('sha256', $rawToken);
        $client = DB::table('api_clients')->where('key_hash', $hash)->first();

        if ($client === null || ! (bool) $client->is_active) {
            return response()->json([
                'error' => 'invalid_token',
                'message' => 'API client token is invalid or inactive.',
            ], 401);
        }

        if (Schema::hasColumn('api_clients', 'expires_at') && $client->expires_at !== null) {
            if (now('UTC')->greaterThan(\Carbon\CarbonImmutable::parse((string) $client->expires_at, 'UTC'))) {
                return response()->json([
                    'error' => 'token_expired',
                    'message' => 'API client token has expired.',
                ], 401);
            }
        }

        $meta = $this->decodeClientMeta((string) ($client->scopes ?? '{}'));
        $ipAllowlistRaw = Schema::hasColumn('api_clients', 'ip_allowlist') && $client->ip_allowlist
            ? (string) $client->ip_allowlist
            : (string) ($meta['ip_allowlist'] ?? '');

        if (trim($ipAllowlistRaw) !== '') {
            $allowedIps = array_values(array_filter(array_map('trim', explode(',', $ipAllowlistRaw))));
            $clientIp = (string) $request->ip();
            if ($allowedIps !== [] && ! in_array($clientIp, $allowedIps, true)) {
                return response()->json([
                    'error' => 'ip_forbidden',
                    'message' => "Client IP {$clientIp} is not in the allowlist.",
                ], 403);
            }
        }

        $rateLimit = Schema::hasColumn('api_clients', 'rate_limit_per_min') && (int) $client->rate_limit_per_min > 0
            ? (int) $client->rate_limit_per_min
            : max(10, (int) ($meta['rate_limit'] ?? 120));

        $limiterKey = 'hrms_api_client:'.$client->id;
        if (RateLimiter::tooManyAttempts($limiterKey, $rateLimit)) {
            $retryAfter = RateLimiter::availableIn($limiterKey);

            return response()->json([
                'error' => 'rate_limited',
                'message' => "Rate limit of {$rateLimit} requests/minute exceeded.",
                'retry_after_seconds' => $retryAfter,
            ], 429)->header('Retry-After', (string) $retryAfter);
        }
        RateLimiter::hit($limiterKey, 60);

        $grantedScopes = $meta['scopes'];
        $hasWildcard = in_array('*', $grantedScopes, true) || in_array('admin:*', $grantedScopes, true);

        foreach ($requiredScopes as $reqScope) {
            if ($hasWildcard) {
                continue;
            }
            [$domain] = array_pad(explode(':', $reqScope, 2), 2, '');
            $domainRead = $domain !== '' ? "{$domain}:read" : '';
            $domainWrite = $domain !== '' ? "{$domain}:write" : '';
            $domainApprove = $domain !== '' ? "{$domain}:approve" : '';

            $allowed = in_array($reqScope, $grantedScopes, true)
                || ($domainRead !== '' && in_array($domainRead, $grantedScopes, true))
                || ($domainWrite !== '' && in_array($domainWrite, $grantedScopes, true))
                || ($domainApprove !== '' && in_array($domainApprove, $grantedScopes, true));

            if (! $allowed) {
                return response()->json([
                    'error' => 'insufficient_scope',
                    'message' => "Missing required API scope: {$reqScope}.",
                ], 403);
            }
        }

        $allowedEntityIds = null;
        if (Schema::hasColumn('api_clients', 'legal_entity_ids') && $client->legal_entity_ids !== null && $client->legal_entity_ids !== '') {
            $decodedEntities = is_array($client->legal_entity_ids)
                ? $client->legal_entity_ids
                : json_decode((string) $client->legal_entity_ids, true);
            if (is_array($decodedEntities) && $decodedEntities !== []) {
                $allowedEntityIds = array_values(array_unique(array_map('intval', $decodedEntities)));
            }
        }

        $request->attributes->set('api_client', $client);
        $request->attributes->set('api_client_id', (int) $client->id);
        $request->attributes->set('api_client_name', (string) $client->name);
        $request->attributes->set('api_system_type', Schema::hasColumn('api_clients', 'system_type') ? (string) ($client->system_type ?? 'universal') : 'universal');
        $request->attributes->set('api_scopes', $grantedScopes);
        $request->attributes->set('api_allowed_entity_ids', $allowedEntityIds);

        DB::table('api_clients')->where('id', $client->id)->update([
            'last_used_at' => now('UTC'),
        ]);

        $response = $next($request);

        $this->recordApiTelemetry($request, (int) $client->id, (string) $client->name, $response->getStatusCode());

        return $response;
    }

    private function extractToken(Request $request): ?string
    {
        $header = (string) $request->header('Authorization', '');
        if (str_starts_with(strtolower($header), 'bearer ')) {
            return trim(substr($header, 7));
        }

        $apiKey = (string) $request->header('X-API-Key', '');
        if ($apiKey !== '') {
            return trim($apiKey);
        }

        return null;
    }

    /**
     * @return array{role: string, rate_limit: int, ip_allowlist: string, scopes: array<int, string>}
     */
    private function decodeClientMeta(string $raw): array
    {
        try {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                if (array_is_list($decoded)) {
                    return [
                        'role' => 'Scoped Token',
                        'rate_limit' => 120,
                        'ip_allowlist' => '',
                        'scopes' => array_values(array_map('strval', $decoded)),
                    ];
                }

                return [
                    'role' => (string) ($decoded['role'] ?? 'Integration Client'),
                    'rate_limit' => (int) ($decoded['rate_limit'] ?? 120),
                    'ip_allowlist' => (string) ($decoded['ip_allowlist'] ?? ''),
                    'scopes' => is_array($decoded['scopes'] ?? null)
                        ? array_values(array_map('strval', $decoded['scopes']))
                        : [],
                ];
            }
        } catch (\Throwable) {
            // fallback below
        }

        return [
            'role' => 'Integration Client',
            'rate_limit' => 120,
            'ip_allowlist' => '',
            'scopes' => [],
        ];
    }

    private function recordApiTelemetry(Request $request, int $clientId, string $clientName, int $status): void
    {
        if (! Schema::hasTable('audit_logs')) {
            return;
        }

        $orgGroupId = Schema::hasTable('organization_groups')
            ? (int) (DB::table('organization_groups')->value('id') ?? 1)
            : 1;

        $payload = [
            'uuid' => (string) Str::uuid(),
            'organization_group_id' => $orgGroupId,
            'actor_user_id' => null,
            'action' => 'api.'.$request->method().' ('.$status.')',
            'auditable_type' => $clientName.' [/'.$request->path().']',
            'auditable_id' => $clientId,
            'ip_address' => (string) $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 250),
            'occurred_at' => now('UTC'),
        ];

        $columns = Schema::getColumnListing('audit_logs');
        $filtered = array_intersect_key($payload, array_flip($columns));

        if ($filtered !== []) {
            DB::table('audit_logs')->insert($filtered);
        }
    }
}
