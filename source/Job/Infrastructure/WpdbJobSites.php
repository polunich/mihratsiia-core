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

namespace Polunich\Mihratsiia\Core\Job\Infrastructure;

use DateTimeImmutable;
use Override;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\JobSite;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\JobSiteFields;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\JobSites;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\JobSiteState;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Column;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Queries\QueryableTable;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Row;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Schema\Schema;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Table;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Json\JsonColumn;

/**
 * the sites the jobs reached, one row each per job,
 * which goes with its job (`ON DELETE CASCADE`).
 * a row is added once the schema of the jobs is up;
 * a read or a change finds nothing where it is not
 */
final readonly class WpdbJobSites implements JobSites
{
    public const string NAME = 'mihratsiia_job_sites';

    public function __construct(
        private Connection $connection,
        private Schema $schema,
    ) {}

    /**
     * the table as the schema of the jobs creates it
     */
    public static function table(Connection $connection): Table
    {
        return new Table(
            $connection->tableName(self::NAME),
            'CREATE TABLE IF NOT EXISTS %i ('
            . '`job_id` bigint(20) unsigned NOT NULL,'
            . ' `site_id` bigint(20) unsigned NOT NULL,'
            . ' `state` varchar(' . Column::ENUM_VALUE_CAPACITY_BYTES . ') '
            . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `conclusion` varchar(' . Column::ENUM_VALUE_CAPACITY_BYTES
            . ') '
            . Column::IDENTIFIER_CHARSET . ' DEFAULT NULL,'
            . ' `call_count` int(10) unsigned NOT NULL DEFAULT 0,'
            . ' `start_time` datetime NOT NULL,'
            . ' `call_time` datetime NOT NULL,'
            . ' `call_finish_time` datetime DEFAULT NULL,'
            . ' `finish_time` datetime DEFAULT NULL,'
            . ' `reason` text DEFAULT NULL,'
            . ' PRIMARY KEY (`job_id`, `site_id`),'
            . ' KEY `conclusion` (`job_id`, `conclusion`, `site_id`),'
            . " CONSTRAINT %i CHECK ((`state` = 'running')"
            . ' = (`finish_time` IS NULL)),'
            . ' CONSTRAINT %i CHECK (`finish_time` IS NULL'
            . ' OR `conclusion` IS NOT NULL),'
            . ' CONSTRAINT %i CHECK (`reason` IS NULL OR JSON_VALID(`reason`)),'
            . ' FOREIGN KEY (`job_id`) REFERENCES %i (`id`) ON DELETE CASCADE'
            . ')',
            [
                $connection->checkName('mihratsiia_job_site_finish'),
                $connection->checkName('mihratsiia_job_site_conclusion'),
                $connection->checkName('mihratsiia_job_site_reason'),
                $connection->tableName(WpdbJobs::NAME),
            ],
        );
    }

    public function name(): string
    {
        return $this->connection->tableName(self::NAME);
    }

    #[Override]
    public function save(JobSite $site): void
    {
        $this->schema->ensure();
        $this->connection->write($this->connection->prepare(Fragment::joined(
            ' ',
            new Fragment(
                'INSERT INTO %i (`job_id`, `site_id`, `state`, `conclusion`,'
                    . ' `call_count`, `start_time`, `call_time`,'
                    . ' `call_finish_time`, `finish_time`, `reason`)'
                . ' VALUES (%d, %d, %s, %s, %d, %s, %s, %s, %s, %s)'
                . ' ON DUPLICATE KEY UPDATE',
                [
                    $this->name(),
                    $site->jobId->value,
                    $site->id->value,
                    ...$this->values($site),
                ],
            ),
            $this->changes($site),
        )));
    }

    #[Override]
    public function callAgain(JobSite $called): bool
    {
        return $this->change($called, new Fragment(
            '`call_count` = %d AND `call_finish_time` IS NOT NULL',
            [$called->callCount - 1],
        ));
    }

    #[Override]
    public function abandon(JobSite $left): bool
    {
        return $this->change($left, new Fragment(
            '`call_count` = %d AND `call_finish_time` IS NULL',
            [$left->callCount],
        ));
    }

    #[Override]
    public function find(JobId $jobId, SiteId $siteId): ?JobSite
    {
        if (! $this->schema->bringUpForReading()) {
            return null;
        }

        $rows = $this->connection->rows(
            $this->connection->prepare(
                new Fragment(
                    'SELECT * FROM %i WHERE `job_id` = %d AND `site_id` = %d',
                    [$this->name(), $jobId->value, $siteId->value],
                ),
            ),
        );

        return [] === $rows ? null : self::site($rows[0]);
    }

    #[Override]
    public function page(JobId $jobId, Query $query): Page
    {
        if (! $this->schema->bringUpForReading()) {
            return Page::ofNone(
                isTotalCountRequested: $query->isTotalCountRequested,
            );
        }

        $table = QueryableTable::ofColumns(
            $this->connection,
            [
                JobSiteFields::id()->name         => '`site_id`',
                JobSiteFields::conclusion()->name => '`conclusion`',
            ],
            JobSiteFields::id(),
        );

        return $table
            ->page(
                '*',
                new Fragment('%i', [$this->name()]),
                $query,
                new Fragment('`job_id` = %d', [$jobId->value]),
            )
            ->map(self::site(...));
    }

    #[Override]
    public function hasRunning(JobId $jobId): bool
    {
        return $this->schema->bringUpForReading()
            && null !== $this->connection->value(
                $this->connection->prepare(new Fragment(
                    'SELECT 1 FROM %i WHERE `job_id` = %d'
                        . ' AND `state` = %s LIMIT 1',
                    [
                        $this->name(),
                        $jobId->value,
                        JobSiteState::Running->value,
                    ],
                )),
            );
    }

    #[Override]
    public function callUnderWayCount(
        JobId $jobId,
        DateTimeImmutable $since,
    ): int {
        if (! $this->schema->bringUpForReading()) {
            return 0;
        }

        return (int) $this->connection->value(
            $this->connection->prepare(new Fragment(
                'SELECT COUNT(*) FROM %i WHERE `job_id` = %d AND `state` = %s'
                    . ' AND `call_finish_time` IS NULL AND `call_time` >= %s',
                [
                    $this->name(),
                    $jobId->value,
                    JobSiteState::Running->value,
                    $since,
                ],
            )),
        );
    }

    #[Override]
    public function firstWaiting(JobId $jobId): ?JobSite
    {
        if (! $this->schema->bringUpForReading()) {
            return null;
        }

        $rows = $this->connection->rows($this->connection->prepare(new Fragment(
            'SELECT * FROM %i WHERE `job_id` = %d AND `state` = %s'
                . ' AND `call_finish_time` IS NOT NULL'
                . ' ORDER BY `site_id` LIMIT 1',
            [$this->name(), $jobId->value, JobSiteState::Running->value],
        )));

        return [] === $rows ? null : self::site($rows[0]);
    }

    #[Override]
    public function stalled(JobId $jobId, DateTimeImmutable $before): array
    {
        if (! $this->schema->bringUpForReading()) {
            return [];
        }

        return array_map(
            self::site(...),
            $this->connection->rows($this->connection->prepare(new Fragment(
                'SELECT * FROM %i WHERE `job_id` = %d AND `state` = %s'
                    . ' AND `call_finish_time` IS NULL AND `call_time` < %s'
                    . ' ORDER BY `site_id`',
                [
                    $this->name(),
                    $jobId->value,
                    JobSiteState::Running->value,
                    $before,
                ],
            ))),
        );
    }

    /**
     * changes the row of a running site where the condition holds of it
     *
     * @return bool whether it did
     *
     * @throws DatabaseException
     */
    private function change(JobSite $site, Fragment $condition): bool
    {
        return $this->schema->bringUpForReading()
            && 1 === $this->connection->write(
                $this->connection->prepare(Fragment::joined(
                    ' ',
                    new Fragment('UPDATE %i SET', [$this->name()]),
                    $this->changes($site),
                    new Fragment(
                        'WHERE `job_id` = %d AND `site_id` = %d'
                            . ' AND `state` = %s AND',
                        [
                            $site->jobId->value,
                            $site->id->value,
                            JobSiteState::Running->value,
                        ],
                    ),
                    $condition,
                )),
            );
    }

    /**
     * the columns a transition of a site changes,
     * in the order of the columns of the table
     *
     * @return list<int|string|DateTimeImmutable|null>
     *
     * @throws DatabaseException
     */
    private function values(JobSite $site): array
    {
        return [
            $site->state->value,
            $site->conclusion?->value,
            $site->callCount,
            $site->startTime,
            $site->callTime,
            $site->callFinishTime,
            $site->finishTime,
            JsonColumn::encodedReason(
                $site->reason,
                Column::TEXT_CAPACITY_BYTES,
            ),
        ];
    }

    /**
     * @throws DatabaseException
     */
    private function changes(JobSite $site): Fragment
    {
        return new Fragment(
            '`state` = %s, `conclusion` = %s, `call_count` = %d, `start_time`'
                . ' = %s, `call_time` = %s, `call_finish_time` = %s,'
                . ' `finish_time` = %s, `reason` = %s',
            $this->values($site),
        );
    }

    /**
     * @throws DatabaseException when a time column holds no moment, or a column
     *                           a value the core does not keep there
     */
    private static function site(Row $row): JobSite
    {
        return Row::read(
            self::NAME,
            static fn(): JobSite => self::readSite($row),
        );
    }

    /**
     * @throws DatabaseException when a time column holds no moment
     */
    private static function readSite(Row $row): JobSite
    {
        $conclusion = $row->nullableText('conclusion');

        return new JobSite(
            new JobId($row->integer('job_id')),
            new SiteId($row->integer('site_id')),
            JobSiteState::from($row->text('state')),
            $row->integer('call_count'),
            $row->moment('start_time'),
            $row->moment('call_time'),
            $row->nullableMoment('call_finish_time'),
            $row->nullableMoment('finish_time'),
            $row->nullableReason('reason'),
            null === $conclusion ? null : Conclusion::from($conclusion),
        );
    }
}
