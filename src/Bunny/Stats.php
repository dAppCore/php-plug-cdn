<?php

declare(strict_types=1);

namespace Core\Plug\Cdn\Bunny;

use Core\Plug\Cdn\Contract\HasStats;
use Core\Plug\Concern\BuildsResponse;
use Core\Plug\Concern\UsesHttp;
use Core\Plug\Response;
use Illuminate\Support\Facades\Log;

/**
 * Bunny CDN statistics and bandwidth reporting.
 *
 * Provides:
 * - Traffic statistics
 * - Bandwidth usage
 * - Cache hit rates
 * - Origin traffic
 */
class Stats implements HasStats
{
    use BuildsResponse;
    use UsesHttp;

    protected const BASE_URL = 'https://api.bunny.net';

    protected readonly string $apiKey;

    protected readonly string $pullZoneId;

    public function __construct(?string $apiKey = null, ?string $pullZoneId = null)
    {
        $this->apiKey = $apiKey ?? config('cdn.bunny.api_key') ?? '';
        $this->pullZoneId = $pullZoneId ?? config('cdn.bunny.pull_zone_id') ?? '';
    }

    /**
     * Check if the service is configured.
     */
    public function isConfigured(): bool
    {
        return ! empty($this->apiKey) && ! empty($this->pullZoneId);
    }

    /**
     * Get CDN statistics for date range.
     *
     * @param  string|null  $from  Start date (ISO 8601)
     * @param  string|null  $to  End date (ISO 8601)
     */
    public function stats(?string $from = null, ?string $to = null): Response
    {
        if (! $this->isConfigured()) {
            return $this->error('Bunny CDN not configured');
        }

        try {
            $params = ['pullZone' => $this->pullZoneId];

            if ($from) {
                $params['dateFrom'] = $from;
            }
            if ($to) {
                $params['dateTo'] = $to;
            }

            $response = $this->http()
                ->withHeaders(['AccessKey' => $this->apiKey])
                ->get(self::BASE_URL.'/statistics', $params);

            return $this->fromHttp($response, fn (array $data) => [
                'total_bandwidth' => $data['TotalBandwidthUsed'] ?? 0,
                'cache_hit_rate' => $data['CacheHitRate'] ?? 0,
                'origin_traffic' => $data['TotalOriginTraffic'] ?? 0,
                'requests_served' => $data['TotalRequestsServed'] ?? 0,
                'error_4xx' => $data['Error4xxCount'] ?? 0,
                'error_5xx' => $data['Error5xxCount'] ?? 0,
                'raw' => $data,
            ]);
        } catch (\Exception $e) {
            Log::error('Bunny CDN: Stats exception', ['error' => $e->getMessage()]);

            return $this->error($e->getMessage());
        }
    }

    /**
     * Get bandwidth usage for date range.
     *
     * @param  string|null  $from  Start date (ISO 8601)
     * @param  string|null  $to  End date (ISO 8601)
     */
    public function bandwidth(?string $from = null, ?string $to = null): Response
    {
        $statsResponse = $this->stats($from, $to);

        if ($statsResponse->hasError()) {
            return $statsResponse;
        }

        return $this->ok([
            'total_bandwidth' => $statsResponse->get('total_bandwidth', 0),
            'cached_bandwidth' => $statsResponse->get('cache_hit_rate', 0),
            'origin_bandwidth' => $statsResponse->get('origin_traffic', 0),
        ]);
    }
}
