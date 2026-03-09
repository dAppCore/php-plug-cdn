<?php

declare(strict_types=1);

namespace Core\Plug\Cdn\Contract;

use Core\Plug\Response;

/**
 * CDN cache purging operations.
 */
interface Purgeable
{
    /**
     * Purge a single URL from cache.
     */
    public function url(string $url): Response;

    /**
     * Purge multiple URLs from cache.
     *
     * @param  array<string>  $urls
     */
    public function urls(array $urls): Response;

    /**
     * Purge entire cache.
     */
    public function all(): Response;

    /**
     * Purge by cache tag.
     */
    public function tag(string $tag): Response;
}
