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

use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\PendingBaseline;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\AvailableMigrations;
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
     * @param array<string, AvailableMigrations> $listed by extension id,
     *                                                   in run order
     * @param array<string, RefusedExtension> $refused by extension id,
     *                                                 in the order refused
     * @param array<
     *     string,
     *     array<string, array<string, Entry>>,
     * > $declared by extension id, the entries of each baseline not recorded
     *             yet, as `Baselines::entriesOf()` gives them
     * @param array<string, Extension> $registered every extension
     *                                             of the selection
     *                                             that the code registers,
     *                                             by its id, in run order
     * @param array<string, PendingBaseline> $baselines by extension id,
     *                                                  what the baseline
     *                                                  of each gave
     *                                                  while it stands
     *                                                  in for its rows
     */
    public function __construct(
        public array $listed,
        public array $refused,
        public array $declared = [],
        public array $registered = [],
        public array $baselines = [],
    ) {}

    /**
     * the extensions of the given ids alone, each as it was taken among
     * the others: one refused over an extension left out stays refused
     *
     * @param list<ExtensionId> $extensionIds
     */
    public function only(array $extensionIds): self
    {
        $kept = [];

        foreach ($extensionIds as $extensionId) {
            $kept[$extensionId->value] = true;
        }

        return new self(
            array_intersect_key($this->listed, $kept),
            array_intersect_key($this->refused, $kept),
            array_intersect_key($this->declared, $kept),
            array_intersect_key($this->registered, $kept),
            array_intersect_key($this->baselines, $kept),
        );
    }

    /**
     * the extensions a migrate run applies, in run order
     *
     * @return array<string, AvailableMigrations> by extension id
     */
    public function runnable(): array
    {
        return array_diff_key($this->listed, $this->refused);
    }
}
