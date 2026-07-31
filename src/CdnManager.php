<?php

declare(strict_types=1);

namespace Core\Plug\Cdn;

use Core\Plug\Cdn\Contract\HasStats;
use Core\Plug\Cdn\Contract\ManagesPullZones;
use Core\Plug\Cdn\Contract\Purgeable;
use InvalidArgumentException;

/**
 * CDN Manager - Factory for CDN provider operations.
 *
 * Resolves CDN providers from config and provides type-safe access to operations.
 *
 * @example
 * $cdn = app(CdnManager::class);
 *
 * // Get operations
 * $purger = $cdn->purge();  // Returns Purgeable for default driver
 * $stats = $cdn->stats();   // Returns HasStats for default driver
 *
 * // Specific driver
 * $purger = $cdn->driver('bunny')->purge();
 */
class CdnManager
{
    protected string $defaultDriver;

    /**
     * @var array<string, array{purge: class-string<Purgeable>, stats: class-string<HasStats>}>
     */
    protected array $drivers = [
        'bunny' => [
            'purge' => Bunny\Purge::class,
            'stats' => Bunny\Stats::class,
            'pullZones' => Bunny\PullZones::class,
        ],
    ];

    public function __construct()
    {
        $this->defaultDriver = config('cdn.driver', 'bunny');
    }

    /**
     * Get the default driver name.
     */
    public function getDefaultDriver(): string
    {
        return $this->defaultDriver;
    }

    /**
     * Set the default driver.
     */
    public function setDefaultDriver(string $driver): self
    {
        $this->defaultDriver = $driver;

        return $this;
    }

    /**
     * Get a driver instance.
     */
    public function driver(?string $driver = null): self
    {
        if ($driver !== null) {
            $this->defaultDriver = $driver;
        }

        return $this;
    }

    /**
     * Get the purge operation for the current driver.
     */
    public function purge(): Purgeable
    {
        return $this->resolve('purge', Purgeable::class);
    }

    /**
     * Get the stats operation for the current driver.
     */
    public function stats(): HasStats
    {
        return $this->resolve('stats', HasStats::class);
    }

    /**
     * Pull zone lifecycle — the edge in front of one origin.
     */
    public function pullZones(): ManagesPullZones
    {
        return $this->resolve('pullZones', ManagesPullZones::class);
    }

    /**
     * Check if a driver is registered.
     */
    public function hasDriver(string $driver): bool
    {
        return isset($this->drivers[$driver]);
    }

    /**
     * Get all registered driver names.
     *
     * @return array<string>
     */
    public function drivers(): array
    {
        return array_keys($this->drivers);
    }

    /**
     * Register a custom driver.
     *
     * @param  array{purge?: class-string<Purgeable>, stats?: class-string<HasStats>}  $operations
     */
    public function extend(string $driver, array $operations): self
    {
        $this->drivers[$driver] = array_merge($this->drivers[$driver] ?? [], $operations);

        return $this;
    }

    /**
     * Resolve an operation class for the current driver.
     *
     * @template T of object
     *
     * @param  class-string<T>  $expected
     * @return T
     */
    protected function resolve(string $operation, string $expected): object
    {
        if (! isset($this->drivers[$this->defaultDriver])) {
            throw new InvalidArgumentException("CDN driver [{$this->defaultDriver}] not registered.");
        }

        if (! isset($this->drivers[$this->defaultDriver][$operation])) {
            throw new InvalidArgumentException(
                "Operation [{$operation}] not available for CDN driver [{$this->defaultDriver}]."
            );
        }

        $class = $this->drivers[$this->defaultDriver][$operation];

        if (! is_a($class, $expected, true)) {
            throw new InvalidArgumentException(
                "Operation [{$operation}] for CDN driver [{$this->defaultDriver}] must implement {$expected}, got {$class}."
            );
        }

        return new $class();
    }
}
