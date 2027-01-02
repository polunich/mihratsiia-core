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
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\SelectedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Removals\UnappliedRemovals;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Result;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Dependencies\Dependency;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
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
 * what the migrations of one migrate run wait for, on each of its targets:
 * a dependency is met by the migration applied on the target
 * or on one above it.
 * a removed migration, declared so by its extension
 * or marked so by a row of any target, is met by what the extension ships
 * in its place, once nothing of that is outstanding there:
 * on a target it was applied on, on one that skipped it,
 * and on one that never had it
 *
 * @internal
 */
final readonly class UnmetDependencies
{
    /**
     * @param NetworkId $networkId the network of the run
     * @param Conditions|null $conditions those of the needed migrations
     *                                    (`asking()`), null while the run
     *                                    may still take one
     */
    public function __construct(
        private SelectedExtensions $extensions,
        private KnownRows $rows,
        private Presences $presences,
        private Entries $entries,
        private UnappliedRemovals $unappliedRemovals,
        private NetworkId $networkId,
        private ?Conditions $conditions = null,
    ) {}

    /**
     * the same once the run takes nothing more:
     * a needed migration that is left is asked whether it would be skipped,
     * as one that never runs holds nothing back
     */
    public function asking(Conditions $conditions): self
    {
        return new self(
            $this->extensions,
            $this->rows,
            $this->presences,
            $this->entries,
            $this->unappliedRemovals,
            $this->networkId,
            $conditions,
        );
    }

    /**
     * the first one the migration waits for, null where it waits for none:
     * one no run over the target can meet before one it may
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when a listener of an event throws
     */
    public function first(
        MigrationId $dependent,
        Target $target,
    ): ?UnmetDependency {
        $all = $this->all($dependent, $target);

        return array_find(
            $all,
            static fn(UnmetDependency $unmet): bool => ! $unmet->mayBeMet,
        ) ?? $all[0] ?? null;
    }

    /**
     * every one the migration waits for on the target
     *
     * @return list<UnmetDependency>
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when a listener of an event throws
     */
    public function all(
        MigrationId $dependent,
        Target $target,
    ): array {
        $unmet = [];

        foreach ($this->extensions->dependencies->dependenciesOf($dependent) as $dependency) {
            $one = $this->of($dependency, $target);

            if (null !== $one) {
                $unmet[] = $one;
            }
        }

        return $unmet;
    }

    /**
     * why the dependency is not met on the target, null where it is
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when a listener of an event throws
     */
    public function of(
        Dependency $dependency,
        Target $target,
    ): ?UnmetDependency {
        $needed     = $dependency->needed;
        $id         = $needed->extensionId->value;
        $extension  = $this->extensions->registered[$id] ?? null;
        $migrations = $this->extensions->listed->migrationsOf(
            $needed->extensionId,
        );
        $file = $migrations?->file($needed->migrationName);

        if ($this->isApplied($needed, $target, $file)) {
            return null;
        }

        if (null === $extension) {
            return new UnmetDependency(
                $dependency,
                UnmetDependency::NOT_REGISTERED,
            );
        }

        // the refusal of its extension tells why its files are not known
        if (null === $migrations) {
            return new UnmetDependency(
                $dependency,
                UnmetDependency::NOT_APPLIED,
            );
        }

        if (null === $file) {
            return $this->unmetWithoutFile(
                $dependency,
                $migrations,
                $target,
            );
        }

        return $this->unmetWithFile(
            $dependency,
            $extension,
            $file,
            $target,
        );
    }

    /**
     * whether the needed migration is applied on the target
     * or on one above it, as the run left it or a row tells
     *
     * @throws DatabaseException
     */
    private function isApplied(
        MigrationId $needed,
        Target $target,
        ?MigrationFile $file,
    ): bool {
        foreach ($target->fromAbove($this->networkId) as $place) {
            $id = new EntryId($needed, $place);

            if (
                Result::Applied === $this->rows->result($id)
                || $this->isToldApplied($this->rows->row($id), $file, $place)
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * whether the row shows the migration applied on its target:
     * a row marked deleted does too where the file is gone,
     * and none does where the file changed since it was applied
     *
     * @throws DatabaseException
     */
    private function isToldApplied(
        ?Entry $row,
        ?MigrationFile $file,
        Target $place,
    ): bool {
        if (null === $row) {
            return false;
        }

        if (null === $file) {
            return $row->state->isApplied() || $row->isDeletedAfterApplied();
        }

        $isOutdated = $file->targetKind === $place->kind()
            && $this->rows->status($file, $place)->isOutdated();

        return $row->state->isApplied() && ! $isOutdated;
    }

    /**
     * why a needed migration that has its file and is not applied
     * holds the dependent one back; null where it does not
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when a listener of an event throws
     */
    private function unmetWithFile(
        Dependency $dependency,
        Extension $extension,
        MigrationFile $file,
        Target $target,
    ): ?UnmetDependency {
        $place = array_find(
            $target->fromAbove($this->networkId),
            static fn(Target $other): bool
                => $other->kind() === $file->targetKind,
        );

        if (null === $place) {
            return new UnmetDependency(
                $dependency,
                UnmetDependency::ON_NARROWER_TARGET,
            );
        }

        if (! $extension->isActiveOn($place, $this->presences)) {
            return self::unmetWhereRequired(
                $dependency,
                UnmetDependency::NOT_REGISTERED,
            );
        }

        $result = $this->rows->result(new EntryId($file->id(), $place));

        if (
            Result::Skipped === $result
            || true === $this->conditions?->hasUnmetCondition($file, $place)
        ) {
            return self::unmetWhereRequired(
                $dependency,
                UnmetDependency::SKIPPED,
            );
        }

        return new UnmetDependency(
            $dependency,
            UnmetDependency::NOT_APPLIED,
            mayBeMet: $this->mayTake($file, $place, $target)
                && ! isset($this->extensions->refused[$extension->id->value]),
        );
    }

    /**
     * why a needed migration that lost its file and was not applied
     * holds the dependent one back;
     * null where what its extension ships stands in for it
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when a listener of an event throws
     */
    private function unmetWithoutFile(
        Dependency $dependency,
        AvailableMigrations $migrations,
        Target $target,
    ): ?UnmetDependency {
        $needed  = $dependency->needed;
        $name    = $needed->migrationName;
        $removed = $migrations->extension->declarations->removed;
        $places  = $target->fromAbove($this->networkId);

        if ($removed->names($name)) {
            $isBelow = ! array_any(
                $places,
                static fn(Target $place): bool
                    => null !== $removed->version($place->kind(), $name),
            );

            if ($isBelow) {
                return new UnmetDependency(
                    $dependency,
                    UnmetDependency::ON_NARROWER_TARGET,
                );
            }
        } elseif (! $this->entries->isRemoved($needed)) {
            return new UnmetDependency(
                $dependency,
                UnmetDependency::WITHOUT_FILE,
            );
        }

        if ($this->isLeftHalfDone($needed, $places)) {
            return new UnmetDependency(
                $dependency,
                UnmetDependency::WITHOUT_FILE,
            );
        }

        // what the extension ships before the dependent one ran before it
        if ($needed->extensionId->equals($dependency->dependent->extensionId)) {
            return null;
        }

        return $this->unmetByStandIn(
            $dependency,
            $migrations,
            $target,
        );
    }

    /**
     * why what the extension ships does not stand in yet
     * for the migration it removed:
     * the extension is not active on the target, it is refused,
     * it jumped over a migration, or something of it is outstanding
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when a listener of an event throws
     */
    private function unmetByStandIn(
        Dependency $dependency,
        AvailableMigrations $migrations,
        Target $target,
    ): ?UnmetDependency {
        $extension = $migrations->extension;

        if (! $extension->isActiveOn($target, $this->presences)) {
            return self::unmetWhereRequired(
                $dependency,
                UnmetDependency::NOT_REGISTERED,
            );
        }

        if (isset($this->extensions->refused[$extension->id->value])) {
            return new UnmetDependency(
                $dependency,
                UnmetDependency::NOT_APPLIED,
            );
        }

        foreach ($target->fromAbove($this->networkId) as $place) {
            $unapplied = $this->unappliedRemovals->reasonOn(
                $extension,
                $place,
                $this->rows->of($extension->id, $place),
            );

            if (null !== $unapplied) {
                return new UnmetDependency(
                    $dependency,
                    UnmetDependency::NOT_APPLIED,
                );
            }

            foreach ($migrations->files($place->kind()) as $file) {
                if ($this->isOutstanding($file, $place)) {
                    return new UnmetDependency(
                        $dependency,
                        UnmetDependency::NOT_APPLIED,
                        mayBeMet: $this->mayTake($file, $place, $target),
                    );
                }
            }
        }

        return null;
    }

    /**
     * whether a run may take the migration of the place
     * as it goes over the target
     */
    private function mayTake(
        MigrationFile $file,
        Target $place,
        Target $target,
    ): bool {
        return $place->kind() === $target->kind()
            && ! $this->rows->isPassedOver(new EntryId($file->id(), $place));
    }

    /**
     * @throws DatabaseException
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when a listener of an event throws
     */
    private function isOutstanding(
        MigrationFile $file,
        Target $place,
    ): bool {
        $result = $this->rows->result(new EntryId($file->id(), $place));

        if (Result::Applied === $result || Result::Skipped === $result) {
            return false;
        }

        return $this->rows->status($file, $place)->isConsidered()
            && true !== $this->conditions?->hasUnmetCondition($file, $place);
    }

    /**
     * whether the migration was paused between two of its steps
     * and then marked deleted
     *
     * @param non-empty-list<Target> $places
     *
     * @throws DatabaseException
     */
    private function isLeftHalfDone(MigrationId $needed, array $places): bool
    {
        foreach ($places as $place) {
            $row = $this->rows->row(new EntryId($needed, $place));

            if (null !== $row && $row->isDeletedBetweenSteps()) {
                return true;
            }
        }

        return false;
    }

    /**
     * the reason, null where it frees the dependent migration:
     * one that waits because another extension asked it to
     * waits for nothing that is not going to run
     */
    private static function unmetWhereRequired(
        Dependency $dependency,
        string $code,
    ): ?UnmetDependency {
        return $dependency->isRequired
            ? new UnmetDependency($dependency, $code)
            : null;
    }
}
