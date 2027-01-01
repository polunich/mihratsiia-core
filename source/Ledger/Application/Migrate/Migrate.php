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

// the message of an exception is plain text, which escaping as HTML would alter
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

namespace Polunich\Mihratsiia\Core\Ledger\Application\Migrate;

use Closure;
use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\KnownRows;
use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\RunWalk;
use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\StartRunWalk;
use Polunich\Mihratsiia\Core\Ledger\Application\Refusals\HeldBackKinds;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunHistory;
use Polunich\Mihratsiia\Core\Ledger\Application\Skips\IsApplicable;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\RecordedRows;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\LeftToOperator;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\RefusedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\SelectedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Removals\RemovalsOnTarget;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Run;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunKind;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\Selection;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\ServedSites;
use Polunich\Mihratsiia\Core\Ledger\Domain\Skips\Skips;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Presences;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\AvailableExtensions;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\InstallationLock;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\Lock;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockWait;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Shared\Domain\Time\Deadline;
use Polunich\Mihratsiia\Core\Shared\Domain\Time\MonotonicClock;
use Polunich\Mihratsiia\Core\Site\Application\NewSites;

/**
 * a migrate run of the selection: applies every outstanding migration of it
 * under the lock of the network, a versioned one once,
 * a repeatable one again whenever its file changed since it was applied
 * on the target, after the versioned ones of its extension there.
 * one whose condition does not hold on the target is skipped (`Skips`),
 * and each run asks it again.
 *
 * before anything runs, the one rule of refusal sorts the extensions
 * (`RefusedExtensions`): the first run of an id records its owner,
 * an extension with a baseline and no ledger row of the network gets
 * its baseline recorded, so the rule covers what its former runner applied,
 * and an extension the rule refuses is not run; the others run.
 * an extension refused on a site alone is not run on that site.
 *
 * what became of the migrations an extension declares removed
 * is recorded on each target before anything of the extension runs there
 * (`RecordRemovals`).
 *
 * the installation comes first and the network after it, since a migration
 * may build on schema shared more widely; then each site this process serves
 * (`ServedSites`) in id order, switched to, with the extensions active there.
 * what one network applied to the installation is applied for the others,
 * so a run that has a migration to consider there also takes the lock
 * of the installation (`InstallationLock`), until it went through it.
 * a failure stops its extension on that target and the extensions that declare
 * it in `after` there; a failure on the installation or on the network stops
 * them on every target after it, a failure on a site on that site alone.
 * other extensions and other sites go on, since a broken site must not hold
 * back the rest of a network.
 * a migration that waits for one of another extension holds back
 * those after it, and is refused where that one was not applied (`RunWalk`).
 * a run nobody asked for leaves some of them to an operator (`LeftToOperator`).
 * past the time limit no migration starts: each extension stops at its next
 * outstanding one, on every target, and the migrate run is not complete.
 *
 * the migrate run is a run of the history:
 * recorded once the checks are done and the locks held, so a registry
 * that cannot be read records none, with an outcome as each migration ends,
 * and finished with its completeness and its refusals (`RunHistory`).
 * a failure of the tables, or a listener of its events that throws,
 * ends it where it stands, its run left running
 *
 * @internal
 */
final readonly class Migrate
{
    public function __construct(
        private RefusedExtensions $refusedExtensions,
        private Presences $presences,
        private Entries $entries,
        private Lock $networkLock,
        private InstallationLock $installationLock,
        private Sites $sites,
        private Networks $networks,
        private NewSites $newSites,
        private StartRunWalk $startRunWalk,
        private ApplyMigration $applyMigration,
        private RecordRemovals $recordRemovals,
        private RecordDependencies $recordDependencies,
        private IsApplicable $isApplicable,
        private RunHistory $history,
        private MonotonicClock $monotonicClock,
    ) {}

    /**
     * @param JobId $jobId the job the migrate run is a step of
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers, or a listener
     *                                 of the migrate run's events throws
     * @throws LockHeldException when another process holds the lock
     *                           past the wait
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    public function __invoke(
        Selection $selection,
        Limits $limits,
        Origin $origin,
        JobId $jobId,
    ): MigrateReport {
        $wait = LockWait::start(
            $this->monotonicClock,
            $limits->lockWaitSeconds,
        );

        return $this->networkLock->take($wait->remainingSeconds())->run(
            fn(): MigrateReport
                => $this->run($selection, $limits, $wait, $origin, $jobId),
        );
    }

    /**
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers, or a listener
     *                                 of the migrate run's events throws
     * @throws LockHeldException when another network holds the lock
     *                           of the installation past the wait
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    private function run(
        Selection $selection,
        Limits $limits,
        LockWait $wait,
        Origin $origin,
        JobId $jobId,
    ): MigrateReport {
        $deadline = Deadline::after(
            $this->monotonicClock,
            $limits->timeLimitSeconds,
        );
        $extensions = $this->refusedExtensions->claim(
            $selection->extensions,
            $wait,
        );
        $served = ServedSites::of(
            $selection,
            $this->sites,
            $this->networks,
            $this->newSites->siteId(),
        );
        $leftToOperator = LeftToOperator::byRunOf($origin->trigger);

        if (
            ! $selection->includesNetwork
            || ! $this->considersInstallation($extensions, $leftToOperator)
        ) {
            return $this->execute(
                $selection,
                $deadline,
                $extensions,
                $served,
                $origin,
                $jobId,
                null,
            );
        }

        return $this->installationLock->runExclusively(
            fn(Closure $release): MigrateReport => $this->execute(
                $selection,
                $deadline,
                $extensions,
                $served,
                $origin,
                $jobId,
                $release,
            ),
            $wait->remainingSeconds(),
        );
    }

    /**
     * @param Closure(): void|null $releaseInstallation as `migrate()` takes it
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when a listener of the migrate
     *                                 run's events throws
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws LockHeldException never: `RunHistory::execute()` declares it,
     *                           and the work takes no lock
     */
    private function execute(
        Selection $selection,
        Deadline $deadline,
        SelectedExtensions $extensions,
        ServedSites $served,
        Origin $origin,
        JobId $jobId,
        ?Closure $releaseInstallation,
    ): MigrateReport {
        return $this->history->execute(
            RunKind::Migrate,
            $origin,
            $jobId,
            null,
            fn(Run $run): MigrateReport => $this->migrate(
                $run,
                $selection,
                $deadline,
                $extensions,
                $served,
                $releaseInstallation,
            ),
        );
    }

    /**
     * whether the run considers a migration of the extensions
     * on the installation (`StatusEntry::isConsidered()`),
     * and does not pass over it, or records there a removed one
     * or what one needs;
     * no row is read where none of them has a migration there
     *
     * @throws DatabaseException
     */
    private function considersInstallation(
        SelectedExtensions $extensions,
        LeftToOperator $leftToOperator,
    ): bool {
        $target    = Target::installation();
        $declaring = $extensions->runnable()->declaring($target->kind());

        if ($declaring->isEmpty()) {
            return false;
        }

        $extensionIds = $declaring->ids();
        $rows         = new KnownRows(new RecordedRows($this->entries));
        $entries      = $rows->at($target, $extensionIds);

        foreach ($declaring as $id => $migrations) {
            $extension = $migrations->extension;
            $removals  = RemovalsOnTarget::of(
                $extension,
                $target,
                $entries[$id],
            );
            $isTaken = array_any(
                $rows->considered($migrations, $target),
                static fn(MigrationFile $file): bool
                    => ! $leftToOperator->passesOver($extension, $file),
            );

            if ($isTaken || $removals->isUnrecorded()) {
                return true;
            }
        }

        return $this->recordDependencies->isOutstanding(
            $target,
            $extensionIds,
            $extensions->dependencies,
            $rows,
        );
    }

    /**
     * the migrate run as a run of the history: the installation,
     * the network, then each site served (`RunWalk`).
     * it gathers what each refused extension holds back (`HeldBackKinds`)
     *
     * @param Closure(): void|null $releaseInstallation lets go of the lock
     *                                                  of the installation,
     *                                                  null
     *                                                  where the run holds none
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when a listener of the migrate
     *                                 run's events throws
     */
    private function migrate(
        Run $run,
        Selection $selection,
        Deadline $deadline,
        SelectedExtensions $extensions,
        ServedSites $served,
        ?Closure $releaseInstallation,
    ): MigrateReport {
        $builder      = new MigrateReportBuilder($run->id);
        $heldBack     = new HeldBackKinds($extensions, $this->presences);
        $rows         = new KnownRows(new RecordedRows($this->entries));
        $rowsAfterRun = new KnownRows(new RecordedRows($this->entries));
        $walk         = ($this->startRunWalk)(
            new AppliedRun(
                $this->applyMigration,
                $this->recordRemovals,
                $this->isApplicable,
                $rows,
                $builder,
                $deadline,
                $extensions->registered,
            ),
            $extensions,
            $rows,
            $selection->targets($this->networks->servedId(), $served),
            LeftToOperator::byRunOf($run->origin->trigger),
        );

        if ($selection->includesNetwork) {
            $this->applyAboveSites($walk, $heldBack, $rowsAfterRun, $releaseInstallation);
        }

        foreach ($served->siteIds as $siteId) {
            $this->sites->switchTo(
                $siteId,
                fn() => $this->applySite($siteId, $walk, $heldBack, $rowsAfterRun),
            );
        }

        return $builder->report([
            ...$heldBack->refusals($walk->waitedFor()),
            ...$walk->refusals(),
            ...$served->refusals,
        ]);
    }

    /**
     * applies what is outstanding on the installation, then on the network.
     * without the lock of the installation the first is left as it is:
     * the run had nothing to consider there as it began,
     * and what another network changed since is of a later run
     *
     * @param KnownRows $rowsAfterRun the rows as the run leaves them,
     *                                those of each target read
     *                                once the run went over it
     * @param Closure(): void|null $releaseInstallation as `migrate()` takes it
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when a listener of the migrate
     *                                 run's events throws
     */
    private function applyAboveSites(
        RunWalk $walk,
        HeldBackKinds $heldBack,
        KnownRows $rowsAfterRun,
        ?Closure $releaseInstallation,
    ): void {
        $installation = Target::installation();
        $network      = Target::network($this->networks->servedId());
        $runnable     = $walk->extensions->runnable();
        $extensionIds = $runnable->ids();

        $this->visit($heldBack, $installation);

        // the rows of a target are read ahead,
        // for all the extensions by one query
        if (null !== $releaseInstallation) {
            $walk->rows->at($installation, $extensionIds);
            $this->goOver($installation, $runnable, $walk, $rowsAfterRun);

            $releaseInstallation();
        }

        $this->visit($heldBack, $network);
        $walk->rows->at($network, $extensionIds);
        $this->goOver($network, $runnable, $walk, $rowsAfterRun);
    }

    /**
     * applies what is outstanding on the site of the extensions active there,
     * those refused on the site alone left out
     *
     * @param KnownRows $rowsAfterRun as `applyAboveSites()` takes it
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when a listener of the migrate
     *                                 run's events throws
     */
    private function applySite(
        SiteId $siteId,
        RunWalk $walk,
        HeldBackKinds $heldBack,
        KnownRows $rowsAfterRun,
    ): void {
        $target = Target::site($siteId);
        $active = $walk->extensions->runnable()->activeOn(
            $target,
            $this->presences,
        );

        $recorded = $walk->rows->at($target, $active->ids());
        $refused  = $this->refusedExtensions->ofSite(
            $siteId,
            $active,
            $recorded,
        );

        $this->visit($heldBack, $target);
        $heldBack->refuseOn($target, $refused, $recorded);
        $this->goOver(
            $target,
            $active->without($refused),
            $walk,
            $rowsAfterRun,
        );
    }

    /**
     * applies what is outstanding on the target, then records what each
     * migration applied there needs
     *
     * @param AvailableExtensions $extensions those to go over
     * @param KnownRows $rowsAfterRun as `applyAboveSites()` takes it
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when a listener of the migrate
     *                                 run's events throws
     */
    private function goOver(
        Target $target,
        AvailableExtensions $extensions,
        RunWalk $walk,
        KnownRows $rowsAfterRun,
    ): void {
        $walk->over($target, $extensions);

        ($this->recordDependencies)(
            $target,
            $extensions->ids(),
            $walk->extensions->dependencies,
            $rowsAfterRun,
        );
    }

    /**
     * lets the refused extensions tell what they hold back on the target,
     * before the run changes a row there; it reads the rows of those alone
     * that have not told the target's kind yet
     *
     * @throws DatabaseException
     */
    private function visit(HeldBackKinds $heldBack, Target $target): void
    {
        $unsettled = $heldBack->unsettled($target);

        $heldBack->visit(
            $target,
            [] === $unsettled ? [] : $this->entries->at($target, $unsettled),
        );
    }
}
