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

use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\LeftToOperator;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\RefusedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\SelectedExtensions;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\AvailableExtensions;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;

/**
 * the walk of one migrate run over its targets, one at a time (`TargetWalk`),
 * and what waits as it ends.
 * the targets above the sites come first:
 * an extension stopped or left waiting on one of them
 * is so on every target after it,
 * and one stopped or left waiting on a site is so on that site alone.
 * a run that names extensions takes, of those its migrations wait for,
 * the migrations needed alone (`DemandedMigrations`).
 * a run nobody asked for passes over the manual migrations,
 * and leaves an extension it may not take to an operator (`LeftToOperator`),
 * which holds back those that run after it
 *
 * @internal
 */
final class RunWalk
{
    /**
     * @var array<array-key, true> the extensions a failure stopped
     *                             above the sites, by id
     */
    private array $stopped = [];

    /**
     * @var array<array-key, true> the extensions with a migration left
     *                             above the sites, by id
     */
    private array $left = [];

    /**
     * @var array<array-key, true> those of `$left` that the run leaves
     *                             to an operator, by id
     */
    private array $withOperator = [];

    /**
     * @var list<Refusal> in the order found, one target after the other
     */
    private array $refusals = [];

    /**
     * @var array<array-key, Refusal> by the id of each extension that waits,
     *                                the refusal that tells why
     */
    private array $refusalsOfWaiting = [];

    /**
     * @var array<array-key, true> the extensions a migration waits for, by id
     */
    private array $waitedFor = [];

    private bool $isOver = false;

    public function __construct(
        private readonly WalkedRun $run,
        public readonly SelectedExtensions $extensions,
        public readonly KnownRows $rows,
        private readonly UnmetDependencies $dependencies,
        private readonly DemandedMigrations $demanded,
        private readonly LeftToOperator $leftToOperator,
    ) {}

    /**
     * takes the migrations of the extensions on the target
     *
     * @param AvailableExtensions $runnable those active there
     *                                      that nothing refuses
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when a listener of an event throws
     */
    public function over(Target $target, AvailableExtensions $runnable): void
    {
        $extensions   = [];
        $files        = [];
        $withOperator = $this->withOperator;

        foreach ($runnable as $id => $available) {
            $considered = $this->rows->considered($available, $target);

            if (isset($this->extensions->linked[$id])) {
                $considered = $this->demanded->among($considered, $target);
            }

            $taken = $this->taken($available->extension, $considered, $target);

            if (null === $taken) {
                $withOperator[$id] = true;
            }

            $considered = $taken ?? $considered;

            // an extension the run does not name is not begun for nothing
            if (
                [] !== $considered
                || ! isset($this->extensions->linked[$id])
            ) {
                $extensions[$id] = $available->extension;
                $files[$id]      = $considered;
            }
        }

        $walk = new TargetWalk(
            $this->run,
            $this->dependencies,
            $this->rows,
            $target,
            $extensions,
            $files,
            $this->stopped,
            $this->left + $withOperator,
        );

        $isWhole = $walk->walk();

        $this->isOver = $this->isOver || ! $isWhole;

        $this->holdBack($walk, $files, $target, $withOperator);

        if (! $target->isSite()) {
            $this->stopped      = $walk->stopped();
            $this->left         = $walk->left();
            $this->withOperator = $withOperator;
        }
    }

    /**
     * the migrations that wait, and the extensions that run after theirs.
     * a run whose time was over tells none: the next one goes on
     *
     * @return list<Refusal>
     */
    public function refusals(): array
    {
        return $this->isOver ? [] : Refusal::distinct($this->refusals);
    }

    /**
     * those of the refusals that hold a migration back on a target
     * of the kinds of the given ones
     *
     * @param list<Target> $targets
     *
     * @return list<Refusal>
     */
    public function refusalsOn(array $targets): array
    {
        $kinds = array_map(
            static fn(Target $target): TargetKind => $target->kind(),
            $targets,
        );

        $refusals = [];

        foreach ($this->refusals() as $refusal) {
            foreach ($refusal->targetKinds as $kind) {
                if (in_array($kind, $kinds, true)) {
                    $refusals[] = $refusal;

                    break;
                }
            }
        }

        return $refusals;
    }

    /**
     * the extensions whose migrations those of the refusals wait for
     *
     * @return array<array-key, true> by id
     */
    public function waitedFor(): array
    {
        return $this->isOver ? [] : $this->waitedFor;
    }

    /**
     * the migrations of the extension that the run takes on the target,
     * those it passes over left out; null where it leaves the extension there
     * to an operator
     *
     * @param list<MigrationFile> $considered
     *
     * @return list<MigrationFile>|null in the order given
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when a listener of an event throws
     */
    private function taken(
        Extension $extension,
        array $considered,
        Target $target,
    ): ?array {
        $taken = [];

        foreach ($considered as $file) {
            if ($this->isHeld($file, $target)) {
                return null;
            }

            if ($this->leftToOperator->passesOver($extension, $file)) {
                $this->rows->passOver(new EntryId($file->id(), $target));

                continue;
            }

            $taken[] = $file;
        }

        if (! $this->leftToOperator->includes($extension)) {
            return $taken;
        }

        foreach ($taken as $file) {
            if (! $this->run->hasUnmetCondition($file, $target)) {
                return null;
            }
        }

        return $taken;
    }

    /**
     * whether the migration stands where its extension waits for an operator;
     * its condition is asked where that alone decides
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when a listener of an event throws
     */
    private function isHeld(MigrationFile $file, Target $target): bool
    {
        $status = $this->rows->status($file, $target);

        if (! $this->leftToOperator->holdsAt($status->state())) {
            return false;
        }

        return ! $this->run->hasUnmetCondition($file, $target)
            || $this->leftToOperator->holdsAt($status->skipped()->state());
    }

    /**
     * takes in what the walk over the target left behind
     *
     * @param array<array-key, list<mixed>> $files by extension id, what the run
     *                                             had to take on the target
     * @param array<array-key, true> $withOperator the extensions left
     *                                             to an operator there
     *                                             or above, by id
     */
    private function holdBack(
        TargetWalk $walk,
        array $files,
        Target $target,
        array $withOperator,
    ): void {
        $kind = $target->kind();

        // what waits above the sites holds back what builds on it
        foreach ($this->refusalsOfWaiting as $id => $refusal) {
            if ([] !== ($files[$id] ?? [])) {
                $this->refusals[] = $refusal->holdingBackAlso([$kind]);
            }
        }

        foreach ($walk->waiting() as $unmet) {
            $dependency = $unmet->dependency;

            $this->waitedFor[$dependency->needed->extensionId->value] = true;

            $this->tell(
                $unmet->refusal([$kind]),
                $dependency->dependent->extensionId,
            );
        }

        foreach ($walk->followers() as [$extensionId, $before]) {
            $this->tell(
                Refusal::ofExtension(
                    $extensionId,
                    isset($withOperator[$before->value])
                        ? LeftToOperator::runsAfterLeft($before)
                        : RefusedExtensions::runsAfterRefused($before),
                    [$kind],
                ),
                $extensionId,
            );
        }
    }

    private function tell(Refusal $refusal, ExtensionId $extensionId): void
    {
        $this->refusals[] = $refusal;

        $this->refusalsOfWaiting[$extensionId->value] = $refusal;
    }
}
