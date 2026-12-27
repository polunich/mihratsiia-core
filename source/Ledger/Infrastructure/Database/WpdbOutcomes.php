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
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Outcomes;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Result;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\RunOutcome;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Column;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Row;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Schema\Schema;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Table;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Json\JsonColumn;

/**
 * the outcomes as a table beside the ledger, with the lines each migration
 * logged, which go with their run (`ON DELETE CASCADE`).
 * an add creates the schema of the ledger where it is missing;
 * any other call finds nothing there
 */
final readonly class WpdbOutcomes implements Outcomes
{
    public const string NAME = 'mihratsiia_migration_outcomes';

    public function __construct(
        private Connection $connection,
        private Schema $schema,
    ) {}

    /**
     * the table as the schema of the ledger creates it
     */
    public static function table(Connection $connection): Table
    {
        return new Table(
            $connection->tableName(self::NAME),
            'CREATE TABLE IF NOT EXISTS %i ('
            . '`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,'
            . ' `run_id` bigint(20) unsigned NOT NULL,'
            . ' `extension_id` varchar(' . ExtensionId::MAXIMUM_LENGTH . ') '
            . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `migration_name` varchar(' . MigrationName::MAXIMUM_LENGTH
            . ') '
            . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `target_kind` varchar(' . Column::ENUM_VALUE_CAPACITY_BYTES
            . ') ' . Column::IDENTIFIER_CHARSET . ' DEFAULT NULL,'
            . ' `target_id` bigint(20) unsigned DEFAULT NULL,'
            . ' `result` varchar(' . Column::ENUM_VALUE_CAPACITY_BYTES . ') '
            . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `duration_milliseconds` bigint(20) unsigned NOT NULL DEFAULT 0,'
            . ' `error` text DEFAULT NULL,'
            . ' `messages` mediumtext DEFAULT NULL,'
            . ' PRIMARY KEY (`id`),'
            . ' KEY `run_id` (`run_id`),'
            . ' CONSTRAINT %i CHECK ((`target_kind` IS NULL)'
            . ' = (`target_id` IS NULL)'
            . " AND (`target_kind` = 'installation') = (`target_id` = 0)),"
            . " CONSTRAINT %i CHECK ((`result` = 'failed')"
            . ' = (`error` IS NOT NULL)'
            . ' AND (`error` IS NULL OR JSON_VALID(`error`))),'
            . ' CONSTRAINT %i CHECK (`messages` IS NULL'
            . ' OR JSON_VALID(`messages`)),'
            . ' FOREIGN KEY (`run_id`) REFERENCES %i (`id`) ON DELETE CASCADE'
            . ')',
            [
                $connection->checkName('mihratsiia_outcome_target'),
                $connection->checkName('mihratsiia_outcome_error'),
                $connection->checkName('mihratsiia_outcome_messages'),
                $connection->tableName(WpdbRuns::NAME),
            ],
        );
    }

    public function name(): string
    {
        return $this->connection->tableName(self::NAME);
    }

    #[Override]
    public function add(RunOutcome $outcome): void
    {
        $this->schema->ensure();
        $this->connection->write($this->connection->prepare(new Fragment(
            'INSERT INTO %i (`run_id`, `extension_id`, `migration_name`,'
                . ' `target_kind`, `target_id`, `result`,'
                . ' `duration_milliseconds`, `error`, `messages`)'
            . ' VALUES (%d, %s, %s, %s, %s, %s, %d, %s, %s)',
            [
                $this->name(),
                $outcome->runId->value,
                $outcome->migrationId->extensionId->value,
                $outcome->migrationId->migrationName->value,
                $outcome->target?->kind()->value,
                $outcome->target?->id(),
                $outcome->result->value,
                $outcome->durationMilliseconds,
                JsonColumn::encodedReason(
                    $outcome->error,
                    Column::TEXT_CAPACITY_BYTES,
                ),
                JsonColumn::encodedList(
                    $outcome->messages,
                    static fn(int $count): string
                        => sprintf('(%d more line(s) were left out)', $count),
                    Column::MEDIUMTEXT_CAPACITY_BYTES,
                ),
            ],
        )));
    }

    #[Override]
    public function of(RunId $runId): array
    {
        if (! $this->schema->bringUpForReading()) {
            return [];
        }

        return array_map(
            self::outcome(...),
            $this->connection->rows(
                $this->connection->prepare(
                    new Fragment(
                        'SELECT * FROM %i WHERE `run_id` = %d ORDER BY `id`',
                        [$this->name(), $runId->value],
                    ),
                ),
            ),
        );
    }

    /**
     * the outcome a row of the table holds, with the lines its column keeps
     *
     * @throws DatabaseException when `messages` holds no list of texts,
     *                           or a column a value the core
     *                           does not keep there
     */
    private static function outcome(Row $row): RunOutcome
    {
        return Row::read(
            self::NAME,
            static fn(): RunOutcome => self::readOutcome($row),
        );
    }

    /**
     * @throws DatabaseException when `messages` holds no list of texts
     */
    private static function readOutcome(Row $row): RunOutcome
    {
        return new RunOutcome(
            new RunId($row->integer('run_id')),
            new MigrationId(
                new ExtensionId($row->text('extension_id')),
                new MigrationName($row->text('migration_name')),
            ),
            self::target($row),
            Result::from($row->text('result')),
            $row->integer('duration_milliseconds'),
            $row->nullableReason('error'),
            self::messages($row),
        );
    }

    private static function target(Row $row): ?Target
    {
        $kind = $row->nullableText('target_kind');

        return null === $kind
            ? null
            : Target::of(TargetKind::from($kind), $row->integer('target_id'));
    }

    /**
     * the lines a migration logged, as the column keeps them
     *
     * @return list<string>
     *
     * @throws DatabaseException when `messages` holds no JSON,
     *                           or no list of texts
     */
    private static function messages(Row $row): array
    {
        $messages = JsonColumn::decodedList(
            'messages',
            $row->nullableText('messages'),
        );

        $texts = [];

        foreach ($messages as $message) {
            if (! is_string($message)) {
                throw JsonColumn::unreadable('messages');
            }

            $texts[] = $message;
        }

        return $texts;
    }
}
