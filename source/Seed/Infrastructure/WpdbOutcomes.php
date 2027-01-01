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

use DateTimeImmutable;
use Override;
use Polunich\Mihratsiia\Core\Job\Infrastructure\WpdbJobs;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Migration\Infrastructure\TargetColumns;
use Polunich\Mihratsiia\Core\Seed\Domain\Identity\SeedId;
use Polunich\Mihratsiia\Core\Seed\Domain\Identity\SeedName;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\KeptOutcome;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\Outcome;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\OutcomeFields;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\Outcomes;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\State;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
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
 * the outcomes of the seeds as a table beside the jobs,
 * a row each per job and target, which goes with its job (`ON DELETE CASCADE`).
 * the cursor of a batched seed goes in as base64,
 * whose alphabet every charset holds; a list leaves it out
 */
final readonly class WpdbOutcomes implements Outcomes
{
    public const string NAME = 'mihratsiia_seed_outcomes';

    /**
     * every column but `progress`
     */
    private const string COLUMNS
        = '`id`, `job_id`, `extension_id`, `seed_name`, `target_kind`,'
        . ' `target_id`, `state`, `start_time`, `finish_time`, `error`,'
        . ' `messages`';

    /**
     * the row of a seed on a target in a job, by the unique key
     */
    private const string OF_SEED = '`job_id` = %d AND `target_kind` = %s'
        . ' AND `target_id` = %d AND `extension_id` = %s AND `seed_name` = %s';

    /**
     * @param UnitOfWork $unitOfWork the one of the process, which keeps
     *                               a cursor and its outcome both or neither
     */
    public function __construct(
        private Connection $connection,
        private Schema $schema,
        private UnitOfWork $unitOfWork,
    ) {}

    /**
     * the table as the schema of the seeds creates it.
     * `progress` is a `mediumtext`, since the base64 of the longest cursor
     * is past what a `text` holds.
     * the keys `outcomes` and `state` hold the outcomes of a job,
     * and those in one state, in the order a page reads them
     */
    public static function table(Connection $connection): Table
    {
        return new Table(
            $connection->tableName(self::NAME),
            'CREATE TABLE IF NOT EXISTS %i ('
            . '`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,'
            . ' `job_id` bigint(20) unsigned NOT NULL,'
            . ' `extension_id` varchar(' . ExtensionId::MAXIMUM_LENGTH . ') '
            . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `seed_name` varchar(' . SeedName::MAXIMUM_LENGTH . ') '
            . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `target_kind` varchar(' . Column::ENUM_VALUE_CAPACITY_BYTES
            . ') ' . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `target_id` bigint(20) unsigned NOT NULL,'
            . ' `state` varchar(' . Column::ENUM_VALUE_CAPACITY_BYTES . ') '
            . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `start_time` datetime NOT NULL,'
            . ' `finish_time` datetime DEFAULT NULL,'
            . ' `error` text DEFAULT NULL,'
            . ' `messages` mediumtext NOT NULL,'
            . ' `progress` mediumtext DEFAULT NULL,'
            . ' PRIMARY KEY (`id`),'
            . ' UNIQUE KEY `seed` (`job_id`, `target_kind`, `target_id`,'
            . ' `extension_id`, `seed_name`),'
            . ' KEY `outcomes` (`job_id`, `id`),'
            . ' KEY `state` (`job_id`, `state`, `id`),'
            . " CONSTRAINT %i CHECK ((`target_kind` = 'installation')"
            . ' = (`target_id` = 0)),'
            . " CONSTRAINT %i CHECK ((`state` IN ('completed', 'failed'))"
            . ' = (`finish_time` IS NOT NULL)),'
            . " CONSTRAINT %i CHECK ((`state` = 'failed')"
            . ' = (`error` IS NOT NULL)'
            . ' AND (`error` IS NULL OR JSON_VALID(`error`))),'
            . ' CONSTRAINT %i CHECK (JSON_VALID(`messages`)),'
            . " CONSTRAINT %i CHECK ((`progress` IS NULL AND `state` <> 'paused')"
            . ' OR (`progress` IS NOT NULL'
            . " AND `state` IN ('running', 'paused'))),"
            . ' FOREIGN KEY (`job_id`) REFERENCES %i (`id`) ON DELETE CASCADE'
            . ')',
            [
                $connection->checkName('mihratsiia_seed_outcome_target'),
                $connection->checkName('mihratsiia_seed_outcome_finish'),
                $connection->checkName('mihratsiia_seed_outcome_error'),
                $connection->checkName('mihratsiia_seed_outcome_messages'),
                $connection->checkName('mihratsiia_seed_outcome_progress'),
                $connection->tableName(WpdbJobs::NAME),
            ],
        );
    }

    public function name(): string
    {
        return $this->connection->tableName(self::NAME);
    }

    #[Override]
    public function add(JobId $jobId, Outcome $outcome): void
    {
        $this->schema->ensure();
        $this->connection->write($this->connection->prepare(new Fragment(
            'INSERT INTO %i (`job_id`, `target_kind`, `target_id`,'
                . ' `extension_id`, `seed_name`, `start_time`, `state`,'
                . ' `finish_time`, `error`, `messages`)'
            . ' VALUES (%d, %s, %d, %s, %s, %s, %s, %s, %s, %s)',
            [
                $this->name(),
                ...self::key($jobId, $outcome->seedId, $outcome->target),
                $outcome->startTime,
                ...self::values($outcome),
            ],
        )));
    }

    /**
     * the cursor goes in with a statement of its own, which leaves it
     * the most room in the longest one a server takes,
     * and first, since no outcome is paused without one
     */
    #[Override]
    public function change(
        JobId $jobId,
        Outcome $outcome,
        ?string $cursor,
    ): void {
        $key = self::key($jobId, $outcome->seedId, $outcome->target);

        if (null === $cursor) {
            $this->write('`progress` = NULL', $outcome, $key);

            return;
        }

        $this->unitOfWork->run(
            fn() => $this->writeWithCursor($outcome, $cursor, $key),
        );
    }

    #[Override]
    public function at(JobId $jobId, Target $target): array
    {
        if (! $this->schema->bringUpForReading()) {
            return [];
        }

        $rows = $this->connection->rows($this->connection->prepare(new Fragment(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE `job_id` = %d'
                . ' AND `target_kind` = %s AND `target_id` = %d',
            [
                $this->name(),
                $jobId->value,
                $target->kind()->value,
                $target->id(),
            ],
        )));
        $outcomes = [];

        foreach ($rows as $row) {
            $outcome = self::kept($row)->outcome;

            $outcomes[$outcome->seedId->label()] = $outcome;
        }

        return $outcomes;
    }

    #[Override]
    public function cursor(
        JobId $jobId,
        SeedId $seedId,
        Target $target,
    ): ?string {
        if (! $this->schema->bringUpForReading()) {
            return null;
        }

        $rows = $this->connection->rows(
            $this->connection->prepare(new Fragment(
                'SELECT `progress` FROM %i WHERE ' . self::OF_SEED,
                [$this->name(), ...self::key($jobId, $seedId, $target)],
            )),
        );
        $stored = [] === $rows ? null : $rows[0]->nullableText('progress');

        if (null === $stored) {
            return null;
        }

        $cursor = base64_decode($stored, true);

        if (false === $cursor) {
            throw JsonColumn::unreadable('progress');
        }

        return $cursor;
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
                OutcomeFields::id()->name    => '`id`',
                OutcomeFields::state()->name => '`state`',
            ],
            OutcomeFields::id(),
        );

        return $table
            ->page(
                self::COLUMNS,
                new Fragment('%i', [$this->name()]),
                $query,
                new Fragment('`job_id` = %d', [$jobId->value]),
            )
            ->map(self::kept(...));
    }

    /**
     * @param list<string|int> $key
     *
     * @throws DatabaseException
     */
    private function writeWithCursor(
        Outcome $outcome,
        string $cursor,
        array $key,
    ): void {
        $this->connection->writeLong(
            $this->connection->prepare(new Fragment(
                'UPDATE %i SET `progress` = %s WHERE ' . self::OF_SEED,
                [$this->name(), base64_encode($cursor), ...$key],
            )),
        );
        $this->write('`progress` = `progress`', $outcome, $key);
    }

    /**
     * @param literal-string $progress what becomes of the cursor
     * @param list<int|string> $key
     *
     * @throws DatabaseException
     */
    private function write(
        string $progress,
        Outcome $outcome,
        array $key,
    ): void {
        $this->connection->write($this->connection->prepare(new Fragment(
            'UPDATE %i SET `state` = %s, `finish_time` = %s, `error` = %s,'
                . ' `messages` = %s, ' . $progress
                . ' WHERE ' . self::OF_SEED,
            [$this->name(), ...self::values($outcome), ...$key],
        )));
    }

    /**
     * the values `OF_SEED` compares, in its order
     *
     * @return list<int|string>
     */
    private static function key(
        JobId $jobId,
        SeedId $seedId,
        Target $target,
    ): array {
        return [
            $jobId->value,
            $target->kind()->value,
            $target->id(),
            $seedId->extensionId->value,
            $seedId->seedName->value,
        ];
    }

    /**
     * what a call changes of a row: the state, the finish time,
     * the error and the messages
     *
     * @return list<string|DateTimeImmutable|null>
     */
    private static function values(Outcome $outcome): array
    {
        return [
            $outcome->state->value,
            $outcome->finishTime,
            JsonColumn::encodedReason(
                $outcome->error,
                Column::TEXT_CAPACITY_BYTES,
            ),
            JsonColumn::encodedLines(
                $outcome->messages,
                Column::MEDIUMTEXT_CAPACITY_BYTES,
            ),
        ];
    }

    /**
     * @throws DatabaseException when `messages` holds no list of texts,
     *                           a time column no moment,
     *                           or a column a value the core
     *                           does not keep there
     */
    private static function kept(Row $row): KeptOutcome
    {
        return Row::read(
            self::NAME,
            static fn(): KeptOutcome => self::readKept($row),
        );
    }

    /**
     * @throws DatabaseException when `messages` holds no list of texts,
     *                           or a time column no moment
     */
    private static function readKept(Row $row): KeptOutcome
    {
        return new KeptOutcome(
            $row->integer('id'),
            new JobId($row->integer('job_id')),
            new Outcome(
                new SeedId(
                    new ExtensionId($row->text('extension_id')),
                    new SeedName($row->text('seed_name')),
                ),
                TargetColumns::target($row),
                State::from($row->text('state')),
                $row->moment('start_time'),
                $row->nullableMoment('finish_time'),
                $row->nullableReason('error'),
                JsonColumn::decodedTexts('messages', $row->text('messages')),
            ),
        );
    }
}
