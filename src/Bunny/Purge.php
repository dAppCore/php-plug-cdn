<?php

declare(strict_types=1);

namespace Core\Plug\Cdn\Bunny;

use Core\Plug\Cdn\Contract\Purgeable;
use Core\Plug\Concern\BuildsResponse;
use Core\Plug\Concern\UsesHttp;
use Core\Plug\Response;
use Illuminate\Support\Facades\Log;

/**
 * Bunny CDN cache purging operations.
 *
 * Supports:
 * - Single URL purge
 * - Bulk URL purge
 * - Full cache purge
 * - Tag-based purge (for workspace isolation)
 */
class Purge implements Purgeable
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
     * Purge a single URL from cache.
     */
    public function url(string $url): Response
    {
        return $this->urls([$url]);
    }

    /**
     * Purge multiple URLs from cache.
     *
     * @param  array<string>  $urls
     */
    public function urls(array $urls): Response
    {
        if (! $this->isConfigured()) {
            return $this->error('Bunny CDN not configured');
        }

        try {
            $failed = [];

            foreach ($urls as $url) {
                $response = $this->http()
                    ->withHeaders(['AccessKey' => $this->apiKey])
                    ->post(self::BASE_URL.'/purge', ['url' => $url]);

                if (! $response->successful()) {
                    $failed[] = $url;
                    Log::error('Bunny CDN: Purge failed', [
                        'url' => $url,
                        'status' => $response->status(),
                        'body' => $response->body(),
                    ]);
                }
            }

            if (! empty($failed)) {
                return $this->error('Some URLs failed to purge', [
                    'failed' => $failed,
                    'total' => count($urls),
                    'failed_count' => count($failed),
                ]);
            }

            return $this->ok([
                'purged' => count($urls),
                'urls' => $urls,
            ]);
        } catch (\Exception $e) {
            Log::error('Bunny CDN: Purge exception', ['error' => $e->getMessage()]);

            return $this->error($e->getMessage());
        }
    }

    /**
     * Purge entire pull zone cache.
     */
    public function all(): Response
    {
        if (! $this->isConfigured()) {
            return $this->error('Bunny CDN not configured');
        }

        try {
            $response = $this->http()
                ->withHeaders(['AccessKey' => $this->apiKey])
                ->post(self::BASE_URL."/pullzone/{$this->pullZoneId}/purgeCache");

            return $this->fromHttp($response, fn () => ['purged' => 'all']);
        } catch (\Exception $e) {
            Log::error('Bunny CDN: PurgeAll exception', ['error' => $e->getMessage()]);

            return $this->error($e->getMessage());
        }
    }

    /**
     * Purge by cache tag.
     *
     * Useful for workspace isolation - tag content with workspace ID.
     */
    public function tag(string $tag): Response
    {
        if (! $this->isConfigured()) {
            return $this->error('Bunny CDN not configured');
        }

        try {
            $response = $this->http()
                ->withHeaders(['AccessKey' => $this->apiKey])
                ->post(self::BASE_URL."/pullzone/{$this->pullZoneId}/purgeCache", [
                    'CacheTag' => $tag,
                ]);

            return $this->fromHttp($response, fn () => [
                'purged' => 'tag',
                'tag' => $tag,
            ]);
        } catch (\Exception $e) {
            Log::error('Bunny CDN: PurgeByTag exception', [
                'tag' => $tag,
                'error' => $e->getMessage(),
            ]);

            return $this->error($e->getMessage());
        }
    }

    /**
     * Purge all cached content for a workspace.
     *
     * Convenience method using tag-based purging.
     */
    public function workspace(string $workspaceUuid): Response
    {
        return $this->tag("workspace-{$workspaceUuid}");
    }
}
