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

use LogicException;
use Override;
use Polunich\Mihratsiia\Core\Job\Infrastructure\WpdbJobs;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Reports\RunCounts;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Run;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunFields;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunKind;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Runs;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunState;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\EntryPoint;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Trigger;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Window;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\NetworkId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Column;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Queries\NetworkScope;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Queries\QueryableTable;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Row;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Schema\Schema;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Table;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Json\JsonColumn;

/**
 * the runs as a table beside the ledger:
 * every change made, where the ledger holds what is applied now.
 * what a run came to is a column beside its counts,
 * by which a query filters the runs.
 * a save creates the schema of the ledger where it is missing;
 * any other call finds nothing there
 */
final readonly class WpdbRuns implements Runs
{
    public const string NAME = 'mihratsiia_migration_runs';

    /**
     * the counts of a run (`RunCounts`), summed over the runs of a group
     */
    private const string COUNT_SUMS = 'SUM(`changed_count`) AS `changed_count`,'
        . ' SUM(`failed_count`) AS `failed_count`,'
        . ' SUM(`refusal_count`) AS `refusal_count`';

    public function __construct(
        private Connection $connection,
        private Schema $schema,
        private Networks $networks,
        private NetworkScope $networkScope,
    ) {}

    /**
     * the table as the schema of the ledger creates it. the runs
     * of a network are read by `network_id`, and those of a conclusion
     * by `network_conclusion`. the key `job_counts` holds the counts
     * themselves, so the sums over the jobs of a page, each of as many runs
     * as the network has sites, read no row. neither the job of a run
     * nor the run it undoes goes while the run names it
     */
    public static function table(Connection $connection): Table
    {
        return new Table(
            $connection->tableName(self::NAME),
            'CREATE TABLE IF NOT EXISTS %i ('
            . '`id` bigint(20) unsigned NOT NULL,'
            . ' `network_id` bigint(20) unsigned NOT NULL,'
            . ' `job_id` bigint(20) unsigned NOT NULL,'
            . ' `kind` varchar(' . Column::ENUM_VALUE_CAPACITY_BYTES . ') '
            . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `site_id` bigint(20) unsigned NOT NULL,'
            . ' `entry_point` varchar(' . Column::ENUM_VALUE_CAPACITY_BYTES
            . ') '
            . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `trigger` varchar(' . Column::ENUM_VALUE_CAPACITY_BYTES . ') '
            . Column::IDENTIFIER_CHARSET . ' DEFAULT NULL,'
            . ' `user_id` bigint(20) unsigned NOT NULL DEFAULT 0,'
            . ' `application_password_uuid` char(' . Origin::UUID_LENGTH . ') '
            . Column::IDENTIFIER_CHARSET
            . ' DEFAULT NULL,'
            . ' `undone_run_id` bigint(20) unsigned DEFAULT NULL,'
            . ' `state` varchar(' . Column::ENUM_VALUE_CAPACITY_BYTES . ') '
            . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `is_complete` tinyint(1) DEFAULT NULL,'
            . ' `conclusion` varchar(' . Column::ENUM_VALUE_CAPACITY_BYTES
            . ') ' . Column::IDENTIFIER_CHARSET . ' DEFAULT NULL,'
            . ' `changed_count` int(10) unsigned DEFAULT NULL,'
            . ' `failed_count` int(10) unsigned DEFAULT NULL,'
            . ' `refusal_count` int(10) unsigned DEFAULT NULL,'
            . ' `refusals` text DEFAULT NULL,'
            . ' `start_time` datetime NOT NULL,'
            . ' `finish_time` datetime DEFAULT NULL,'
            . ' PRIMARY KEY (`id`),'
            . ' KEY `job_id` (`job_id`),'
            . ' KEY `site_id` (`site_id`),'
            . ' KEY `network_id` (`network_id`),'
            . ' KEY `network_conclusion` (`network_id`, `conclusion`),'
            . ' KEY `job_counts` (`job_id`, `site_id`, `conclusion`,'
            . ' `changed_count`, `failed_count`, `refusal_count`),'
            . ' KEY `user_id` (`user_id`),'
            . ' KEY `undone_run_id` (`undone_run_id`),'
            . " CONSTRAINT %i CHECK ((`state` = 'finished'"
            . ' AND `finish_time` IS NOT NULL AND `conclusion` IS NOT NULL'
            . ' AND `changed_count` IS NOT NULL AND `failed_count` IS NOT NULL'
            . ' AND `refusal_count` IS NOT NULL)'
            . " OR (`state` <> 'finished'"
            . ' AND `finish_time` IS NULL AND `is_complete` IS NULL'
            . ' AND `conclusion` IS NULL AND `changed_count` IS NULL'
            . ' AND `failed_count` IS NULL AND `refusal_count` IS NULL)),'
            . ' CONSTRAINT %i CHECK (`is_complete` IS NULL'
            . " OR `kind` IN ('migrate', 'rollback')),"
            . " CONSTRAINT %i CHECK ((`kind` = 'rollback')"
            . ' = (`undone_run_id` IS NOT NULL)),'
            . ' CONSTRAINT %i CHECK (`refusals` IS NULL'
            . ' OR JSON_VALID(`refusals`)),'
            . ' FOREIGN KEY (`job_id`) REFERENCES %i (`id`) ON DELETE RESTRICT,'
            . ' FOREIGN KEY (`undone_run_id`) REFERENCES %i (`id`)'
            . ' ON DELETE RESTRICT'
            . ')',
            [
                $connection->checkName('mihratsiia_run_finish'),
                $connection->checkName('mihratsiia_run_completeness'),
                $connection->checkName('mihratsiia_run_undone_run'),
                $connection->checkName('mihratsiia_run_refusals'),
                $connection->tableName(WpdbJobs::NAME),
                $connection->tableName(self::NAME),
            ],
        );
    }

    /**
     * the upgrade that lets a rollback tell whether it was complete:
     * one that finished before the upgrade was,
     * since no time limit stopped it.
     * a table that is not there is left so
     *
     * @throws DatabaseException
     */
    public static function tellCompletenessOfRollbacks(
        Connection $connection,
    ): void {
        $name = $connection->tableName(self::NAME);

        if (! $connection->hasTable($name)) {
            return;
        }

        $check = $connection->checkName('mihratsiia_run_completeness');

        $connection->write($connection->prepare(new Fragment(
            'ALTER TABLE %i DROP CONSTRAINT %i,'
                . ' ADD CONSTRAINT %i CHECK (`is_complete` IS NULL'
                . " OR `kind` IN ('migrate', 'rollback'))",
            [$name, $check, $check],
        )));
        $connection->write($connection->prepare(new Fragment(
            'UPDATE %i SET `is_complete` = 1'
                . ' WHERE `kind` = %s AND `state` = %s'
                . ' AND `is_complete` IS NULL',
            [$name, RunKind::RollBack->value, RunState::Finished->value],
        )));
    }

    /**
     * the upgrade of the trigger `check`, by which version 6 of the tables
     * keeps `Trigger::PageLoad`: a run left with it could not be read.
     * a table that is not there is left so
     *
     * @throws DatabaseException
     */
    public static function renameTriggerOfPageLoad(
        Connection $connection,
    ): void {
        $name = $connection->tableName(self::NAME);

        if (! $connection->hasTable($name)) {
            return;
        }

        $connection->write($connection->prepare(new Fragment(
            'UPDATE %i SET `trigger` = %s WHERE `trigger` = %s',
            [$name, Trigger::PageLoad->value, 'check'],
        )));
    }

    public function name(): string
    {
        return $this->connection->tableName(self::NAME);
    }

    #[Override]
    public function highestId(): ?RunId
    {
        if (! $this->schema->bringUpForReading()) {
            return null;
        }

        return $this->highest(
            new Fragment('SELECT MAX(`id`) FROM %i', [$this->name()]),
        );
    }

    #[Override]
    public function latestId(): ?RunId
    {
        if (! $this->schema->bringUpForReading()) {
            return null;
        }

        return $this->highest(new Fragment(
            'SELECT MAX(`id`) FROM %i WHERE `network_id` = %d',
            [$this->name(), $this->networks->servedId()->value],
        ));
    }

    #[Override]
    public function lastApplyingId(
        array $extensionIds,
        string $excludedPrefix,
    ): ?RunId {
        if ([] === $extensionIds || ! $this->schema->bringUpForReading()) {
            return null;
        }

        $last = $this->connection->value(
            $this->connection->prepare(Fragment::joined(
                ' ',
                new Fragment(
                    'SELECT MAX(`run`.`id`) FROM %i AS `entry`'
                        . ' JOIN %i AS `run`'
                        . ' ON `run`.`id` = `entry`.`applying_run_id`'
                        . ' WHERE `entry`.`migration_name` NOT LIKE %s'
                        . ' AND `entry`.`extension_id` IN ('
                        . Connection::placeholders($extensionIds) . ') AND',
                    [
                        $this->connection->tableName(WpdbEntries::NAME),
                        $this->name(),
                        $this->connection->startingWith($excludedPrefix),
                        ...array_map(
                            static fn(ExtensionId $id): string => $id->value,
                            $extensionIds,
                        ),
                    ],
                ),
                $this->networkScope->ofNetwork('`run`.`network_id`'),
            )),
        );

        if (null === $last) {
            return null;
        }

        return Row::read(
            self::NAME,
            static fn(): RunId => new RunId((int) $last),
        );
    }

    #[Override]
    public function undoneId(JobId $jobId, SiteId $siteId): ?RunId
    {
        if (! $this->schema->bringUpForReading()) {
            return null;
        }

        $undone = $this->connection->value(
            $this->connection->prepare(new Fragment(
                'SELECT `undone_run_id` FROM %i'
                    . ' WHERE `job_id` = %d AND `site_id` = %d'
                    . ' AND `undone_run_id` IS NOT NULL'
                    . ' ORDER BY `id` DESC LIMIT 1',
                [$this->name(), $jobId->value, $siteId->value],
            )),
        );

        if (null === $undone) {
            return null;
        }

        return Row::read(
            self::NAME,
            static fn(): RunId => new RunId((int) $undone),
        );
    }

    /**
     * @throws LogicException when the run is abandoned
     * @throws DatabaseException
     */
    #[Override]
    public function save(Run $run): void
    {
        if (RunState::Abandoned === $run->state) {
            throw new LogicException(
                'an abandoned run is read from the lock, never recorded',
            );
        }

        $values = [
            $run->networkId->value,
            $run->jobId->value,
            $run->kind->value,
            $run->siteId->value,
            $run->origin->entryPoint->value,
            $run->origin->trigger?->value,
            $run->origin->userId,
            $run->origin->applicationPasswordUuid,
            $run->undoneRunId?->value,
            $run->state->value,
            null === $run->isComplete ? null : (int) $run->isComplete,
            $run->counts?->conclusion()->value,
            $run->counts?->changedCount,
            $run->counts?->failedCount,
            $run->counts?->refusalCount,
            self::storedRefusals($run->refusals),
            $run->startTime,
            $run->finishTime,
        ];

        $this->schema->ensure();
        $this->connection->write($this->connection->prepare(new Fragment(
            'INSERT INTO %i (`id`, `network_id`, `job_id`, `kind`, `site_id`,'
                . ' `entry_point`, `trigger`, `user_id`,'
                . ' `application_password_uuid`,'
            . ' `undone_run_id`, `state`, `is_complete`, `conclusion`,'
            . ' `changed_count`, `failed_count`, `refusal_count`,'
            . ' `refusals`, `start_time`, `finish_time`)'
            . ' VALUES (%d, %d, %d, %s, %d, %s, %s, %d, %s, %s, %s, %s, %s, %s,'
            . ' %s, %s, %s, %s, %s)'
            . ' ON DUPLICATE KEY UPDATE `network_id` = %d, `job_id` = %d,'
            . ' `kind` = %s, `site_id` = %d, `entry_point` = %s,'
            . ' `trigger` = %s, `user_id` = %d,'
            . ' `application_password_uuid` = %s, `undone_run_id` = %s, `state`'
            . ' = %s, `is_complete` = %s, `conclusion` = %s,'
            . ' `changed_count` = %s, `failed_count` = %s, `refusal_count`'
            . ' = %s, `refusals` = %s, `start_time` = %s, `finish_time` = %s',
            [$this->name(), $run->id->value, ...$values, ...$values],
        )));
    }

    #[Override]
    public function find(RunId $id): ?Run
    {
        if (! $this->schema->bringUpForReading()) {
            return null;
        }

        $rows = $this->connection->rows(
            $this->connection->prepare(Fragment::joined(
                ' AND ',
                new Fragment(
                    'SELECT * FROM %i WHERE `id` = %d',
                    [$this->name(), $id->value],
                ),
                $this->networkScope->ofNetwork('`network_id`'),
            )),
        );

        return [] === $rows ? null : self::run($rows[0]);
    }

    #[Override]
    public function page(?JobId $jobId, ?SiteId $siteId, Query $query): Page
    {
        if (! $this->schema->bringUpForReading()) {
            return Page::ofNone(
                isTotalCountRequested: $query->isTotalCountRequested,
            );
        }

        $table = QueryableTable::ofColumns(
            $this->connection,
            [
                RunFields::id()->name         => '`id`',
                RunFields::conclusion()->name => '`conclusion`',
            ],
            RunFields::id(),
        );

        return $table
            ->page(
                '*',
                new Fragment('%i', [$this->name()]),
                $query,
                $this->scope($jobId, $siteId),
            )
            ->map(self::run(...));
    }

    #[Override]
    public function ofUser(int $userId, Window $window): Page
    {
        if (! $this->schema->bringUpForReading()) {
            return new Page([], null, isLast: true);
        }

        return $this->connection
            ->page(
                Fragment::joined(
                    '',
                    new Fragment(
                        'SELECT * FROM %i WHERE `user_id` = %d AND ',
                        [$this->name(), $userId],
                    ),
                    $this->networkScope->ofNetwork('`network_id`'),
                    ' ORDER BY `id`',
                ),
                $window,
            )
            ->map(self::run(...));
    }

    #[Override]
    public function countsOfJobs(array $jobIds): array
    {
        if ([] === $jobIds || ! $this->schema->bringUpForReading()) {
            return [];
        }

        $values = self::jobIdValues($jobIds);
        $rows   = $this->connection->rows($this->connection->prepare(
            new Fragment(
                'SELECT `job_id`, ' . self::COUNT_SUMS . ' FROM %i'
                    . ' WHERE `job_id` IN (' . Connection::placeholders($values)
                    . ') AND `conclusion` IS NOT NULL GROUP BY `job_id`',
                [$this->name(), ...$values],
            ),
        ));
        $counts = [];

        foreach ($rows as $row) {
            $counts[$row->integer('job_id')] = self::counts($row);
        }

        return $counts;
    }

    #[Override]
    public function countsOfJobSites(array $jobSites): array
    {
        if ([] === $jobSites || ! $this->schema->bringUpForReading()) {
            return [];
        }

        $rows = $this->connection->rows(
            $this->connection->prepare(Fragment::joined(
                ' ',
                new Fragment(
                    'SELECT `job_id`, `site_id`, ' . self::COUNT_SUMS
                        . ' FROM %i WHERE `conclusion` IS NOT NULL AND (',
                    [$this->name()],
                ),
                Fragment::joined(
                    ' OR ',
                    ...array_map(self::jobSiteCondition(...), $jobSites),
                ),
                ') GROUP BY `job_id`, `site_id`',
            )),
        );
        $counts = [];

        foreach ($rows as $row) {
            $jobId                   = $row->integer('job_id');
            $siteId                  = $row->integer('site_id');
            $counts[$jobId][$siteId] = self::counts($row);
        }

        return $counts;
    }

    #[Override]
    public function namedRunsPerJob(array $jobIds): array
    {
        if ([] === $jobIds || ! $this->schema->bringUpForReading()) {
            return [];
        }

        $values  = self::jobIdValues($jobIds);
        $entries = $this->connection->tableName(WpdbEntries::NAME);
        $rows    = $this->connection->rows($this->connection->prepare(
            new Fragment(
                'SELECT `job_id`, COUNT(*) AS `run_count` FROM %i AS `runs`'
                    . ' WHERE `job_id` IN (' . Connection::placeholders($values)
                    . ') AND (EXISTS (SELECT 1 FROM %i AS `entries`'
                    . ' WHERE `entries`.`run_id` = `runs`.`id`)'
                    . ' OR EXISTS (SELECT 1 FROM %i AS `entries`'
                    . ' WHERE `entries`.`applying_run_id` = `runs`.`id`))'
                    . ' GROUP BY `job_id` ORDER BY `job_id`',
                [$this->name(), ...$values, $entries, $entries],
            ),
        ));
        $counts = [];

        foreach ($rows as $row) {
            $counts[$row->integer('job_id')] = $row->integer('run_count');
        }

        return $counts;
    }

    #[Override]
    public function undoneRunsPerJob(array $jobIds): array
    {
        if ([] === $jobIds || ! $this->schema->bringUpForReading()) {
            return [];
        }

        $values       = self::jobIdValues($jobIds);
        $placeholders = Connection::placeholders($values);

        $rows = $this->connection->rows($this->connection->prepare(
            new Fragment(
                'SELECT `undone`.`job_id`, `undoing`.`job_id` AS'
                    . ' `undoing_job_id`,'
                    . ' COUNT(DISTINCT `undone`.`id`) AS `run_count`'
                    . ' FROM %i AS `undone` JOIN %i AS `undoing`'
                    . ' ON `undoing`.`undone_run_id` = `undone`.`id`'
                    . ' WHERE `undone`.`job_id` IN (' . $placeholders . ')'
                    . ' AND `undoing`.`job_id` NOT IN (' . $placeholders . ')'
                    . ' GROUP BY `undone`.`job_id`, `undoing`.`job_id`'
                    . ' ORDER BY `undone`.`job_id`, `undoing`.`job_id`',
                [$this->name(), $this->name(), ...$values, ...$values],
            ),
        ));
        $counts = [];

        foreach ($rows as $row) {
            $counts[] = [
                'jobId'        => new JobId($row->integer('job_id')),
                'undoingJobId' => new JobId($row->integer('undoing_job_id')),
                'runCount'     => $row->integer('run_count'),
            ];
        }

        return $counts;
    }

    #[Override]
    public function removeOfJobs(array $jobIds): void
    {
        if ([] === $jobIds || ! $this->schema->bringUpForReading()) {
            return;
        }

        $values = self::jobIdValues($jobIds);

        // the key of the run undone is checked as each row goes, and a run
        // that undoes another takes an id above it: the highest go first
        $this->connection->write($this->connection->prepare(new Fragment(
            'DELETE FROM %i WHERE `job_id` IN ('
                . Connection::placeholders($values) . ') ORDER BY `id` DESC',
            [$this->name(), ...$values],
        )));
    }

    #[Override]
    public function anonymize(int $userId): int
    {
        return $this->anonymizeWhere(Fragment::joined(
            ' AND ',
            new Fragment('`user_id` = %d', [$userId]),
            $this->networkScope->ofNetwork('`network_id`'),
        ));
    }

    #[Override]
    public function anonymizeInEveryNetwork(int $userId): int
    {
        return $this->anonymizeWhere(
            new Fragment('`user_id` = %d', [$userId]),
        );
    }

    /**
     * @return int the runs changed
     *
     * @throws DatabaseException
     */
    private function anonymizeWhere(Fragment $condition): int
    {
        if (! $this->schema->bringUpForReading()) {
            return 0;
        }

        return $this->connection->write(
            $this->connection->prepare(Fragment::joined(
                ' ',
                new Fragment(
                    'UPDATE %i SET `user_id` = 0,'
                        . ' `application_password_uuid` = NULL WHERE',
                    [$this->name()],
                ),
                $condition,
            )),
        );
    }

    /**
     * the condition of the runs of the network, of the job and the site
     * where they are named, whose keys find the rows then
     *
     * @throws DatabaseException
     */
    private function scope(?JobId $jobId, ?SiteId $siteId): Fragment
    {
        if (null === $jobId && null === $siteId) {
            return $this->networkScope->ofNetworkIn($this->name());
        }

        return Fragment::joined(' AND ', ...array_values(array_filter([
            null === $jobId
                ? null
                : new Fragment('`job_id` = %d', [$jobId->value]),
            null === $siteId
                ? null
                : new Fragment('`site_id` = %d', [$siteId->value]),
            $this->networkScope->ofNetwork('`network_id`'),
        ])));
    }

    /**
     * the refusals of a run as the column keeps them,
     * null where the run has none
     *
     * @param list<Refusal> $refusals
     */
    private static function storedRefusals(array $refusals): ?string
    {
        if ([] === $refusals) {
            return null;
        }

        return JsonColumn::encodedList(
            array_map(self::storedRefusal(...), $refusals),
            self::storedRefusalsLeftOut(...),
            Column::TEXT_CAPACITY_BYTES,
        );
    }

    /**
     * the refusal that stands in the column for the refusals left out of it
     *
     * @return array{
     *     subject: string,
     *     reason: array{code: string, parameters: array<string, string|int>},
     *     targetKinds?: list<string>,
     * }
     */
    private static function storedRefusalsLeftOut(int $count): array
    {
        $reason = new Reason(Runs::REFUSALS_LEFT_OUT, ['count' => $count]);

        return self::storedRefusal(Refusal::ofRun($reason));
    }

    /**
     * a refusal as the column keeps it: the subject, the reason as JSON
     * keeps one, and the kinds of target it holds back where it holds any,
     * so a refusal that holds none takes no room of the column for them
     *
     * @return array{
     *     subject: string,
     *     reason: array{code: string, parameters: array<string, string|int>},
     *     targetKinds?: list<string>,
     * }
     */
    private static function storedRefusal(Refusal $refusal): array
    {
        $stored = [
            'subject' => $refusal->subject,
            'reason'  => JsonColumn::reasonFields($refusal->reason),
        ];

        if ([] !== $refusal->targetKinds) {
            $stored['targetKinds'] = array_map(
                static fn(TargetKind $kind): string => $kind->value,
                $refusal->targetKinds,
            );
        }

        return $stored;
    }

    /**
     * a refusal the column keeps
     *
     * @throws DatabaseException when the item is of no form a refusal
     *                           is kept in
     */
    private static function refusal(mixed $stored): Refusal
    {
        if (! is_array($stored) || ! is_string($stored['subject'] ?? null)) {
            throw JsonColumn::unreadable('refusals');
        }

        $reason      = JsonColumn::reason($stored['reason'] ?? null);
        $targetKinds = self::targetKinds($stored['targetKinds'] ?? []);

        if (null === $reason || null === $targetKinds) {
            throw JsonColumn::unreadable('refusals');
        }

        return Refusal::ofSubject($stored['subject'], $reason, $targetKinds);
    }

    /**
     * the kinds of target a refusal is kept with,
     * null where the value is no list of them
     *
     * @return list<TargetKind>|null
     */
    private static function targetKinds(mixed $stored): ?array
    {
        if (! is_array($stored) || ! array_is_list($stored)) {
            return null;
        }

        $kinds = [];

        foreach ($stored as $value) {
            $kind = is_string($value) ? TargetKind::tryFrom($value) : null;

            if (null === $kind) {
                return null;
            }

            $kinds[] = $kind;
        }

        return $kinds;
    }

    /**
     * the condition of the runs of a job on a site
     *
     * @param array{JobId, SiteId} $jobSite
     */
    private static function jobSiteCondition(array $jobSite): Fragment
    {
        return new Fragment(
            '(`job_id` = %d AND `site_id` = %d)',
            [$jobSite[0]->value, $jobSite[1]->value],
        );
    }

    /**
     * @param Fragment $select the select of the highest id of some runs
     *
     * @throws DatabaseException
     */
    private function highest(Fragment $select): ?RunId
    {
        $highest = $this->connection->value(
            $this->connection->prepare($select),
        );

        if (null === $highest) {
            return null;
        }

        return Row::read(
            self::NAME,
            static fn(): RunId => new RunId((int) $highest),
        );
    }

    /**
     * the run a row of the table holds, with the refusals its column keeps
     *
     * @throws DatabaseException when a time column holds no moment,
     *                           `refusals` no JSON, or a column a value
     *                           the core does not keep there
     */
    private static function run(Row $row): Run
    {
        return Row::read(self::NAME, static fn(): Run => self::readRun($row));
    }

    /**
     * @param list<JobId> $jobIds
     *
     * @return list<int>
     */
    private static function jobIdValues(array $jobIds): array
    {
        return array_map(
            static fn(JobId $jobId): int => $jobId->value,
            $jobIds,
        );
    }

    private static function counts(Row $row): RunCounts
    {
        return new RunCounts(
            $row->integer('changed_count'),
            $row->integer('failed_count'),
            $row->integer('refusal_count'),
        );
    }

    /**
     * @throws DatabaseException when a time column holds no moment,
     *                           or `refusals` no list of refusals
     */
    private static function readRun(Row $row): Run
    {
        $refusals = array_map(
            self::refusal(...),
            JsonColumn::decodedList(
                'refusals',
                $row->nullableText('refusals'),
            ),
        );

        $trigger  = $row->nullableText('trigger');
        $complete = $row->nullableInteger('is_complete');
        $undone   = $row->nullableInteger('undone_run_id');
        $state    = RunState::from($row->text('state'));

        return new Run(
            new RunId($row->integer('id')),
            new NetworkId($row->integer('network_id')),
            RunKind::from($row->text('kind')),
            new SiteId($row->integer('site_id')),
            new Origin(
                EntryPoint::from($row->text('entry_point')),
                $row->integer('user_id'),
                null === $trigger ? null : Trigger::from($trigger),
                $row->nullableText('application_password_uuid'),
            ),
            new JobId($row->integer('job_id')),
            null === $undone ? null : new RunId($undone),
            $state,
            isComplete: null === $complete ? null : 1 === $complete,
            counts: RunState::Finished === $state ? self::counts($row) : null,
            refusals: $refusals,
            startTime: $row->moment('start_time'),
            finishTime: $row->nullableMoment('finish_time'),
        );
    }
}
