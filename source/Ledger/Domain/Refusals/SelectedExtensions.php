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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Refusals;

use Polunich\Mihratsiia\Core\Ledger\Domain\Baselines\PendingBaseline;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\DeclaredEntries;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Dependencies\DependencyGraph;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\AvailableExtensions;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;

/**
 * the extensions of a selection as a migrate run takes them:
 * those whose migrations are known, in run order, and those it refuses.
 * a refused extension whose migrations are known is among both:
 * a status lists what it brings, and no run applies it
 *
 * @internal
 */
final readonly class SelectedExtensions
{
    /**
     * @param AvailableExtensions $listed those whose migrations are known,
     *                                    in run order
     * @param array<string, RefusedExtension> $refused by extension id,
     *                                                 in the order refused
     * @param array<string, DeclaredEntries> $declared by extension id,
     *                                                 the entries
     *                                                 of each baseline
     *                                                 not recorded yet
     * @param array<string, Extension> $registered every extension
     *                                             of the selection
     *                                             that the code registers,
     *                                             by its id, in run order
     * @param array<string, PendingBaseline> $baselines by extension id,
     *                                                  what the baseline
     *                                                  of each gave
     *                                                  while it stands
     *                                                  in for its rows
     * @param DependencyGraph $dependencies what the migrations
     *                                      of the extensions wait for,
     *                                      as every extension registered
     *                                      with them declares
     * @param array<string, true> $linked by its id, each extension
     *                                    the selection does not name,
     *                                    taken for the migrations of it
     *                                    that those of a named one wait for
     */
    public function __construct(
        public AvailableExtensions $listed,
        public array $refused,
        public array $declared = [],
        public array $registered = [],
        public array $baselines = [],
        public DependencyGraph $dependencies = new DependencyGraph(),
        public array $linked = [],
    ) {}

    /**
     * the extensions of the given ids alone, with those their migrations
     * wait for, each as it was taken among the others:
     * one refused over an extension left out stays refused
     *
     * @param list<ExtensionId> $extensionIds
     */
    public function only(array $extensionIds): self
    {
        $linked = self::byId($this->dependencies->neededBy($extensionIds));
        $kept   = self::byId($extensionIds) + $linked;

        return new self(
            $this->listed->only($kept),
            array_intersect_key($this->refused, $kept),
            array_intersect_key($this->declared, $kept),
            array_intersect_key($this->registered, $kept),
            array_intersect_key($this->baselines, $kept),
            $this->dependencies,
            $linked,
        );
    }

    /**
     * the extensions the selection names whose migrations are known
     */
    public function named(): AvailableExtensions
    {
        return $this->listed->without($this->linked);
    }

    /**
     * the extensions a migrate run applies
     */
    public function runnable(): AvailableExtensions
    {
        return $this->listed->without($this->refused);
    }

    /**
     * @param list<ExtensionId> $extensionIds
     *
     * @return array<string, true>
     */
    private static function byId(array $extensionIds): array
    {
        $byId = [];

        foreach ($extensionIds as $extensionId) {
            $byId[$extensionId->value] = true;
        }

        return $byId;
    }
}
