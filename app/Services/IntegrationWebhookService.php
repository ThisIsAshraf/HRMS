<?php

declare(strict_types=1);

namespace App\Services;

use App\Jobs\DeliverIntegrationWebhookJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class IntegrationWebhookService
{
    /**
     * Queue signed JSON webhooks to all active API clients subscribed to $eventName.
     *
     * @param  array<string, mixed>  $data
     */
    public function dispatch(string $eventName, array $data, ?int $legalEntityId = null): void
    {
        if (! Schema::hasTable('api_clients') || ! Schema::hasColumn('api_clients', 'webhook_url')) {
            return;
        }

        $clients = DB::table('api_clients')
            ->where('is_active', true)
            ->whereNotNull('webhook_url')
            ->where('webhook_url', '!=', '')
            ->get();

        foreach ($clients as $client) {
            if ($legalEntityId !== null && Schema::hasColumn('api_clients', 'legal_entity_ids') && $client->legal_entity_ids) {
                $allowedEntities = json_decode((string) $client->legal_entity_ids, true);
                if (is_array($allowedEntities) && $allowedEntities !== [] && ! in_array($legalEntityId, array_map('intval', $allowedEntities), true)) {
                    continue;
                }
            }

            $subscribedEvents = $this->decodeEvents((string) ($client->webhook_events ?? '[]'));
            if ($subscribedEvents !== [] && ! in_array('*', $subscribedEvents, true) && ! in_array($eventName, $subscribedEvents, true)) {
                continue;
            }

            DeliverIntegrationWebhookJob::dispatch((int) $client->id, $eventName, $data);
        }
    }

    /**
     * Immediate synchronous ping (used by Admin Panel "Ping" button).
     *
     * @param  array<string, mixed>  $data
     * @return array{ok: bool, status: string}
     */
    public function sendToClient(object $client, string $eventName, array $data): array
    {
        $url = (string) ($client->webhook_url ?? '');
        if ($url === '') {
            return ['ok' => false, 'status' => 'no_url'];
        }

        $timestamp = now('UTC')->toIso8601String();
        $envelope = [
            'event' => $eventName,
            'timestamp_utc' => $timestamp,
            'client_uuid' => (string) ($client->uuid ?? ''),
            'data' => $data,
        ];
        $rawBody = (string) json_encode($envelope, JSON_UNESCAPED_SLASHES);
        $secret = (string) ($client->webhook_secret ?? '');
        $signature = hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);

        try {
            $resp = Http::timeout(6)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'X-HRMS-Event' => $eventName,
                    'X-HRMS-Timestamp' => $timestamp,
                    'X-HRMS-Signature-256' => 'sha256='.$signature,
                ])
                ->withBody($rawBody, 'application/json')
                ->post($url);

            $statusLabel = 'HTTP '.$resp->status();
            DB::table('api_clients')->where('id', $client->id)->update([
                'last_webhook_at' => now('UTC'),
                'last_webhook_status' => $statusLabel,
            ]);

            return ['ok' => $resp->successful(), 'status' => $statusLabel];
        } catch (\Throwable $e) {
            $statusLabel = 'ERR: '.substr($e->getMessage(), 0, 45);
            DB::table('api_clients')->where('id', $client->id)->update([
                'last_webhook_at' => now('UTC'),
                'last_webhook_status' => $statusLabel,
            ]);

            return ['ok' => false, 'status' => $statusLabel];
        }
    }

    /**
     * @return array<int, string>
     */
    private function decodeEvents(string $raw): array
    {
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? array_values(array_map('strval', $decoded)) : [];
    }
}
