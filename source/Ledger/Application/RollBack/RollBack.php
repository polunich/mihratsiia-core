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

namespace Polunich\Mihratsiia\Core\Ledger\Application\RollBack;

use Polunich\Mihratsiia\Core\Job\Domain\Sites\SiteNotServedException;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\CallMigration;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunHistory;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Attempt;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Events\MigrationFailed;
use Polunich\Mihratsiia\Core\Ledger\Domain\Events\MigrationRolledBack;
use Polunich\Mihratsiia\Core\Ledger\Domain\Events\MigrationStarted;
use Polunich\Mihratsiia\Core\Ledger\Domain\Owners\Ownership;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollBackReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\ErrorDescription;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Outcome;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Result;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Run;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunKind;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Runs;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\ServedSites;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Context;
use Polunich\Mihratsiia\Core\Migration\Domain\Direction;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Registry;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\Resolver;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\Scan;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Checksum;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Files;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationCategory;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Migration\Domain\Reversible;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\EventBus;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\InstallationLock;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\Lock;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockWait;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\NetworkId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Shared\Domain\Time\MonotonicClock;
use Polunich\Mihratsiia\Core\Shared\Domain\Time\Stopwatch;
use Polunich\Mihratsiia\Core\Vendor\Psr\Clock\ClockInterface;
use Throwable;

/**
 * undoes one migrate run: `down()` of every versioned migration it applied,
 * in the reverse of the order it applied them, each row marked rolling back
 * before its `down()` and removed with its outcome in one unit of work
 * after it, so the next migrate run applies the migration again.
 * mysql commits implicitly around DDL,
 * so `down()` and the removal of its row are never one unit:
 * a rollback cut off between them leaves the row rolling back,
 * and the next rollback of the run runs `down()` again (`Reversible`).
 * the repeatable migrations it applied stay applied:
 * a repeatable migration holds no earlier contents to go back to.
 *
 * everything is checked before anything is undone,
 * and one problem refuses the whole rollback:
 * every extension of the migrate run registered in this process
 * by the code the ledger keeps its id for (`Ownership`),
 * every migration `Reversible`, every file present and unchanged,
 * so the `down()` that runs belongs to the `up()` that was recorded,
 * its network still there, every site still there and served by this process
 * (`ServedSites`), as its `up()` was, and no migration of the installation
 * where it holds several networks: the others build on what it changed.
 * one that undoes a migration of the installation holds the lock
 * of the installation (`InstallationLock`) beside that of the network.
 * a run of another network is as one the history does not hold.
 * a `down()` that throws stops the rollback
 * and leaves its row failed, so the next migrate run applies
 * the migration again on top of what is left. a failure of the tables,
 * or a listener of its events that throws, ends the rollback where it stands,
 * its run left running and the rows it did not remove as they were
 *
 * @internal
 */
final readonly class RollBack
{
    /**
     * a migration whose `down()` threw: `detail`, what it threw
     */
    public const string FAILED = Area::NAMESPACE_NAME . '/rollback failed';

    /**
     * a migration whose extension no code
     * of this process registers: `extension`
     */
    public const string NOT_REGISTERED = Area::NAMESPACE_NAME
        . '/extension not registered';

    /**
     * a migration whose file is gone
     */
    public const string FILE_MISSING = Area::NAMESPACE_NAME
        . '/migration file missing';

    /**
     * a migration of the installation where it holds several networks:
     * `networkCount`, how many
     */
    public const string INSTALLATION_SHARED = Area::NAMESPACE_NAME
        . '/installation shared by networks';

    /**
     * a migration of a site the network no longer has: `site`, its id
     */
    public const string SITE_GONE = Area::NAMESPACE_NAME . '/site gone';

    /**
     * a migration of a site another process serves: `site`, its id
     */
    public const string OTHER_SITE = Area::NAMESPACE_NAME
        . '/site served by another process for a rollback';

    /**
     * a migration whose file changed since it was applied
     */
    public const string FILE_ALTERED = Area::NAMESPACE_NAME
        . '/migration file altered';

    /**
     * a migration that has no `down()`
     */
    public const string NOT_REVERSIBLE = Area::NAMESPACE_NAME
        . '/migration not reversible';

    public function __construct(
        private Registry $registry,
        private Files $files,
        private Entries $entries,
        private Runs $runs,
        private Lock $networkLock,
        private InstallationLock $installationLock,
        private Sites $sites,
        private Networks $networks,
        private Resolver $resolver,
        private CallMigration $callMigration,
        private RunHistory $history,
        private ClockInterface $clock,
        private MonotonicClock $monotonicClock,
        private EventBus $eventBus,
        private Ownership $ownership,
    ) {}

    /**
     * @param RunId|null $runId null for the latest migrate run that applied
     *                          a versioned migration of a registered extension
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers, or a listener
     *                                 of the rollback's events throws
     * @throws LockHeldException when another process holds the lock
     *                           past the wait
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    public function __invoke(
        ?RunId $runId,
        int $lockWaitSeconds,
        Origin $origin,
        JobId $jobId,
    ): RollBackReport {
        $wait = LockWait::start($this->monotonicClock, $lockWaitSeconds);

        return $this->networkLock->take($wait->remainingSeconds())->run(
            fn(): RollBackReport
                => $this->rollBack($runId, $wait, $origin, $jobId),
        );
    }

    /**
     * a rollback that finds a migrate run to undo is a run of the history,
     * its refusals included; one that finds none changes nothing
     * and records nothing, as one over a ledger that holds no row.
     * it is recorded once the registry is read,
     * so a registry that cannot be read records none
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers, or a listener
     *                                 of the rollback's events throws
     * @throws LockHeldException when another network holds the lock
     *                           of the installation past the wait
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    private function rollBack(
        ?RunId $runId,
        LockWait $wait,
        Origin $origin,
        JobId $jobId,
    ): RollBackReport {
        if ($this->entries->isEmpty()) {
            return new RollBackReport(null);
        }

        $extensions = $this->registry->extensions();
        $order      = [];

        foreach ($extensions as $position => $extension) {
            $order[$extension->id->value] = $position;
        }

        $runId ??= $this->runs->lastApplyingId(
            array_map(
                static fn(Extension $extension): ExtensionId => $extension->id,
                $extensions,
            ),
            MigrationName::REPEATABLE_PREFIX,
        );

        if (null === $runId) {
            return new RollBackReport(null);
        }

        $entries = $this->versionedEntriesOfRun($runId);
        $scan    = $this->scan($entries);
        $execute = fn(): RollBackReport
            => $this->execute($runId, $order, $scan, $origin, $jobId);

        if (! $this->mayUndoInstallation($entries)) {
            return $execute();
        }

        return $this->installationLock->runExclusively(
            $execute,
            $wait->remainingSeconds(),
        );
    }

    /**
     * @param array<string, int> $order position of each registered extension
     *                                  in run order
     *
     * @throws ListenerFailedException when a listener
     *                                 of the rollback's events throws
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws LockHeldException never: `RunHistory::execute()` declares it,
     *                           and the work takes no lock
     */
    private function execute(
        RunId $runId,
        array $order,
        Scan $scan,
        Origin $origin,
        JobId $jobId,
    ): RollBackReport {
        return $this->history->execute(
            RunKind::RollBack,
            $origin,
            $jobId,
            $runId,
            fn(Run $run): RollBackReport
                => $this->undoRun($run, $runId, $order, $scan),
        );
    }

    /**
     * whether the rollback may undo a migration of the installation:
     * where several networks share it, it is refused
     *
     * @param list<Entry> $entries
     *
     * @throws DatabaseException
     */
    private function mayUndoInstallation(array $entries): bool
    {
        return 1 === count($this->networks->ids())
            && array_any(
                $entries,
                static fn(Entry $entry): bool
                    => TargetKind::Installation === $entry->id->target->kind(),
            );
    }

    /**
     * the rollback as a run of the history: refused whole where a step
     * is refused, otherwise each step undone, the last first,
     * until one fails
     *
     * @param array<string, int> $order position of each registered extension
     *                                  in run order
     * @param Scan $scan the files of the extensions the run applied
     *
     * @throws ListenerFailedException when a listener
     *                                 of the rollback's events throws
     * @throws DatabaseException
     */
    private function undoRun(
        Run $run,
        RunId $runId,
        array $order,
        Scan $scan,
    ): RollBackReport {
        [$steps, $refusals] = $this->checkedSteps(
            $this->versionedEntriesOfRun($runId),
            $order,
            $scan,
        );

        if ([] !== $refusals) {
            return new RollBackReport($runId, refusals: $refusals);
        }

        usort(
            $steps,
            static fn(array $left, array $right): int
                => self::lastFirst($left, $right, $order),
        );

        $outcomes = [];

        foreach ($steps as $step) {
            $outcome = $this->undo(
                $step['entry'],
                $step['migration'],
                $run->id,
            );
            $outcomes[] = $outcome;

            if (Result::Failed === $outcome->result) {
                break;
            }
        }

        return new RollBackReport($runId, $outcomes);
    }

    /**
     * the rows the run applied, on every target: a site that moved
     * to another network since refuses the rollback.
     * none for a run the history of the network does not hold
     *
     * @return list<Entry>
     *
     * @throws DatabaseException
     */
    private function versionedEntriesOfRun(RunId $runId): array
    {
        if (null === $this->runs->find($runId)) {
            return [];
        }

        return array_values(array_filter(
            $this->entries->appliedBy($runId),
            self::isVersioned(...),
        ));
    }

    private static function isVersioned(Entry $entry): bool
    {
        $category = MigrationCategory::fromName(
            $entry->id->migrationId->migrationName,
        );

        return MigrationCategory::Versioned === $category;
    }

    /**
     * the order of two steps, the one of the later position first
     *
     * @param array{entry: Entry, migration: Reversible} $left
     * @param array{entry: Entry, migration: Reversible} $right
     * @param array<string, int> $order position of each registered extension
     *                                  in run order
     */
    private static function lastFirst(
        array $left,
        array $right,
        array $order,
    ): int {
        return self::positionOf($right, $order)
            <=> self::positionOf($left, $order);
    }

    /**
     * what the steps are sorted by, the last first:
     * how far down the target lies, its id, the position of the extension
     * and the name of the migration
     *
     * @param array{entry: Entry, migration: Reversible} $step
     * @param array<string, int> $order position of each registered extension
     *                                  in run order
     *
     * @return array{int, int, int, string}
     */
    private static function positionOf(array $step, array $order): array
    {
        $id = $step['entry']->id;

        return [
            $id->target->kind()->depth(),
            $id->target->id(),
            $order[$id->migrationId->extensionId->value],
            $id->migrationId->migrationName->value,
        ];
    }

    /**
     * the steps of the rollback, every entry checked,
     * and each problem as a refusal
     *
     * @param list<Entry> $entries
     * @param array<string, int> $order position of each registered extension
     *                                  in run order
     *
     * @return array{
     *     list<array{entry: Entry, migration: Reversible}>,
     *     list<Refusal>,
     * }
     *
     * @throws DatabaseException
     */
    private function checkedSteps(
        array $entries,
        array $order,
        Scan $scan,
    ): array {
        $steps    = [];
        $refusals = array_values($scan->refusals);

        foreach ($entries as $entry) {
            $checked = $this->check($entry, $order, $scan);

            if ($checked instanceof Reason) {
                $refusals[] = new Refusal(
                    $entry->id->migrationId->label(),
                    $checked,
                );
            } elseif (null !== $checked) {
                $steps[] = ['entry' => $entry, 'migration' => $checked];
            }
        }

        return [$steps, $refusals];
    }

    /**
     * the files of the extensions of the entries, those whose id the ledger
     * keeps for other code refused (`Ownership`)
     *
     * @param list<Entry> $entries
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws DatabaseException
     */
    private function scan(array $entries): Scan
    {
        $extensionIds = [];

        foreach ($entries as $entry) {
            $extensionId = $entry->id->migrationId->extensionId;

            $extensionIds[$extensionId->value] ??= $extensionId;
        }

        $scan = Scan::of(
            $this->registry,
            $this->files,
            array_values($extensionIds),
        );

        return $scan->refusing($this->ownership->claim($scan->extensions()));
    }

    /**
     * the migration of the entry to undo, or why it cannot be undone;
     * none where the scan refused its extension, its files unreadable
     * or its id kept for other code, which the scan reports once
     *
     * @param array<string, int> $order position of each registered extension
     *                                  in run order
     *
     * @throws DatabaseException
     */
    private function check(
        Entry $entry,
        array $order,
        Scan $scan,
    ): Reversible|Reason|null {
        $extensionId = $entry->id->migrationId->extensionId->value;

        if (! isset($order[$extensionId])) {
            return new Reason(
                self::NOT_REGISTERED,
                ['extension' => $extensionId],
            );
        }

        $migrations = $scan->availableMigrations[$extensionId] ?? null;

        if (null === $migrations) {
            return null;
        }

        $file = $migrations->file($entry->id->migrationId->migrationName);

        if (null === $file) {
            return new Reason(self::FILE_MISSING);
        }

        return $this->targetReason($entry->id->target)
            ?? $this->reversible($file, $entry->checksum);
    }

    /**
     * why what was applied to the target cannot be undone in this process,
     * null where it can
     *
     * @throws DatabaseException
     */
    private function targetReason(Target $target): ?Reason
    {
        if ($target->isSite()) {
            return $this->siteReason($target->siteId);
        }

        if (null !== $target->networkId) {
            return $this->networkReason($target->networkId);
        }

        $networkCount = count($this->networks->ids());

        if (1 === $networkCount) {
            return null;
        }

        return new Reason(
            self::INSTALLATION_SHARED,
            ['networkCount' => $networkCount],
        );
    }

    /**
     * a run is of the network of its process,
     * so one read here of another network is of one that is gone (`Runs`)
     */
    private function networkReason(NetworkId $networkId): ?Reason
    {
        if ($networkId->equals($this->networks->ownId())) {
            return null;
        }

        return new Reason(SiteNotServedException::NETWORK_GONE, ['network' => $networkId->value]);
    }

    /**
     * the network has the site no more, or another process serves it
     */
    private function siteReason(SiteId $siteId): ?Reason
    {
        if (! $this->networks->isOwnOf($siteId)) {
            return new Reason(self::SITE_GONE, ['site' => $siteId->value]);
        }

        if (! ServedSites::serves($this->sites, $siteId)) {
            return new Reason(self::OTHER_SITE, ['site' => $siteId->value]);
        }

        return null;
    }

    /**
     * the migration of the file, unchanged since it was applied
     * and with a `down()`, or why it cannot be undone
     */
    private function reversible(
        MigrationFile $file,
        ?Checksum $applied,
    ): Reversible|Reason {
        try {
            if (! $file->checksum()->equals($applied)) {
                return new Reason(self::FILE_ALTERED);
            }

            $migration = $this->resolver->resolve($file);
        } catch (Throwable $exception) {
            return ErrorDescription::reason($exception);
        }

        if (! $migration instanceof Reversible) {
            return new Reason(self::NOT_REVERSIBLE);
        }

        return $migration;
    }

    /**
     * a failure of the tables or of a listener is thrown on,
     * never recorded as what the migration came to
     *
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener
     *                                 of the rollback's events throws
     */
    private function undo(
        Entry $entry,
        Reversible $migration,
        RunId $runId,
    ): Outcome {
        $this->entries->save($entry->rollingBack());
        $this->eventBus->publish(new MigrationStarted(
            $entry->id->migrationId,
            $entry->id->target,
            Direction::Down,
        ));

        $context = new Context(
            $entry->id->migrationId,
            $entry->id->target,
            Direction::Down,
            $this->eventBus,
        );
        $attempt   = new Attempt($runId, $this->clock->now());
        $stopwatch = Stopwatch::start($this->monotonicClock);

        try {
            ($this->callMigration)(
                $entry->id->target,
                static fn() => $migration->down($context),
            );

            $outcome = Outcome::fromContext(
                $context,
                Result::RolledBack,
                $stopwatch->elapsedMilliseconds(),
            );

            $this->history->keep(
                $runId,
                $outcome,
                fn() => $this->entries->remove($entry->id),
            );
            $this->eventBus->publish(new MigrationRolledBack($outcome));

            return $outcome;
        } catch (DatabaseException|ListenerFailedException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $error = new Reason(
                self::FAILED,
                ['detail' => ErrorDescription::of($exception)],
            );
            $outcome = Outcome::failed(
                $context,
                $stopwatch->elapsedMilliseconds(),
                $error,
            );

            $failed = $entry->failed(
                $attempt,
                $this->clock->now(),
                $outcome->durationMilliseconds,
                $error,
            );

            $this->history->keep(
                $runId,
                $outcome,
                fn() => $this->entries->save($failed),
            );
            $this->eventBus->publish(
                new MigrationFailed($outcome, Direction::Down, $exception),
            );

            return $outcome;
        }
    }
}
