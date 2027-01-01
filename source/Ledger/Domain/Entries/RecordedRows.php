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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Entries;

use LogicException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;

/**
 * @internal the rows of the ledger that stand for extensions on a target,
 *           read as if every baseline were recorded:
 *           where the baseline of an extension stands in for its rows
 *           and the target has none of it, the entries the baseline declares,
 *           so an extension that moved here does not look all pending
 *           before its first migrate run records them
 */
final readonly class RecordedRows
{
    /**
     * @param array<string, DeclaredEntries> $declared by extension id,
     *                                                 the entries
     *                                                 of each baseline
     *                                                 not recorded yet
     */
    public function __construct(
        private Entries $entries,
        private array $declared = [],
    ) {}

    /**
     * @param list<ExtensionId> $extensionIds
     *
     * @return array<string, array<string, Entry>> by extension id,
     *                                             then by migration name
     *
     * @throws LogicException when the target is a site that a baseline
     *                        not recorded yet was not read for
     * @throws DatabaseException
     */
    public function at(Target $target, array $extensionIds): array
    {
        $rows = $this->entries->at($target, $extensionIds);

        foreach ($extensionIds as $extensionId) {
            $declared = $this->declared[$extensionId->value] ?? null;

            if (null !== $declared) {
                $rows[$extensionId->value] ??= $declared->at($target);
            }
        }

        return $rows;
    }
}
