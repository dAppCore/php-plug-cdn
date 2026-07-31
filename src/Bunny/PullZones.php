<?php

declare(strict_types=1);

namespace Core\Plug\Cdn\Bunny;

use Core\Plug\Cdn\Contract\ManagesPullZones;
use Core\Plug\Concern\BuildsResponse;
use Core\Plug\Concern\UsesHttp;
use Core\Plug\Response;
use Illuminate\Support\Facades\Http;

/**
 * Bunny pull zone management.
 *
 * Note this uses the ACCOUNT api key, not a storage zone password. They are
 * different credentials for different things: storage keys read and write
 * files in a bucket, the account key manages the edge in front of them. Using
 * one where the other is expected fails as "unauthorised", which sends people
 * looking at permissions rather than at which key they picked up.
 *
 * @see https://docs.bunny.net/reference/pullzonepublic_index
 */
class PullZones implements ManagesPullZones
{
    use BuildsResponse;
    use UsesHttp;

    protected const BASE_URL = 'https://api.bunny.net';

    protected readonly string $apiKey;

    public function __construct(?string $apiKey = null)
    {
        $this->apiKey = $apiKey ?? config('cdn.bunny.api_key') ?? '';
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '';
    }

    public function list(): Response
    {
        return $this->call('get', '/pullzone');
    }

    public function get(string $pullZoneId): Response
    {
        return $this->call('get', "/pullzone/{$pullZoneId}");
    }

    public function create(string $name, string $origin): Response
    {
        // A storage zone name rather than a URL means the edge pulls from
        // Bunny storage instead of reaching back to our origin — which is what
        // a static site wants, since there is then no origin to go down.
        $payload = str_starts_with($origin, 'http')
            ? ['Name' => $name, 'OriginUrl' => $origin]
            : ['Name' => $name, 'StorageZoneId' => $origin];

        return $this->call('post', '/pullzone', $payload);
    }

    public function delete(string $pullZoneId): Response
    {
        return $this->call('delete', "/pullzone/{$pullZoneId}");
    }

    public function addHostname(string $pullZoneId, string $hostname): Response
    {
        return $this->call('post', "/pullzone/{$pullZoneId}/addHostname", ['Hostname' => $hostname]);
    }

    public function removeHostname(string $pullZoneId, string $hostname): Response
    {
        return $this->call('delete', "/pullzone/{$pullZoneId}/removeHostname", ['Hostname' => $hostname]);
    }

    public function issueCertificate(string $pullZoneId, string $hostname): Response
    {
        return $this->call('get', '/pullzone/loadFreeCertificate', ['hostname' => $hostname]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function call(string $method, string $path, array $payload = []): Response
    {
        if (! $this->isConfigured()) {
            return $this->error('Bunny account API key is not configured (cdn.bunny.api_key).');
        }

        try {
            $request = Http::withHeaders([
                'AccessKey' => $this->apiKey,
                'Accept' => 'application/json',
            ])->timeout(30);

            $response = $method === 'get'
                ? $request->get(self::BASE_URL.$path, $payload)
                : $request->{$method}(self::BASE_URL.$path, $payload);
        } catch (\Throwable $e) {
            return $this->error('Bunny request failed: '.$e->getMessage());
        }

        if ($response->status() === 401) {
            // Worth naming, because the usual cause is reaching for the
            // storage zone password instead of the account key. Reported as
            // unauthorised so a caller can tell "wrong key" from "bad request".
            return $this->unauthorized('Bunny rejected the account API key.');
        }

        if ($response->failed()) {
            // Bunny puts the reason in the body; the status alone says only
            // that something was refused, which is not enough to act on.
            $body = $response->json();
            $why = is_array($body)
                ? ($body['Message'] ?? $body['message'] ?? $response->body())
                : $response->body();

            return $this->error("Bunny returned HTTP {$response->status()}: ".mb_substr((string) $why, 0, 200));
        }

        // Handed back whole under 'items' so a caller never has to guess
        // whether an endpoint returned an object or a list.
        return $this->ok(['items' => $response->json() ?? []]);
    }
}
