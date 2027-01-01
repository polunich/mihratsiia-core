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

namespace Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan;

use Closure;
use LogicException;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\SiteNotServedException;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Owners\Ownership;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\AppliedMigration;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollbackPlan;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\ErrorDescription;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Outcomes;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\ServedSites;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\BatchedReversible;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\Resolver;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\Scan;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Checksum;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Files;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Migration\Domain\Reversible;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\NetworkId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Throwable;

/**
 * checks everything a rollback of a migrate run needs before it undoes
 * anything, where one problem refuses the whole rollback:
 * every extension of the run registered in this process
 * by the code the ledger keeps its id for (`Ownership`),
 * every migration `Reversible` or `BatchedReversible`,
 * every file present and unchanged,
 * so the `down()` that runs belongs to the `up()` that was recorded,
 * its network still there, every site still there and served by this process
 * (`ServedSites`), as its `up()` was, no migration of the installation
 * where it holds several networks: the others build on what it changed,
 * and none that a migration which stays applied needs (`CheckDependents`)
 *
 * @internal
 */
final readonly class CheckRollback
{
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
     * a migration that is neither `Reversible` nor `BatchedReversible`
     */
    public const string NOT_REVERSIBLE = Area::NAMESPACE_NAME
        . '/migration not reversible';

    public function __construct(
        private ReadUndoneEntries $readUndoneEntries,
        private Outcomes $outcomes,
        private Files $files,
        private Resolver $resolver,
        private Sites $sites,
        private Networks $networks,
        private CheckDependents $checkDependents,
    ) {}

    /**
     * @param Closure(
     *     list<Extension>,
     * ): array<string, Refusal> $ownerRefusals which extensions other code
     *                                          than their owner registers,
     *                                          by their ids:
     *                                          `Ownership::claim()`
     *                                          before the rows are written,
     *                                          `Ownership::refusals()`
     *                                          for a read
     *
     * @throws DatabaseException
     */
    public function __invoke(
        UndoneRun $run,
        Closure $ownerRefusals,
    ): CheckedRollback {
        $entries = $this->lastFirst(
            ($this->readUndoneEntries)($run->id, $run->selection),
            $run->id,
        );
        $scan = Scan::ofExtensions(
            self::extensionsOf($entries, $run->extensions),
            $this->files,
        );
        $scan = $scan->refusing($ownerRefusals($scan->available->extensions()));

        [$undoable, $refusals] = $this->checked(
            $entries,
            $run->extensions,
            $scan,
        );

        return new CheckedRollback(
            new RollbackPlan(
                $run->id,
                array_map(
                    static fn(Entry $entry): AppliedMigration
                        => new AppliedMigration(
                            $entry->id->migrationId,
                            $entry->id->target,
                            $run->id,
                        ),
                    $entries,
                ),
                [
                    ...array_values($scan->refusals),
                    ...$refusals,
                    ...($this->checkDependents)(
                        $run->undone,
                        $entries,
                        $run->extensions,
                    ),
                ],
            ),
            $undoable,
        );
    }

    /**
     * the rows in the reverse of the order the run applied them,
     * as its outcomes tell: each is kept with its row
     *
     * @param list<Entry> $entries
     *
     * @return list<Entry>
     *
     * @throws DatabaseException
     */
    private function lastFirst(array $entries, RunId $runId): array
    {
        $byKey   = [];
        $ordered = [];

        foreach ($entries as $entry) {
            $byKey[$entry->id->key()] = $entry;
        }

        foreach (array_reverse($this->outcomes->of($runId)) as $outcome) {
            if (null === $outcome->target) {
                continue;
            }

            $id    = new EntryId($outcome->migrationId, $outcome->target);
            $entry = $byKey[$id->key()] ?? null;

            if (null !== $entry) {
                $ordered[] = $entry;
            }
        }

        if (count($ordered) !== count($entries)) {
            throw new LogicException(
                sprintf(
                    'the history tells of %d of the %d migrations that the ledger names run %d for',
                    count($ordered),
                    count($entries),
                    $runId->value,
                ),
            );
        }

        return $ordered;
    }

    /**
     * those of the extensions that a row is of, in their order
     *
     * @param list<Entry> $entries
     * @param list<Extension> $extensions
     *
     * @return list<Extension>
     */
    private static function extensionsOf(
        array $entries,
        array $extensions,
    ): array {
        $isOfRow = [];

        foreach ($entries as $entry) {
            $isOfRow[$entry->id->migrationId->extensionId->value] = true;
        }

        return array_values(array_filter(
            $extensions,
            static fn(Extension $extension): bool
                => isset($isOfRow[$extension->id->value]),
        ));
    }

    /**
     * each row with its migration, and each problem as a refusal
     *
     * @param list<Entry> $entries
     * @param list<Extension> $extensions those registered
     *
     * @return array{
     *     list<array{Entry, Reversible|BatchedReversible}>,
     *     list<Refusal>,
     * }
     *
     * @throws DatabaseException
     */
    private function checked(
        array $entries,
        array $extensions,
        Scan $scan,
    ): array {
        $undoable = [];
        $refusals = [];

        foreach ($entries as $entry) {
            $checked = $this->check($entry, $extensions, $scan);

            if ($checked instanceof Reason) {
                $refusals[] = Refusal::ofMigration(
                    $entry->id->migrationId,
                    $checked,
                );
            } elseif (null !== $checked) {
                $undoable[] = [$entry, $checked];
            }
        }

        return [$undoable, $refusals];
    }

    /**
     * the migration of the entry to undo, or why it cannot be undone;
     * none where the scan refused its extension, its files unreadable
     * or its id kept for other code, which the scan reports once
     *
     * @param list<Extension> $extensions those registered
     *
     * @throws DatabaseException
     */
    private function check(
        Entry $entry,
        array $extensions,
        Scan $scan,
    ): Reversible|BatchedReversible|Reason|null {
        $extensionId  = $entry->id->migrationId->extensionId;
        $isRegistered = array_any(
            $extensions,
            static fn(Extension $extension): bool
                => $extension->id->equals($extensionId),
        );

        if (! $isRegistered) {
            return InvalidExtensionException::notRegistered($extensionId)->reason;
        }

        $migrations = $scan->available->migrationsOf($extensionId);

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
        if ($networkId->equals($this->networks->servedId())) {
            return null;
        }

        return new Reason(SiteNotServedException::NETWORK_GONE, ['network' => $networkId->value]);
    }

    /**
     * the network has the site no more, or another process serves it
     */
    private function siteReason(SiteId $siteId): ?Reason
    {
        if (! $this->networks->servesNetworkOf($siteId)) {
            return new Reason(self::SITE_GONE, ['site' => $siteId->value]);
        }

        if (! ServedSites::serves($this->sites, $siteId)) {
            return new Reason(self::OTHER_SITE, ['site' => $siteId->value]);
        }

        return null;
    }

    /**
     * the migration of the file, unchanged since it was applied
     * and one that can be undone, or why it cannot be
     */
    private function reversible(
        MigrationFile $file,
        ?Checksum $applied,
    ): Reversible|BatchedReversible|Reason {
        try {
            if (! $file->checksum()->equals($applied)) {
                return new Reason(self::FILE_ALTERED);
            }

            $migration = $this->resolver->resolve($file);
        } catch (Throwable $exception) {
            return ErrorDescription::reason($exception);
        }

        if (
            $migration instanceof Reversible
            || $migration instanceof BatchedReversible
        ) {
            return $migration;
        }

        return new Reason(self::NOT_REVERSIBLE);
    }
}
