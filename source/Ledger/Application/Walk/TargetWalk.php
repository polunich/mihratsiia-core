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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Walk;

use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\KnownRows;
use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\UnmetDependencies;
use Polunich\Mihratsiia\Core\Ledger\Domain\Dependencies\UnmetDependency;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Result;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;

/**
 * the order in which a migrate run takes the migrations of one target:
 * the extensions in run order, the migrations of each in name order.
 * at one that waits for another (`UnmetDependencies`) its extension stops,
 * and so do those that run after it, while the others go on;
 * round after round it is taken up again, as long as a round took something.
 * after a round that took nothing the run order gives way
 * where it alone holds a needed migration back:
 * that one is taken, with those before it in its extension, and no more.
 * an extension stops before a batched migration that the run leaves
 * (`TakenMigrations::stopBefore()`) as it does at one that waits.
 * a failed migration stops its extension
 * and those that run after it for good
 *
 * @internal
 */
final class TargetWalk
{
    /**
     * @var array<array-key, int> by extension id, the position
     *                            of the next migration to take
     */
    private array $positions = [];

    /**
     * @var array<array-key, true> the extensions reached, by id
     */
    private array $begun = [];

    /**
     * @var array<array-key, UnmetDependency> by the id of each extension
     *                                        whose next migration waits,
     *                                        in run order
     */
    private array $waiting = [];

    /**
     * @var array<array-key, ExtensionId> by the id of each extension
     *                                    the run order holds back,
     *                                    the one it runs after
     */
    private array $followers = [];

    /**
     * @var array<array-key, ExtensionId> by id, the extensions whose next
     *                                    migration is a batched one
     *                                    that the run leaves
     */
    private array $leftBatched = [];

    /**
     * @param array<array-key, Extension> $extensions by id, in run order,
     *                                                those the run takes
     *                                                on the target
     * @param array<
     *     array-key,
     *     list<MigrationFile>,
     * > $files the migrations to take, by extension id, each list in name order
     * @param array<array-key, true> $stopped the extensions a failure stopped
     *                                        on a target above, by id
     * @param array<array-key, true> $left the extensions with a migration left
     *                                     on a target above, by id:
     *                                     none of theirs on this one is taken,
     *                                     as it builds on what is left
     */
    public function __construct(
        private readonly WalkedRun $run,
        private readonly UnmetDependencies $dependencies,
        private readonly KnownRows $rows,
        private readonly Target $target,
        private readonly array $extensions,
        private readonly array $files,
        private array $stopped,
        private readonly array $left,
        private readonly TakenMigrations $takenMigrations,
    ) {}

    /**
     * @return bool whether everything that may be taken was taken
     *              before the time was over
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when a listener of an event throws
     */
    public function walk(): bool
    {
        do {
            $progress = $this->takeRound();

            if (WalkProgress::Stalled === $progress) {
                $progress = $this->takeHeldBack();
            }
        } while (WalkProgress::Advanced === $progress);

        if (WalkProgress::OutOfTime === $progress) {
            return false;
        }

        $this->waiting = array_map($this->told(...), $this->waiting);

        return true;
    }

    /**
     * the extensions a failure stopped, those given among them
     *
     * @return array<array-key, true> by id
     */
    public function stopped(): array
    {
        return $this->stopped;
    }

    /**
     * the extensions with a migration left, on this target or above it
     *
     * @return array<array-key, true> by id
     */
    public function left(): array
    {
        $left = $this->left;

        foreach ($this->extensions as $id => $extension) {
            if ($this->hasNext($extension->id)) {
                $left[$id] = true;
            }
        }

        return $left;
    }

    /**
     * the extensions whose next migration is a batched one that the run left
     *
     * @return array<array-key, ExtensionId> by id
     */
    public function leftBatched(): array
    {
        return $this->leftBatched;
    }

    /**
     * what the next migration of each extension waits for
     *
     * @return list<UnmetDependency> in run order
     */
    public function waiting(): array
    {
        return array_values($this->waiting);
    }

    /**
     * the extensions with migrations on the target
     * that the run order alone holds back
     *
     * @return list<array{ExtensionId, ExtensionId}> each with the one
     *                                               it runs after, in run order
     */
    public function followers(): array
    {
        $followers = [];

        foreach ($this->followers as $id => $before) {
            $extensionId = $this->extensions[$id]->id;

            if ($this->hasNext($extensionId)) {
                $followers[] = [$extensionId, $before];
            }
        }

        return $followers;
    }

    /**
     * @throws DatabaseException
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     */
    private function takeRound(): WalkProgress
    {
        $progress          = WalkProgress::Stalled;
        $this->waiting     = [];
        $this->followers   = [];
        $this->leftBatched = [];

        foreach ($this->extensions as $id => $extension) {
            if ($this->isStopped($extension)) {
                $this->stopped[$id] = true;

                continue;
            }

            if (isset($this->left[$id])) {
                continue;
            }

            $before = array_find($extension->after, $this->holdsBack(...));

            if (null !== $before) {
                $this->followers[$id] = $before;

                continue;
            }

            $ofExtension = $this->takeOf($extension);

            if (WalkProgress::OutOfTime === $ofExtension) {
                return $ofExtension;
            }

            if (WalkProgress::Advanced === $ofExtension) {
                $progress = $ofExtension;
            }
        }

        return $progress;
    }

    /**
     * takes the migrations of the extension up to one that waits, fails
     * or is left
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     */
    private function takeOf(Extension $extension): WalkProgress
    {
        $progress = WalkProgress::Stalled;

        $this->begin($extension);

        while ($this->mayBeTaken($extension->id)) {
            if ($this->stopsBeforeNext($extension->id)) {
                $this->leftBatched[$extension->id->value] = $extension->id;

                return $progress;
            }

            $unmet = $this->unmet($extension->id);

            if (null !== $unmet) {
                $this->waiting[$extension->id->value] = $unmet;

                return $progress;
            }

            $progress = $this->take($extension->id);

            if (WalkProgress::OutOfTime === $progress) {
                return $progress;
            }
        }

        return $progress;
    }

    /**
     * takes one migration that the run order alone holds back
     * and another waits for, or one that waited for a migration
     * no run takes any more: the condition of that one does not hold
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     */
    private function takeHeldBack(): WalkProgress
    {
        foreach ($this->waiting as $unmet) {
            $extensionId = $this->releasable($unmet);

            if (null !== $extensionId) {
                $this->begin($this->extensions[$extensionId->value]);

                return $this->take($extensionId);
            }
        }

        foreach ($this->waiting as $id => $unmet) {
            $still = $this->dependencies->asking($this->run)->first(
                $unmet->dependency->dependent,
                $this->target,
            );

            if (null === $still) {
                return $this->take($unmet->dependency->dependent->extensionId);
            }

            $this->waiting[$id] = $still;
        }

        return WalkProgress::Stalled;
    }

    /**
     * the extension that the run order alone holds back
     * and whose next migration leads to what is waited for,
     * null where there is none
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     */
    private function releasable(UnmetDependency $unmet): ?ExtensionId
    {
        $chain = array_values($this->chain($unmet));
        $last  = $chain[count($chain) - 1] ?? null;

        if (
            null === $last
            || $this->stopsBeforeNext($last)
            || null !== $this->unmet($last)
        ) {
            return null;
        }

        return $last;
    }

    /**
     * marks a dependency by which a migration waits,
     * through others, for itself
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     */
    private function told(UnmetDependency $unmet): UnmetDependency
    {
        $id = $unmet->dependency->dependent->extensionId->value;

        return isset($this->chain($unmet)[$id]) ? $unmet->inCycle() : $unmet;
    }

    /**
     * the extensions through which a migration waits, each once:
     * that of the migration it waits for,
     * that of the one which the next migration of that extension waits for,
     * and so on, as long as the run may still take from them
     *
     * @return array<array-key, ExtensionId> by id
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     */
    private function chain(UnmetDependency $unmet): array
    {
        $chain = [];
        $next  = $unmet;

        while (null !== $next && $next->mayBeMet) {
            $extensionId = $next->dependency->needed->extensionId;
            $id          = $extensionId->value;

            if (isset($chain[$id]) || ! $this->mayBeTaken($extensionId)) {
                break;
            }

            $chain[$id] = $extensionId;

            // read again only where the round did not come to it
            $next = $this->waiting[$id] ?? $this->unmet($extensionId);
        }

        return $chain;
    }

    /**
     * what the next migration of the extension waits for:
     * nothing where its condition does not hold,
     * since a skipped migration needs nothing
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     */
    private function unmet(ExtensionId $extensionId): ?UnmetDependency
    {
        $file = $this->next($extensionId);

        if (null === $file) {
            return null;
        }

        $unmet = $this->dependencies->first($file->id(), $this->target);

        if (
            null !== $unmet
            && $this->run->hasUnmetCondition($file, $this->target)
        ) {
            return null;
        }

        return $unmet;
    }

    /**
     * whether the next migration of the extension is a batched one
     * that the run leaves
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     */
    private function stopsBeforeNext(ExtensionId $extensionId): bool
    {
        $file = $this->next($extensionId);

        return null !== $file
            && $this->takenMigrations->stopBefore($file, $this->target);
    }

    /**
     * @throws DatabaseException
     */
    private function begin(Extension $extension): void
    {
        if (! isset($this->begun[$extension->id->value])) {
            $this->begun[$extension->id->value] = true;

            $this->run->begin($extension, $this->target);
        }
    }

    /**
     * takes the next migration of the extension
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     */
    private function take(ExtensionId $extensionId): WalkProgress
    {
        $id   = $extensionId->value;
        $file = $this->next($extensionId);

        if (null === $file) {
            return WalkProgress::Stalled;
        }

        $result = $this->run->take($file, $this->target);

        if (null !== $result) {
            $this->rows->add(new EntryId($file->id(), $this->target), $result);
        }

        if (null === $result || Result::Paused === $result) {
            return WalkProgress::OutOfTime;
        }

        if (Result::Failed === $result) {
            $this->stopped[$id] = true;
        } else {
            $this->positions[$id] = ($this->positions[$id] ?? 0) + 1;
        }

        return WalkProgress::Advanced;
    }

    /**
     * the next migration of the extension to take, null where none is left
     */
    private function next(ExtensionId $extensionId): ?MigrationFile
    {
        $id = $extensionId->value;

        return $this->files[$id][$this->positions[$id] ?? 0] ?? null;
    }

    private function hasNext(ExtensionId $extensionId): bool
    {
        return null !== $this->next($extensionId);
    }

    /**
     * whether the extension has a migration left on the target
     * that the run may take
     */
    private function mayBeTaken(ExtensionId $extensionId): bool
    {
        return $this->hasNext($extensionId)
            && ! isset($this->stopped[$extensionId->value])
            && ! isset($this->left[$extensionId->value]);
    }

    /**
     * whether the extension failed, or runs after one that did
     */
    private function isStopped(Extension $extension): bool
    {
        return isset($this->stopped[$extension->id->value])
            || array_any(
                $extension->after,
                fn(ExtensionId $other): bool
                    => isset($this->stopped[$other->value]),
            );
    }

    /**
     * whether the extensions that run after the given one wait:
     * it has a migration left on the target or above it,
     * waits or is held back itself
     */
    private function holdsBack(ExtensionId $extensionId): bool
    {
        $id = $extensionId->value;

        return isset($this->left[$id])
            || isset($this->leftBatched[$id])
            || isset($this->waiting[$id])
            || isset($this->followers[$id]);
    }
}
