<?php

/**
 * mihratsiia: versioned migrations for wordpress plugins and themes
 * Copyright (C) 2026  polunich
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along
 * with this program; if not, see <https://www.gnu.org/licenses/>.
 */

declare(strict_types=1);

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Selection;

use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\NetworkId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * what a run covers: which extensions, which sites, and whether the two targets
 * above the sites, the installation and the network.
 * a site is covered for an extension only where that extension is active,
 * and only by a process that loads the code of that site
 * or by the one that creates the site (`ServedSites`)
 *
 * @internal
 */
final readonly class Selection
{
    /**
     * @param list<ExtensionId>|null $extensions null
     *                                           for every registered extension
     * @param bool $includesNetwork whether it covers the installation
     *                              and the network
     * @param list<SiteId>|null $sites null for every site of the network
     *                                 that is not blocked
     */
    private function __construct(
        public ?array $extensions,
        public bool $includesNetwork,
        public ?array $sites,
    ) {}

    /**
     * every extension, the installation, the network and every site
     * that is not blocked
     */
    public static function everything(): self
    {
        return new self(null, includesNetwork: true, sites: null);
    }

    /**
     * the installation and the network, without a site
     */
    public static function network(): self
    {
        return new self(null, includesNetwork: true, sites: []);
    }

    /**
     * one site alone, without the installation and the network
     */
    public static function site(SiteId $siteId): self
    {
        return new self(null, includesNetwork: false, sites: [$siteId]);
    }

    /**
     * the installation, the network and one site,
     * what one site's own request may apply
     */
    public static function networkAndSite(SiteId $siteId): self
    {
        return new self(null, includesNetwork: true, sites: [$siteId]);
    }

    /**
     * the extensions named, each once, in the order first named
     *
     * @param list<ExtensionId>|null $extensions null
     *                                           for every registered extension
     */
    public function withExtensions(?array $extensions): self
    {
        if (null === $extensions) {
            return new self(
                null,
                includesNetwork: $this->includesNetwork,
                sites: $this->sites,
            );
        }

        $byValue = [];

        foreach ($extensions as $extension) {
            $byValue[$extension->value] ??= $extension;
        }

        return new self(
            array_values($byValue),
            includesNetwork: $this->includesNetwork,
            sites: $this->sites,
        );
    }

    /**
     * the sites named, each once, in id order
     */
    public function withSites(SiteId ...$ids): self
    {
        $byValue = [];

        foreach ($ids as $id) {
            $byValue[$id->value] = $id;
        }

        ksort($byValue);

        return new self(
            $this->extensions,
            includesNetwork: $this->includesNetwork,
            sites: array_values($byValue),
        );
    }

    /**
     * whether the selection covers the site: every site where it names none
     */
    public function includesSite(SiteId $siteId): bool
    {
        return null === $this->sites
            || array_any($this->sites, $siteId->equals(...));
    }

    /**
     * whether the selection covers the target
     */
    public function includesTarget(Target $target): bool
    {
        return $target->isSite()
            ? $this->includesSite($target->siteId)
            : $this->includesNetwork;
    }

    /**
     * the targets the selection covers, in the order a run takes them
     *
     * @param NetworkId $networkId the network of the process
     * @param ServedSites $served the sites of the selection
     *                            the process serves
     *
     * @return list<Target>
     */
    public function targets(NetworkId $networkId, ServedSites $served): array
    {
        return [
            ...($this->includesNetwork ? Target::aboveSites($networkId) : []),
            ...array_map(Target::site(...), $served->siteIds),
        ];
    }

    /**
     * whether the selection covers the installation and the network
     * and no site
     */
    public function isNetworkAlone(): bool
    {
        return $this->includesNetwork && [] === $this->sites;
    }

    /**
     * @internal
     */
    public function withoutNetwork(): self
    {
        return new self(
            $this->extensions,
            includesNetwork: false,
            sites: $this->sites,
        );
    }
}
