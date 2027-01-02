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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Dependencies;

use Polunich\Mihratsiia\Core\Ledger\Domain\Dependencies\UnmetDependency;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\SelectedExtensions;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Presences;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\AvailableMigrations;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\NetworkId;

/**
 * the migrations a run takes of the extensions its selection does not name:
 * those that a migration of a named one waits for,
 * each with the ones before it in its extension
 *
 * @internal
 */
final class DemandedMigrations
{
    /**
     * @var array<string, true> by the key of the row (`EntryId::key()`)
     */
    private array $demanded = [];

    public function __construct(
        private readonly Conditions $conditions,
        private readonly UnmetDependencies $dependencies,
        private readonly KnownRows $rows,
        private readonly Presences $presences,
        private readonly SelectedExtensions $extensions,
        private readonly NetworkId $networkId,
    ) {}

    /**
     * takes in what the named extensions wait for on the target:
     * nothing for a migration that waits for one no run can apply
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when a listener of an event throws
     */
    public function gather(Target $target): void
    {
        if ([] === $this->extensions->linked) {
            return;
        }

        $named = $this->extensions->runnable()
            ->without($this->extensions->linked);

        foreach ($named as $migrations) {
            foreach ($this->considered($migrations, $target) as $file) {
                $this->demandNeededBy($file, $target);
            }
        }
    }

    /**
     * those of the migrations that a named extension waits for
     *
     * @param list<MigrationFile> $files
     *
     * @return list<MigrationFile> in the order given
     */
    public function among(array $files, Target $target): array
    {
        $demanded = [];

        foreach ($files as $file) {
            if (isset($this->demanded[new EntryId($file->id(), $target)->key()])) {
                $demanded[] = $file;
            }
        }

        return $demanded;
    }

    /**
     * @throws DatabaseException
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     */
    private function demandNeededBy(MigrationFile $file, Target $target): void
    {
        $all = $this->dependencies->all($file->id(), $target);

        $isHopeless = array_any(
            $all,
            static fn(UnmetDependency $unmet): bool
                => UnmetDependency::NOT_APPLIED !== $unmet->code,
        );

        if (
            [] === $all
            || $isHopeless
            || $this->conditions->hasUnmetCondition($file, $target)
        ) {
            return;
        }

        foreach ($all as $unmet) {
            $this->demand($unmet->dependency->needed, $target);
        }
    }

    /**
     * the needed migration and those its extension runs before it,
     * all of them where the extension ships it no more
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     */
    private function demand(MigrationId $needed, Target $target): void
    {
        $migrations = $this->extensions->runnable()
            ->migrationsOf($needed->extensionId);

        if (null === $migrations) {
            return;
        }

        foreach ($target->fromAbove($this->networkId) as $place) {
            foreach ($this->considered($migrations, $place) as $file) {
                $key = new EntryId($file->id(), $place)->key();

                if (! isset($this->demanded[$key])) {
                    $this->demanded[$key] = true;

                    $this->demandNeededBy($file, $place);
                }

                if ($file->name->equals($needed->migrationName)) {
                    return;
                }
            }
        }
    }

    /**
     * the migrations of the extension that a run considers on the target
     *
     * @return list<MigrationFile> in name order
     *
     * @throws DatabaseException
     */
    private function considered(
        AvailableMigrations $migrations,
        Target $target,
    ): array {
        return $migrations->extension->isActiveOn($target, $this->presences)
            ? $this->rows->considered($migrations, $target)
            : [];
    }
}
