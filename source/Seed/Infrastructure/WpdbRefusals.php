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

namespace Polunich\Mihratsiia\Core\Seed\Infrastructure;

use Override;
use Polunich\Mihratsiia\Core\Job\Infrastructure\WpdbJobSites;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Seed\Domain\Refusals\KeptRefusal;
use Polunich\Mihratsiia\Core\Seed\Domain\Refusals\RefusalFields;
use Polunich\Mihratsiia\Core\Seed\Domain\Refusals\Refusals;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Domain\UnitOfWork;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Column;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Queries\QueryableTable;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Row;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Schema\Schema;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Table;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Json\JsonColumn;

/**
 * the refusals in a table of the database:
 * a row is an extension whose seeds a job did not run on a site, and why
 *
 * @internal
 */
final readonly class WpdbRefusals implements Refusals
{
    public const string NAME = 'mihratsiia_seed_refusals';

    /**
     * @param UnitOfWork $unitOfWork the one of the process, which replaces
     *                               the refusals of a site all or none
     */
    public function __construct(
        private Connection $connection,
        private Schema $schema,
        private UnitOfWork $unitOfWork,
    ) {}

    /**
     * the table as the schema of the seeds creates it.
     * the kinds of target stand in one column, since they are read
     * with their refusal alone, and no query compares them.
     * the key `refusals` holds the refusals of a job in the order a page
     * reads them
     */
    public static function table(Connection $connection): Table
    {
        return new Table(
            $connection->tableName(self::NAME),
            'CREATE TABLE IF NOT EXISTS %i ('
            . '`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,'
            . ' `job_id` bigint(20) unsigned NOT NULL,'
            . ' `site_id` bigint(20) unsigned NOT NULL,'
            . ' `subject` varchar(' . ExtensionId::MAXIMUM_LENGTH . ') '
            . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `reason` text NOT NULL,'
            . ' `target_kinds` text NOT NULL,'
            . ' PRIMARY KEY (`id`),'
            . ' UNIQUE KEY `subject` (`job_id`, `site_id`, `subject`),'
            . ' KEY `refusals` (`job_id`, `id`),'
            . ' CONSTRAINT %i CHECK (JSON_VALID(`reason`)),'
            . ' CONSTRAINT %i CHECK (JSON_VALID(`target_kinds`)),'
            . ' FOREIGN KEY (`job_id`, `site_id`)'
            . ' REFERENCES %i (`job_id`, `site_id`) ON DELETE CASCADE'
            . ')',
            [
                $connection->checkName('mihratsiia_seed_refusal_reason'),
                $connection->checkName('mihratsiia_seed_refusal_targets'),
                $connection->tableName(WpdbJobSites::NAME),
            ],
        );
    }

    public function name(): string
    {
        return $this->connection->tableName(self::NAME);
    }

    /**
     * a refusal told again as it is kept stays,
     * so a call that changes nothing writes nothing
     */
    #[Override]
    public function replace(
        JobId $jobId,
        SiteId $siteId,
        array $refusals,
    ): void {
        $kept = [];
        $told = [];

        foreach ($this->page($jobId, $siteId, new Query())->items as $row) {
            $kept[] = self::values($row->refusal);
        }

        foreach ($refusals as $refusal) {
            $told[] = self::values($refusal);
        }

        $gone = self::without($kept, $told);
        $new  = self::without($told, $kept);

        if ([] === $gone && [] === $new) {
            return;
        }

        $this->schema->ensure();
        $this->unitOfWork->run(
            fn() => $this->write([$jobId->value, $siteId->value], $gone, $new),
        );
    }

    #[Override]
    public function page(JobId $jobId, ?SiteId $siteId, Query $query): Page
    {
        if (! $this->schema->bringUpForReading()) {
            return Page::ofNone(
                isTotalCountRequested: $query->isTotalCountRequested,
            );
        }

        $table = QueryableTable::ofColumns(
            $this->connection,
            [RefusalFields::id()->name => '`id`'],
            RefusalFields::id(),
        );

        return $table
            ->page(
                '*',
                new Fragment('%i', [$this->name()]),
                $query,
                self::scope($jobId, $siteId),
            )
            ->map(self::kept(...));
    }

    private static function scope(JobId $jobId, ?SiteId $siteId): Fragment
    {
        if (null === $siteId) {
            return new Fragment('`job_id` = %d', [$jobId->value]);
        }

        return new Fragment(
            '`job_id` = %d AND `site_id` = %d',
            [$jobId->value, $siteId->value],
        );
    }

    /**
     * @param array{int, int} $jobSite the ids of the job and of the site
     * @param list<array{string, string, string}> $gone
     * @param list<array{string, string, string}> $new
     *
     * @throws DatabaseException
     */
    private function write(array $jobSite, array $gone, array $new): void
    {
        foreach ($gone as [$subject]) {
            $this->connection->write($this->connection->prepare(new Fragment(
                'DELETE FROM %i WHERE `job_id` = %d AND `site_id` = %d'
                    . ' AND `subject` = %s',
                [$this->name(), ...$jobSite, $subject],
            )));
        }

        foreach ($new as $values) {
            $this->connection->write($this->connection->prepare(new Fragment(
                'INSERT INTO %i (`job_id`, `site_id`, `subject`, `reason`,'
                    . ' `target_kinds`) VALUES (%d, %d, %s, %s, %s)',
                [$this->name(), ...$jobSite, ...$values],
            )));
        }
    }

    /**
     * @param list<array{string, string, string}> $rows
     * @param list<array{string, string, string}> $others
     *
     * @return list<array{string, string, string}> the rows that are
     *                                             none of the others
     */
    private static function without(array $rows, array $others): array
    {
        return array_values(
            array_filter(
                $rows,
                static fn(array $row): bool => ! in_array($row, $others, true),
            ),
        );
    }

    /**
     * the subject, the reason and the kinds of target as the columns keep them
     *
     * @return array{string, string, string}
     */
    private static function values(Refusal $refusal): array
    {
        return [
            $refusal->subject,
            JsonColumn::encodedReason(
                $refusal->reason,
                Column::TEXT_CAPACITY_BYTES,
            ),
            JsonColumn::encoded(
                array_map(
                    static fn(TargetKind $kind): string => $kind->value,
                    $refusal->targetKinds,
                ),
            ),
        ];
    }

    /**
     * @throws DatabaseException when a column holds a value the core
     *                           does not keep there
     */
    private static function kept(Row $row): KeptRefusal
    {
        return Row::read(
            self::NAME,
            static fn(): KeptRefusal => self::readKept($row),
        );
    }

    /**
     * @throws DatabaseException when `reason` holds no reason,
     *                           or `target_kinds` no list of texts
     */
    private static function readKept(Row $row): KeptRefusal
    {
        $reason = JsonColumn::reason(
            JsonColumn::decoded($row->text('reason')),
        );

        if (null === $reason) {
            throw JsonColumn::unreadable('reason');
        }

        return new KeptRefusal(
            $row->integer('id'),
            new JobId($row->integer('job_id')),
            new SiteId($row->integer('site_id')),
            Refusal::ofSubject(
                $row->text('subject'),
                $reason,
                array_map(
                    TargetKind::from(...),
                    JsonColumn::decodedTexts(
                        'target_kinds',
                        $row->text('target_kinds'),
                    ),
                ),
            ),
        );
    }
}
