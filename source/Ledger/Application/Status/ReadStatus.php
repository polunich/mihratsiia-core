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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Status;

use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\FindEarlyDependents;
use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\KnownRows;
use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\RunWalk;
use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\StartRunWalk;
use Polunich\Mihratsiia\Core\Ledger\Application\Refusals\HeldBackKinds;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\RecordedRows;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\LeftToOperator;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\RefusedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\SelectedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\Selection;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\ServedSites;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Status;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntry;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Presences;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\AvailableExtensions;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Trigger;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;

/**
 * where every selected migration stands,
 * and what a migrate run of the selection would refuse (`RefusedExtensions`).
 * read-only and lenient: it takes no lock,
 * creates no ledger and reports what it cannot read in place of failing,
 * so a fresh or a broken installation can still be looked at.
 * an extension refused over an applied migration, over a removed one
 * or over an extension it runs after, keeps its migrations in the status;
 * a refusal that holds no migration of the selection back is not told.
 * what the run would take is supposed target by target (`SupposedRun`),
 * so a migration that waits for one of another extension
 * is told as the run would leave it.
 * it reads the sites this process serves (`ServedSites`),
 * the ones a migrate run of it would apply.
 * it hashes every applied file, a cost no ordinary request should pay
 *
 * @internal
 */
final readonly class ReadStatus
{
    public function __construct(
        private RefusedExtensions $refusedExtensions,
        private Presences $presences,
        private Entries $entries,
        private ReadTargetStatus $readTargetStatus,
        private StartRunWalk $startRunWalk,
        private FindEarlyDependents $findEarlyDependents,
        private Sites $sites,
        private Networks $networks,
    ) {}

    /**
     * @param Trigger|null $trigger what makes the supposed run start
     *                              where nobody asks for it:
     *                              it takes nothing of what it leaves
     *                              to an operator
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws DatabaseException
     */
    public function __invoke(
        Selection $selection,
        ?Trigger $trigger = null,
    ): Status {
        return $this->among(
            $selection,
            $this->refusedExtensions->among($selection->extensions),
            $trigger,
        );
    }

    /**
     * the status of the selection among extensions read already,
     * so a caller that needs them for more reads the code and the files once
     *
     * @param SelectedExtensions $extensions the extensions of the selection,
     *                                       as `RefusedExtensions::among()`
     *                                       gives them
     * @param Trigger|null $trigger as `__invoke()` takes it
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws DatabaseException
     */
    public function among(
        Selection $selection,
        SelectedExtensions $extensions,
        ?Trigger $trigger = null,
    ): Status {
        $rows = new KnownRows(
            new RecordedRows($this->entries, $extensions->declared),
        );
        $run = new SupposedRun(
            $this->readTargetStatus,
            $rows,
            $extensions->registered,
        );
        $heldBack = new HeldBackKinds($extensions, $this->presences);
        $served   = ServedSites::of($selection, $this->sites, $this->networks);
        $targets  = $selection->targets($this->networks->servedId(), $served);
        $walk     = ($this->startRunWalk)(
            $run,
            $extensions,
            $rows,
            $targets,
            LeftToOperator::byRunOf($trigger),
        );
        $entries = [];

        if (! $selection->includesNetwork) {
            $this->supposeAboveSites($extensions, $rows, $walk, $targets);
        }

        foreach ($targets as $target) {
            $active = $extensions->listed->activeOn(
                $target,
                $this->presences,
            );
            $recorded = $rows->at($target, $active->ids());

            $heldBack->visit($target, $recorded);

            $runnable = $active->without($extensions->refused);
            $refused  = [];

            if ($target->isSite()) {
                $refused = $this->refusedExtensions->ofSite(
                    $target->siteId,
                    $runnable,
                    $recorded,
                );

                $heldBack->refuseOn($target, $refused, $recorded);
            }

            $statuses = ($this->readTargetStatus)(
                $target,
                $active->without($extensions->linked),
                $recorded,
            );

            foreach ($statuses as $status) {
                $status = $this->withEarlyDependents(
                    $status,
                    $extensions,
                    $rows,
                );
                $entries[] = $status;

                $run->know($status);
            }

            $walk->over($target, $runnable->without($refused));
        }

        return new Status(
            $entries,
            [
                ...$heldBack->toldRefusals($walk->waitedFor()),
                ...$walk->refusalsOn($targets),
                ...$served->refusals,
            ],
            $run->takenOn($targets),
        );
    }

    /**
     * the status with the migrations that did not wait for its own,
     * where a run applies that one or has applied it
     *
     * @throws DatabaseException
     */
    private function withEarlyDependents(
        StatusEntry $status,
        SelectedExtensions $extensions,
        KnownRows $rows,
    ): StatusEntry {
        if ($status->hasUnmetCondition) {
            return $status;
        }

        $id = $status->id->migrationId->extensionId->value;

        return $status->withEarlyDependents(
            ($this->findEarlyDependents)(
                $extensions->registered[$id],
                $status->id,
                $rows->row($status->id),
            ),
        );
    }

    /**
     * supposes what a run takes above the sites where the status reads
     * sites alone: their migrations may wait for one of those.
     * nothing above is read where no migration waits for another,
     * or no site has one to consider
     *
     * @param list<Target> $sites
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     */
    private function supposeAboveSites(
        SelectedExtensions $extensions,
        KnownRows $rows,
        RunWalk $walk,
        array $sites,
    ): void {
        $runnable = $extensions->runnable();

        if (
            $extensions->dependencies->isEmpty()
            || ! $this->considersAny($runnable, $rows, $sites)
        ) {
            return;
        }

        foreach (Target::aboveSites($this->networks->servedId()) as $target) {
            $walk->over($target, $runnable);
        }
    }

    /**
     * whether a run considers a migration of the extensions on a target
     *
     * @param list<Target> $targets
     *
     * @throws DatabaseException
     */
    private function considersAny(
        AvailableExtensions $extensions,
        KnownRows $rows,
        array $targets,
    ): bool {
        foreach ($targets as $target) {
            $active = $extensions->activeOn($target, $this->presences);

            foreach ($active as $migrations) {
                if ([] !== $rows->considered($migrations, $target)) {
                    return true;
                }
            }
        }

        return false;
    }
}
