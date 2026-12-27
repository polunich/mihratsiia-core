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
use Generator;
use Polunich\Mihratsiia\Core\Ledger\Application\Refusals\HeldBackKinds;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\CallMigration;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunHistory;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Attempt;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\CursorTooLongException;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Events\MigrationApplied;
use Polunich\Mihratsiia\Core\Ledger\Domain\Events\MigrationFailed;
use Polunich\Mihratsiia\Core\Ledger\Domain\Events\MigrationPaused;
use Polunich\Mihratsiia\Core\Ledger\Domain\Events\MigrationSkipped;
use Polunich\Mihratsiia\Core\Ledger\Domain\Events\MigrationStarted;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\RefusedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\SelectedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\ErrorDescription;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Outcome;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Result;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Run;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunKind;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\Selection;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\ServedSites;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntry;
use Polunich\Mihratsiia\Core\Migration\Domain\Batched;
use Polunich\Mihratsiia\Core\Migration\Domain\Conditional;
use Polunich\Mihratsiia\Core\Migration\Domain\Context;
use Polunich\Mihratsiia\Core\Migration\Domain\Direction;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Presences;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\AvailableMigrations;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\Resolver;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Checksum;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\InvalidMigrationFileException;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Migration;
use Polunich\Mihratsiia\Core\Migration\Domain\Queries\QueryFailedException;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\Event;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\EventBus;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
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
use Polunich\Mihratsiia\Core\Shared\Domain\Time\Stopwatch;
use Polunich\Mihratsiia\Core\Site\Application\NewSites;
use Polunich\Mihratsiia\Core\Vendor\Psr\Clock\ClockInterface;
use Throwable;

/**
 * a migrate run of the selection: applies every outstanding migration of it
 * under the lock of the network, a versioned one once,
 * a repeatable one again whenever its file changed since it was applied
 * on the target, after the versioned ones of its extension there.
 *
 * before anything runs, the one rule of refusal sorts the extensions
 * (`RefusedExtensions`): the first run of an id records its owner,
 * an extension with a baseline and no ledger row of the network gets
 * its baseline recorded, so the rule covers what its former runner applied,
 * and an extension the rule refuses is not run; the others run.
 *
 * the installation comes first and the network after it, since a migration
 * may build on schema shared more widely; then each site this process serves
 * (`ServedSites`) in id order, switched to, with the extensions active there.
 * what one network applied to the installation is applied for the others,
 * so a run that finds something outstanding there also takes the lock
 * of the installation (`InstallationLock`), until it went through it.
 * a failure stops its extension on that target and the extensions that declare
 * it in `after` there; a failure on the installation or on the network stops
 * them on every target after it, a failure on a site on that site alone.
 * other extensions and other sites go on, since a broken site must not hold
 * back the rest of a network.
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
        private Resolver $resolver,
        private CallMigration $callMigration,
        private RunHistory $history,
        private ClockInterface $clock,
        private MonotonicClock $monotonicClock,
        private EventBus $eventBus,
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

        if (
            ! $selection->includesNetwork
            || ! $this->isInstallationOutstanding($extensions->runnable())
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
     * whether a migration of the extensions is outstanding
     * on the installation; no row is read where none of them has one
     *
     * @param array<string, AvailableMigrations> $availableMigrations
     *
     * @throws DatabaseException
     */
    private function isInstallationOutstanding(
        array $availableMigrations,
    ): bool {
        $target    = Target::installation();
        $kind      = $target->kind();
        $declaring = array_filter(
            $availableMigrations,
            static fn(AvailableMigrations $migrations): bool
                => [] !== $migrations->files($kind),
        );

        if ([] === $declaring) {
            return false;
        }

        $entries = $this->entries->at($target, self::extensionIds($declaring));

        foreach ($declaring as $id => $migrations) {
            foreach ($migrations->files($kind) as $file) {
                $entry = $entries[$id][$file->name->value] ?? null;

                if (self::status($file, $target, $entry)->isOutstanding()) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * the migrate run as a run of the history: the installation,
     * the network, then each site served, the extensions stopped
     * on one of the first two stopped on every target after it.
     * it gathers what each refused extension holds back (`HeldBackKinds`)
     *
     * @param Closure(): void|null $releaseInstallation lets go of the lock
     *                                                  of the installation,
     *                                                  null
     *                                                  where the run holds none
     *
     * @throws DatabaseException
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
        $builder  = new MigrateReportBuilder($run->id);
        $heldBack = new HeldBackKinds($extensions, $this->presences);
        $runnable = $extensions->runnable();
        $stopped  = [];

        if ($selection->includesNetwork) {
            $stopped = $this->applyAboveSites(
                $runnable,
                $builder,
                $deadline,
                $heldBack,
                $releaseInstallation,
            );
        }

        // a site starts from the extensions stopped above it;
        // what stops on it stays there
        foreach ($served->siteIds as $siteId) {
            $this->sites->switchTo(
                $siteId,
                fn() => $this->applySite(
                    $siteId,
                    $runnable,
                    $stopped,
                    $builder,
                    $deadline,
                    $heldBack,
                ),
            );
        }

        return $builder->report(
            [...$heldBack->refusals(), ...$served->refusals],
        );
    }

    /**
     * applies what is outstanding on the installation, then on the network.
     * without the lock of the installation the first is left as it is:
     * nothing was outstanding there as the run began,
     * and what another network changed since is of a later run
     *
     * @param array<string, AvailableMigrations> $availableMigrations
     * @param Closure(): void|null $releaseInstallation as `migrate()` takes it
     *
     * @return array<string, true> the extensions stopped on either target
     *
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener of the migrate
     *                                 run's events throws
     */
    private function applyAboveSites(
        array $availableMigrations,
        MigrateReportBuilder $builder,
        Deadline $deadline,
        HeldBackKinds $heldBack,
        ?Closure $releaseInstallation,
    ): array {
        $installation = Target::installation();
        $network      = Target::network($this->networks->ownId());
        $stopped      = [];

        $this->visit($heldBack, $installation);

        if (null !== $releaseInstallation) {
            $stopped = $this->applyTarget(
                $installation,
                $availableMigrations,
                $stopped,
                $builder,
                $deadline,
            );

            $releaseInstallation();
        }

        $this->visit($heldBack, $network);

        return $this->applyTarget(
            $network,
            $availableMigrations,
            $stopped,
            $builder,
            $deadline,
        );
    }

    /**
     * applies what is outstanding on the site of the extensions active there
     *
     * @param array<string, AvailableMigrations> $availableMigrations
     * @param array<string, true> $stopped extensions stopped
     *                                     on the installation
     *                                     or on the network
     *
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener of the migrate
     *                                 run's events throws
     */
    private function applySite(
        SiteId $siteId,
        array $availableMigrations,
        array $stopped,
        MigrateReportBuilder $builder,
        Deadline $deadline,
        HeldBackKinds $heldBack,
    ): void {
        $target    = Target::site($siteId);
        $presences = $this->presences;
        $active    = array_filter(
            $availableMigrations,
            static fn(AvailableMigrations $migrations): bool
                => $migrations->extension->isActiveOn($target, $presences),
        );

        $this->visit($heldBack, $target);
        $this->applyTarget($target, $active, $stopped, $builder, $deadline);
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

    /**
     * @param array<string, AvailableMigrations> $availableMigrations
     *
     * @return list<ExtensionId>
     */
    private static function extensionIds(array $availableMigrations): array
    {
        return array_map(
            static fn(AvailableMigrations $migrations): ExtensionId
                => $migrations->extension->id,
            array_values($availableMigrations),
        );
    }

    /**
     * applies what is outstanding of each extension on the target, in run order
     *
     * @param array<string, AvailableMigrations> $availableMigrations
     * @param array<string, true> $stopped extensions stopped before the target:
     *                                     those that failed on the network
     *
     * @return array<string, true> the extensions stopped on the target,
     *                             those given among them: each that failed
     *                             there or declares a stopped one in `after`
     *
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener of the migrate
     *                                 run's events throws
     */
    private function applyTarget(
        Target $target,
        array $availableMigrations,
        array $stopped,
        MigrateReportBuilder $builder,
        Deadline $deadline,
    ): array {
        $entries = $this->entries->at(
            $target,
            self::extensionIds($availableMigrations),
        );

        foreach ($availableMigrations as $id => $migrations) {
            if (self::isStopped($migrations->extension, $stopped)) {
                $stopped[$id] = true;

                continue;
            }

            $hasFailed = $this->applyExtension(
                $migrations,
                $target,
                $entries[$id] ?? [],
                $builder,
                $deadline,
            );

            if ($hasFailed) {
                $stopped[$id] = true;
            }
        }

        return $stopped;
    }

    /**
     * whether the extension is stopped on a target before it starts there:
     * it is stopped itself, or it runs after an extension that is
     *
     * @param array<string, true> $stopped
     */
    private static function isStopped(
        Extension $extension,
        array $stopped,
    ): bool {
        if (isset($stopped[$extension->id->value])) {
            return true;
        }

        foreach ($extension->after as $other) {
            if (isset($stopped[$other->value])) {
                return true;
            }
        }

        return false;
    }

    /**
     * applies what is outstanding of one extension on the target,
     * in name order, until a migration fails. past the time
     * limit it starts none: the migrate run is not complete,
     * and a batched migration the limit stopped between its steps is paused
     *
     * @param array<string, Entry> $entries the extension's rows
     *                                      on the target, by migration
     *
     * @return bool whether a migration of it failed,
     *              which stops the extension on the target
     *
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener of the migrate
     *                                 run's events throws
     */
    private function applyExtension(
        AvailableMigrations $migrations,
        Target $target,
        array $entries,
        MigrateReportBuilder $builder,
        Deadline $deadline,
    ): bool {
        foreach ($migrations->files($target->kind()) as $file) {
            $entry = $entries[$file->name->value] ?? null;

            if (! self::status($file, $target, $entry)->isOutstanding()) {
                continue;
            }

            if ($deadline->hasPassed()) {
                $builder->markIncomplete();

                return false;
            }

            $outcome = $this->applyFile(
                $file,
                $target,
                $entry,
                $builder->runId,
                $deadline,
            );

            $builder->add($outcome);

            if (Result::Failed === $outcome->result) {
                return true;
            }

            if (Result::Paused === $outcome->result) {
                $builder->markIncomplete();

                return false;
            }
        }

        return false;
    }

    /**
     * @param Entry|null $entry the migration's row on the target,
     *                          null for none
     */
    private static function status(
        MigrationFile $file,
        Target $target,
        ?Entry $entry,
    ): StatusEntry {
        return StatusEntry::of(
            new EntryId($file->id(), $target),
            $file,
            $entry,
        );
    }

    /**
     * a failure of the tables ends the migrate run:
     * nothing after it could be recorded truthfully. a listener that throws,
     * one of a logged line included, ends it too, after what its event
     * announced was written; it is never recorded as the migration's failure
     *
     * @param Entry|null $row the migration's row on the target
     *                        before this attempt, null for none
     *
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener of the migrate
     *                                 run's events throws
     */
    private function applyFile(
        MigrationFile $file,
        Target $target,
        ?Entry $row,
        RunId $runId,
        Deadline $deadline,
    ): Outcome {
        $context = new Context(
            $file->id(),
            $target,
            Direction::Up,
            $this->eventBus,
        );
        $attempt   = new Attempt($runId, $this->clock->now());
        $stopwatch = Stopwatch::start($this->monotonicClock);

        try {
            $migration = $this->resolver->resolve($file);

            if (! $this->isApplicable($migration, $context)) {
                $outcome = Outcome::fromContext(
                    $context,
                    Result::Skipped,
                    $stopwatch->elapsedMilliseconds(),
                );

                return $this->end(
                    $runId,
                    $outcome,
                    null,
                    new MigrationSkipped($outcome),
                );
            }

            $row = self::begun($file, $target, $row, $attempt);

            $this->entries->save($row);

            $this->eventBus->publish(
                new MigrationStarted($file->id(), $target, Direction::Up),
            );

            $isDone = true;

            // each step's cursor is kept as the step ends,
            // so a failure after it keeps what the steps did
            if ($migration instanceof Batched) {
                $steps = $this->steps(
                    $migration,
                    $context,
                    $row->progress,
                    $deadline,
                );

                foreach ($steps as $cursor) {
                    $row = $row->progressed($cursor);

                    $this->entries->save($row);
                }

                $isDone = $steps->getReturn();
            } else {
                ($this->callMigration)(
                    $target,
                    static fn() => $migration->up($context),
                );
            }

            if (! $isDone) {
                $outcome = Outcome::fromContext(
                    $context,
                    Result::Paused,
                    $stopwatch->elapsedMilliseconds(),
                );

                return $this->end(
                    $runId,
                    $outcome,
                    $row->paused(
                        $this->clock->now(),
                        $outcome->durationMilliseconds,
                    ),
                    new MigrationPaused($outcome),
                );
            }

            $outcome = Outcome::fromContext(
                $context,
                Result::Applied,
                $stopwatch->elapsedMilliseconds(),
            );

            return $this->end(
                $runId,
                $outcome,
                $row->applied(
                    $this->clock->now(),
                    $outcome->durationMilliseconds,
                ),
                new MigrationApplied($outcome),
            );
        } catch (DatabaseException|ListenerFailedException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $error   = ErrorDescription::reason($exception);
            $outcome = Outcome::failed(
                $context,
                $stopwatch->elapsedMilliseconds(),
                $error,
            );

            return $this->end(
                $runId,
                $outcome,
                $this->failed($file, $target, $row, $attempt, $outcome, $error),
                new MigrationFailed($outcome, Direction::Up, $exception),
            );
        }
    }

    /**
     * whether the migration applies on the target: a migration
     * that is not `Conditional` always does
     *
     * @throws QueryFailedException where a query of `isApplicable()` failed
     */
    private function isApplicable(
        Migration|Batched $migration,
        Context $context,
    ): bool {
        if (! $migration instanceof Conditional) {
            return true;
        }

        return ($this->callMigration)(
            $context->target,
            static fn(): bool => $migration->isApplicable($context),
        );
    }

    /**
     * the row of the migration as this attempt begins it
     *
     * @param Entry|null $row the row before this attempt, null for none
     *
     * @throws InvalidMigrationFileException where the file cannot be read
     */
    private static function begun(
        MigrationFile $file,
        Target $target,
        ?Entry $row,
        Attempt $attempt,
    ): Entry {
        if (null === $row) {
            return Entry::begun(
                new EntryId($file->id(), $target),
                $attempt,
                $file->checksum(),
            );
        }

        return $row->begunAgain($attempt, $file->checksum());
    }

    /**
     * the row of a migration that failed, from the row it reached,
     * or a row of its own where it failed before it began one
     *
     * @param Entry|null $row the row the attempt reached, null for none
     */
    private function failed(
        MigrationFile $file,
        Target $target,
        ?Entry $row,
        Attempt $attempt,
        Outcome $outcome,
        Reason $error,
    ): Entry {
        if (null === $row) {
            return Entry::failedBeforeBegun(
                new EntryId($file->id(), $target),
                $attempt,
                self::checksumOrNull($file),
                $this->clock->now(),
                $outcome->durationMilliseconds,
                $error,
            );
        }

        return $row->failed(
            $attempt,
            $this->clock->now(),
            $outcome->durationMilliseconds,
            $error,
        );
    }

    /**
     * what the migration came to: its outcome recorded in the history,
     * with its row where it has one, kept both or neither (`RunHistory`),
     * then its event published
     *
     * @param Entry|null $row the row the migration ends with,
     *                        null where it leaves its row as it was
     *
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener of the event throws
     */
    private function end(
        RunId $runId,
        Outcome $outcome,
        ?Entry $row,
        Event $event,
    ): Outcome {
        if (null === $row) {
            $this->history->record($runId, $outcome);
        } else {
            $this->history->keep(
                $runId,
                $outcome,
                fn() => $this->entries->save($row),
            );
        }

        $this->eventBus->publish($event);

        return $outcome;
    }

    /**
     * the steps of a batched migration from the cursor, each cursor a step
     * leaves given out for the row to keep before the next step
     *
     * @return Generator<int, string, mixed, bool> true once the migration
     *                                             is done, false
     *                                             where the deadline passed
     *                                             after a step
     *
     * @throws CursorTooLongException where a step leaves a cursor longer
     *                                than `Batched::MAXIMUM_CURSOR_BYTES`
     * @throws DatabaseException
     * @throws QueryFailedException where a query of a step failed
     */
    private function steps(
        Batched $migration,
        Context $context,
        ?string $cursor,
        Deadline $deadline,
    ): Generator {
        do {
            $cursor = ($this->callMigration)(
                $context->target,
                static fn(): ?string => $migration->step($context, $cursor),
            );

            if (null === $cursor) {
                return true;
            }

            if (strlen($cursor) > Batched::MAXIMUM_CURSOR_BYTES) {
                throw CursorTooLongException::ofLength(
                    strlen($cursor),
                    Batched::MAXIMUM_CURSOR_BYTES,
                );
            }

            yield $cursor;
        } while (! $deadline->hasPassed());

        return false;
    }

    private static function checksumOrNull(MigrationFile $file): ?Checksum
    {
        try {
            return $file->checksum();
        } catch (InvalidMigrationFileException) {
            return null;
        }
    }
}
