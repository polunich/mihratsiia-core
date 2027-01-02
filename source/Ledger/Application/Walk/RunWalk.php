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

use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\DemandedMigrations;
use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\KnownRows;
use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\UnmetDependencies;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\RunScope;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\RefusedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\SelectedExtensions;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\AvailableExtensions;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\AvailableMigrations;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * the walk of one migrate run over its targets, one at a time (`TargetWalk`),
 * and what waits as it ends.
 * the targets above the sites come first:
 * an extension stopped or left waiting on one of them
 * is so on every target after it,
 * and one stopped or left waiting on a site is so on that site alone.
 * a run that names extensions takes, of those its migrations wait for,
 * the migrations needed alone (`DemandedMigrations`).
 * an extension that the scope of the run leaves (`TakenMigrations`)
 * holds back those that run after it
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
     * @var array<array-key, Reason> by the id of each extension
     *                               that the scope of the run leaves
     *                               above the sites,
     *                               why those that run after it are held back
     */
    private array $leftReasons = [];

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

    private readonly TakenMigrations $takenMigrations;

    public function __construct(
        private readonly WalkedRun $run,
        public readonly SelectedExtensions $extensions,
        public readonly KnownRows $rows,
        private readonly UnmetDependencies $dependencies,
        private readonly DemandedMigrations $demanded,
        private readonly RunScope $scope,
        IsBatched $isBatched,
    ) {
        $this->takenMigrations = new TakenMigrations(
            $scope,
            $rows,
            $isBatched,
            $run->hasUnmetCondition(...),
        );
    }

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
        $extensions  = [];
        $files       = [];
        $leftReasons = $this->leftReasons;

        foreach ($runnable as $id => $available) {
            $extension  = $available->extension;
            $considered = $this->considered($available, $target);

            $this->passOver($extension, $considered, $target);

            $taken = $this->takenMigrations->of(
                $extension,
                $considered,
                $target,
            );

            if (null === $taken) {
                $leftReasons[$id] = RunScope::runsAfterLeft($extension->id);
            }

            $considered = $taken ?? $considered;

            // an extension the run does not name is not begun for nothing
            if (
                [] !== $considered
                || ! isset($this->extensions->linked[$id])
            ) {
                $extensions[$id] = $extension;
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
            $this->left + array_fill_keys(array_keys($leftReasons), true),
            $this->takenMigrations,
        );

        $isWhole = $walk->walk();

        $this->isOver = $this->isOver || ! $isWhole;

        foreach ($walk->leftBatched() as $id => $extensionId) {
            $leftReasons[$id] = RunScope::runsAfterLeftBatched($extensionId);
        }

        $this->holdBack($walk, $files, $target, $leftReasons);

        if (! $target->isSite()) {
            $this->stopped     = $walk->stopped();
            $this->left        = $walk->left();
            $this->leftReasons = $leftReasons;
        }
    }

    /**
     * goes past a target above the sites and takes nothing there.
     * an extension with a migration that the run leaves there
     * is left on every target after it, as `over()` leaves it.
     * what became outstanding there since the run began
     * waits for a later run
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when a listener of an event throws
     */
    public function past(Target $target, AvailableExtensions $runnable): void
    {
        foreach ($runnable as $id => $available) {
            $extension = $available->extension;
            $taken     = $this->takenMigrations->of(
                $extension,
                $this->considered($available, $target),
                $target,
            );

            if (null === $taken) {
                $reason = RunScope::runsAfterLeft($extension->id);
            } elseif ($this->stopsAtFirst($taken, $target)) {
                $reason = RunScope::runsAfterLeftBatched($extension->id);
            } else {
                continue;
            }

            $this->leftReasons[$id] = $reason;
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
     * the migrations of the extension to consider on the target
     *
     * @return list<MigrationFile> in name order
     *
     * @throws DatabaseException
     */
    private function considered(
        AvailableMigrations $available,
        Target $target,
    ): array {
        $considered = $this->rows->considered($available, $target);

        return isset($this->extensions->linked[$available->extension->id->value])
            ? $this->demanded->among($considered, $target)
            : $considered;
    }

    /**
     * marks the migrations that the run passes over as it goes over
     * the target, so it will not free a migration that needs one of them
     *
     * @param list<MigrationFile> $considered
     */
    private function passOver(
        Extension $extension,
        array $considered,
        Target $target,
    ): void {
        foreach ($considered as $file) {
            if ($this->scope->passesOver($extension, $file)) {
                $this->rows->passOver(new EntryId($file->id(), $target));
            }
        }
    }

    /**
     * whether the run stops before the first of the migrations it takes
     *
     * @param list<MigrationFile> $taken
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     */
    private function stopsAtFirst(array $taken, Target $target): bool
    {
        return [] !== $taken
            && $this->takenMigrations->stopBefore($taken[0], $target);
    }

    /**
     * takes in what the walk over the target left behind
     *
     * @param array<array-key, list<mixed>> $files by extension id, what the run
     *                                             had to take on the target
     * @param array<array-key, Reason> $leftReasons by the id of each extension
     *                                              the scope of the run leaves
     *                                              there or above
     */
    private function holdBack(
        TargetWalk $walk,
        array $files,
        Target $target,
        array $leftReasons,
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
                    $leftReasons[$before->value]
                        ?? RefusedExtensions::runsAfterRefused($before),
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
