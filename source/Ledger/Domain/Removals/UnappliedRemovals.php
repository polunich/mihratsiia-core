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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Removals;

use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Skips\Skips;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * whether a target jumped over a migration that an extension removed since:
 * the code went from a version before the migration was applied there
 * to one without it. one whose condition did not hold on the target
 * as it was last asked (`Skips`) was not jumped over:
 * the version that shipped it passed over it
 *
 * @internal
 */
final readonly class UnappliedRemovals
{
    /**
     * a removed migration that the target never applied, or not whole:
     * `migration`, `version`, the first one without it
     */
    public const string NOT_APPLIED = Area::NAMESPACE_NAME
        . '/removed migration not applied';

    public function __construct(
        private Skips $skips,
    ) {}

    /**
     * the reason an extension that jumped over migrations is refused
     * on the target, null where it jumped over none. of several it names
     * the one removed first, which the code to go back to still ships
     *
     * @param array<string, Entry> $rows the rows of the extension
     *                                   on the target, by migration name
     *
     * @throws DatabaseException
     */
    public function reasonOn(
        Extension $extension,
        Target $target,
        array $rows,
    ): ?Reason {
        $versions = RemovalsOnTarget::of(
            $extension,
            $target,
            $rows,
        )->unappliedVersions;

        // the skips are read only where a migration may have been jumped over
        if ([] === $versions) {
            return null;
        }

        $id       = $extension->id;
        $skipped  = $this->skips->at($target, [$id])[$id->value] ?? [];
        $versions = array_diff_key($versions, $skipped);

        uasort(
            $versions,
            static fn(string $one, string $other): int
                => version_compare($one, $other),
        );

        $name = array_key_first($versions);

        return null === $name
            ? null
            : self::reason($name, $versions[$name]);
    }

    /**
     * @param string $version the first version without the migration
     */
    public static function reason(string $migrationName, string $version): Reason
    {
        return new Reason(
            self::NOT_APPLIED,
            ['migration' => $migrationName, 'version' => $version],
        );
    }
}
