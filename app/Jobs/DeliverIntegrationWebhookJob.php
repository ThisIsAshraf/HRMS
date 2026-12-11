<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class DeliverIntegrationWebhookJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $backoff = 10;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public readonly int $apiClientId,
        public readonly string $eventName,
        public readonly array $data,
    ) {}

    public function handle(): void
    {
        $client = DB::table('api_clients')->where('id', $this->apiClientId)->first();
        if ($client === null || ! (bool) $client->is_active || empty($client->webhook_url)) {
            return;
        }

        $timestamp = now('UTC')->toIso8601String();
        $envelope = [
            'event' => $this->eventName,
            'timestamp_utc' => $timestamp,
            'client_uuid' => (string) ($client->uuid ?? ''),
            'data' => $this->data,
        ];
        $rawBody = (string) json_encode($envelope, JSON_UNESCAPED_SLASHES);
        $secret = (string) ($client->webhook_secret ?? '');
        $signature = hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);

        try {
            $resp = Http::timeout(8)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'X-HRMS-Event' => $this->eventName,
                    'X-HRMS-Timestamp' => $timestamp,
                    'X-HRMS-Signature-256' => 'sha256='.$signature,
                ])
                ->withBody($rawBody, 'application/json')
                ->post((string) $client->webhook_url);

            DB::table('api_clients')->where('id', $client->id)->update([
                'last_webhook_at' => now('UTC'),
                'last_webhook_status' => 'HTTP '.$resp->status(),
            ]);
        } catch (\Throwable $e) {
            DB::table('api_clients')->where('id', $client->id)->update([
                'last_webhook_at' => now('UTC'),
                'last_webhook_status' => 'ERR: '.substr($e->getMessage(), 0, 45),
            ]);
            throw $e;
        }
    }
}
