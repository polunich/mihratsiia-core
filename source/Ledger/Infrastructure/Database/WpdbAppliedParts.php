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

namespace Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database;

use Override;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\AppliedPart;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\AppliedParts;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\Selection;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Queries\NetworkScope;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Row;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Schema\Schema;

/**
 * reads the parts from the rows of the ledger,
 * each joined to the run that applied it
 */
final readonly class WpdbAppliedParts implements AppliedParts
{
    public function __construct(
        private Connection $connection,
        private Schema $schema,
        private NetworkScope $networkScope,
    ) {}

    #[Override]
    public function of(JobId $jobId, Selection $selection): array
    {
        return $this->where($jobId, self::selected($selection));
    }

    #[Override]
    public function executedOn(JobId $jobId, SiteId $siteId): array
    {
        return $this->where(
            $jobId,
            new Fragment('`run`.`site_id` = %d', [$siteId->value]),
        );
    }

    /**
     * the parts of the job that the condition keeps
     *
     * @return list<AppliedPart> in the order of `AppliedParts::of()`
     *
     * @throws DatabaseException
     */
    private function where(JobId $jobId, Fragment $condition): array
    {
        if (! $this->schema->bringUpForReading()) {
            return [];
        }

        return array_map(
            self::part(...),
            $this->connection->rows($this->connection->prepare(Fragment::joined(
                ' ',
                new Fragment(
                    'SELECT DISTINCT `run`.`id`, `run`.`site_id`,'
                        . ' IF(`entry`.`target_kind` = %s,'
                        . ' `entry`.`target_id`, NULL) AS `changed_site_id`'
                        . ' FROM %i AS `run` JOIN %i AS `entry`'
                        . ' ON `entry`.`applying_run_id` = `run`.`id`'
                        . ' WHERE `run`.`job_id` = %d'
                        . ' AND `entry`.`migration_name` NOT LIKE %s AND',
                    [
                        TargetKind::Site->value,
                        $this->connection->tableName(WpdbRuns::NAME),
                        $this->connection->tableName(WpdbEntries::NAME),
                        $jobId->value,
                        $this->connection->startingWith(
                            MigrationName::REPEATABLE_PREFIX,
                        ),
                    ],
                ),
                $condition,
                'AND',
                $this->networkScope->ofNetwork('`run`.`network_id`'),
                'ORDER BY `changed_site_id` IS NULL, `changed_site_id`,'
                    . ' `run`.`id` DESC',
            ))),
        );
    }

    private static function selected(Selection $selection): Fragment
    {
        // a selection of no target keeps no row
        $targets = [new Fragment('1 = 0')];

        if ($selection->includesNetwork) {
            $targets[] = new Fragment(
                '`entry`.`target_kind` IN (%s, %s)',
                [TargetKind::Installation->value, TargetKind::Network->value],
            );
        }

        if (null === $selection->sites) {
            $targets[] = new Fragment(
                '`entry`.`target_kind` = %s',
                [TargetKind::Site->value],
            );
        }

        foreach ($selection->sites ?? [] as $siteId) {
            $targets[] = new Fragment(
                '(`entry`.`target_kind` = %s AND `entry`.`target_id` = %d)',
                [TargetKind::Site->value, $siteId->value],
            );
        }

        return Fragment::joined(
            '',
            '(',
            Fragment::joined(' OR ', ...$targets),
            ')',
        );
    }

    /**
     * @throws DatabaseException when the row holds a value the core
     *                           does not keep there
     */
    private static function part(Row $row): AppliedPart
    {
        return Row::read(
            WpdbRuns::NAME,
            static fn(): AppliedPart => self::readPart($row),
        );
    }

    private static function readPart(Row $row): AppliedPart
    {
        $changedSiteId = $row->nullableInteger('changed_site_id');

        return new AppliedPart(
            new RunId($row->integer('id')),
            new SiteId($row->integer('site_id')),
            null === $changedSiteId ? null : new SiteId($changedSiteId),
        );
    }
}
