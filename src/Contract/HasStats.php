<?php

declare(strict_types=1);

namespace Core\Plug\Cdn\Contract;

use Core\Plug\Response;

/**
 * CDN statistics and bandwidth reporting.
 */
interface HasStats
{
    /**
     * Get CDN statistics for date range.
     *
     * @param  string|null  $from  Start date (ISO 8601)
     * @param  string|null  $to  End date (ISO 8601)
     */
    public function stats(?string $from = null, ?string $to = null): Response;

    /**
     * Get bandwidth usage for date range.
     *
     * @param  string|null  $from  Start date (ISO 8601)
     * @param  string|null  $to  End date (ISO 8601)
     */
    public function bandwidth(?string $from = null, ?string $to = null): Response;
}
