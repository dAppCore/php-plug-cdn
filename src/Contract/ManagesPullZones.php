<?php

declare(strict_types=1);

namespace Core\Plug\Cdn\Contract;

use Core\Plug\Response;

/**
 * Pull zone lifecycle.
 *
 * A pull zone is the edge in front of one origin. Provisioning a static site
 * means creating one, attaching the customer's hostname to it, and getting a
 * certificate for that hostname — after which the site is served from the
 * edge rather than from the box, which is the whole point of putting it there.
 */
interface ManagesPullZones
{
    public function list(): Response;

    public function get(string $pullZoneId): Response;

    /**
     * @param  string  $origin  where the edge fetches from — an origin URL or
     *                          a storage zone name
     */
    public function create(string $name, string $origin): Response;

    public function delete(string $pullZoneId): Response;

    /**
     * Attach a hostname. Until this is done the zone answers only on its
     * generated *.b-cdn.net name, which is not what a customer typed.
     */
    public function addHostname(string $pullZoneId, string $hostname): Response;

    public function removeHostname(string $pullZoneId, string $hostname): Response;

    /**
     * Issue and attach a free certificate for an already-attached hostname.
     *
     * Requires the hostname's DNS to already point at the zone: the provider
     * proves control by resolving it, so calling this before DNS propagates
     * fails in a way that reads like a permissions error.
     */
    public function issueCertificate(string $pullZoneId, string $hostname): Response;
}
