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

namespace Polunich\Mihratsiia\Core\Job\Infrastructure;

use DateTimeImmutable;
use Override;
use Polunich\Mihratsiia\Core\Job\Domain\Counts;
use Polunich\Mihratsiia\Core\Job\Domain\Job;
use Polunich\Mihratsiia\Core\Job\Domain\JobFields;
use Polunich\Mihratsiia\Core\Job\Domain\Jobs;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Parameters;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\ParametersTooLargeException;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\JobSiteState;
use Polunich\Mihratsiia\Core\Job\Domain\State;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\ExplainedStoppage;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\FailureStoppage;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\LockHeldStoppage;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\NetworkGoneStoppage;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\OperatorStoppage;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\StopCause;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\Stoppage;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\EntryPoint;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Trigger;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Window;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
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
use UnexpectedValueException;

/**
 * the jobs, one row each, read with a second query of the rows of their sites
 * (`WpdbJobSites`), which hold what the sites came to and the latest activity.
 * a job is added once the schema of the jobs is up;
 * a read, a change or a removal finds nothing where it is not
 */
final readonly class WpdbJobs implements Jobs
{
    public const string NAME = 'mihratsiia_jobs';

    /**
     * the claimed site of a job no step claimed a site for yet,
     * below every site id
     */
    private const int NO_CLAIMED_SITE = 0;

    /**
     * @param StoredParameters $parameters the parameters of every kind of job,
     *                                     as a row keeps them
     */
    public function __construct(
        private Connection $connection,
        private Schema $schema,
        private StoredParameters $parameters,
        private Networks $networks,
        private NetworkScope $networkScope,
    ) {}

    /**
     * the table as the schema of the jobs creates it.
     * a list of the jobs of a network is read by `network_id`
     * in the order of the ids,
     * and by `network_finish_time` in the order of the finish times
     */
    public static function table(Connection $connection): Table
    {
        return new Table(
            $connection->tableName(self::NAME),
            'CREATE TABLE IF NOT EXISTS %i ('
            . '`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,'
            . ' `network_id` bigint(20) unsigned NOT NULL,'
            . ' `kind` varchar(' . QualifiedName::MAXIMUM_LENGTH . ') '
            . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `entry_point` varchar(' . Column::ENUM_VALUE_CAPACITY_BYTES
            . ') '
            . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `trigger` varchar(' . Column::ENUM_VALUE_CAPACITY_BYTES . ') '
            . Column::IDENTIFIER_CHARSET . ' DEFAULT NULL,'
            . ' `user_id` bigint(20) unsigned NOT NULL DEFAULT 0,'
            . ' `application_password_uuid` char(' . Origin::UUID_LENGTH . ') '
            . Column::IDENTIFIER_CHARSET
            . ' DEFAULT NULL,'
            . ' `parameters` text NOT NULL,'
            . ' `site_count` int(10) unsigned NOT NULL DEFAULT 0,'
            . ' `state` varchar(' . Column::ENUM_VALUE_CAPACITY_BYTES . ') '
            . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `stop_cause` varchar(' . Column::ENUM_VALUE_CAPACITY_BYTES
            . ') '
            . Column::IDENTIFIER_CHARSET . ' DEFAULT NULL,'
            . ' `stop_reason` text DEFAULT NULL,'
            . ' `start_time` datetime NOT NULL,'
            . ' `finish_time` datetime DEFAULT NULL,'
            . ' `claimed_site_id` bigint(20) unsigned NOT NULL DEFAULT '
            . self::NO_CLAIMED_SITE . ','
            . ' PRIMARY KEY (`id`),'
            . ' KEY `network_id` (`network_id`),'
            . ' KEY `network_finish_time` (`network_id`, `finish_time`),'
            . ' KEY `user_id` (`user_id`),'
            . ' CONSTRAINT %i CHECK (JSON_VALID(`parameters`)),'
            . " CONSTRAINT %i CHECK ((`state` = 'running')"
            . ' = (`finish_time` IS NULL)),'
            . " CONSTRAINT %i CHECK ((`state` = 'stopped')"
            . ' = (`stop_cause` IS NOT NULL)),'
            . ' CONSTRAINT %i CHECK (`stop_reason` IS NULL'
            . ' OR (`stop_cause` IS NOT NULL AND JSON_VALID(`stop_reason`)))'
            . ')',
            [
                $connection->checkName('mihratsiia_job_parameters'),
                $connection->checkName('mihratsiia_job_finish'),
                $connection->checkName('mihratsiia_job_stop_cause'),
                $connection->checkName('mihratsiia_job_stop_reason'),
            ],
        );
    }

    /**
     * the upgrade of the trigger `check`, by which version 1 of the tables
     * keeps `Trigger::PageLoad`: a job left with it could not be read.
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
    public function canKeep(Parameters $parameters): bool
    {
        return self::fits($this->stored($parameters));
    }

    #[Override]
    public function start(
        Parameters $parameters,
        Origin $origin,
        int $siteCount,
        DateTimeImmutable $time,
    ): JobId {
        $stored = $this->stored($parameters);

        if (! self::fits($stored)) {
            throw ParametersTooLargeException::ofSize(
                strlen($stored),
                Column::TEXT_CAPACITY_BYTES,
            );
        }

        $this->schema->ensure();
        $this->connection->write($this->connection->prepare(new Fragment(
            'INSERT INTO %i (`network_id`, `kind`, `entry_point`, `trigger`,'
                . ' `user_id`, `application_password_uuid`, `parameters`,'
                . ' `site_count`, `state`, `start_time`)'
            . ' VALUES (%d, %s, %s, %s, %d, %s, %s, %d, %s, %s)',
            [
                $this->name(),
                $this->networks->servedId()->value,
                $parameters->kind(),
                $origin->entryPoint->value,
                $origin->trigger?->value,
                $origin->userId,
                $origin->applicationPasswordUuid,
                $stored,
                $siteCount,
                State::Running->value,
                $time,
            ],
        )));

        return new JobId($this->connection->insertId());
    }

    #[Override]
    public function find(JobId $id): ?Job
    {
        return $this->load([$id])[$id->value] ?? null;
    }

    #[Override]
    public function load(array $ids): array
    {
        if ([] === $ids || ! $this->schema->bringUpForReading()) {
            return [];
        }

        $values = array_map(static fn(JobId $id): int => $id->value, $ids);
        $jobs   = $this->jobs(
            $this->connection->rows(
                $this->connection->prepare(Fragment::joined(
                    '',
                    new Fragment(
                        'SELECT * FROM %i WHERE `id` IN ('
                            . Connection::placeholders($values)
                            . ') AND ',
                        [$this->name(), ...$values],
                    ),
                    $this->networkScope->ofNetwork('`network_id`'),
                    ' ORDER BY `id`',
                )),
            ),
        );
        $byId = [];

        foreach ($jobs as $job) {
            $byId[$job->id->value] = $job;
        }

        return $byId;
    }

    #[Override]
    public function page(Query $query): Page
    {
        if (! $this->schema->bringUpForReading()) {
            return Page::ofNone(
                isTotalCountRequested: $query->isTotalCountRequested,
            );
        }

        $table = QueryableTable::ofColumns(
            $this->connection,
            [
                JobFields::id()->name         => '`id`',
                JobFields::startTime()->name  => '`start_time`',
                JobFields::finishTime()->name => '`finish_time`',
            ],
            JobFields::id(),
        );
        $rows = $table->page(
            '*',
            new Fragment('%i', [$this->name()]),
            $query,
            $this->networkScope->ofNetworkIn($this->name()),
        );

        return new Page(
            $this->jobs($rows->items),
            $rows->totalCount,
            isLast: $rows->isLast,
        );
    }

    #[Override]
    public function claim(
        JobId $id,
        ?SiteId $previousSiteId,
        SiteId $siteId,
    ): bool {
        return $this->schema->bringUpForReading()
            && 1 === $this->connection->write(
                $this->connection->prepare(new Fragment(
                    'UPDATE %i SET `claimed_site_id` = %d WHERE `id` = %d'
                        . ' AND `claimed_site_id` = %d AND `state` = %s',
                    [
                        $this->name(),
                        $siteId->value,
                        $id->value,
                        $previousSiteId->value ?? self::NO_CLAIMED_SITE,
                        State::Running->value,
                    ],
                )),
            );
    }

    #[Override]
    public function complete(JobId $id, DateTimeImmutable $time): bool
    {
        return $this->schema->bringUpForReading()
            && 1 === $this->connection->write(
                $this->connection->prepare(new Fragment(
                    'UPDATE %i SET `state` = %s, `finish_time` = %s'
                        . ' WHERE `id` = %d AND `state` = %s',
                    [
                        $this->name(),
                        State::Completed->value,
                        $time,
                        $id->value,
                        State::Running->value,
                    ],
                )),
            );
    }

    #[Override]
    public function stop(
        JobId $id,
        Stoppage $stoppage,
        DateTimeImmutable $time,
    ): bool {
        return $this->schema->bringUpForReading()
            && 1 === $this->connection->write(
                $this->connection->prepare(new Fragment(
                    'UPDATE %i SET `state` = %s, `stop_cause` = %s,'
                        . ' `stop_reason` = %s, `finish_time` = %s'
                        . ' WHERE `id` = %d AND `state` = %s',
                    [
                        $this->name(),
                        State::Stopped->value,
                        $stoppage->cause->value,
                        self::encodedReason($stoppage),
                        $time,
                        $id->value,
                        State::Running->value,
                    ],
                )),
            );
    }

    #[Override]
    public function remove(array $ids): void
    {
        if ([] === $ids || ! $this->schema->bringUpForReading()) {
            return;
        }

        $values = array_map(static fn(JobId $id): int => $id->value, $ids);

        $this->connection->write($this->connection->prepare(new Fragment(
            'DELETE FROM %i WHERE `id` IN (' . Connection::placeholders($values)
                . ')',
            [$this->name(), ...$values],
        )));
    }

    #[Override]
    public function ofUser(int $userId, Window $window): Page
    {
        if (! $this->schema->bringUpForReading()) {
            return new Page([], null, isLast: true);
        }

        $rows = $this->connection->page(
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
        );

        return new Page(
            $this->jobs($rows->items),
            $rows->totalCount,
            isLast: $rows->isLast,
        );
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
     * the parameters as the row of their job keeps them
     *
     * @param Parameters<object> $parameters
     */
    private function stored(Parameters $parameters): string
    {
        return JsonColumn::encoded($this->parameters->encode($parameters));
    }

    /**
     * the parameters are kept in a `text`, measured before they are written:
     * with the strict modes of the server off, as `wpdb` sets them,
     * the server would cut a longer value to fit
     * and leave a row no read can decode
     */
    private static function fits(string $stored): bool
    {
        return strlen($stored) <= Column::TEXT_CAPACITY_BYTES;
    }

    /**
     * @return int the jobs changed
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

    private function sitesName(): string
    {
        return $this->connection->tableName(WpdbJobSites::NAME);
    }

    /**
     * the jobs the rows hold, each with what the rows of its sites came to,
     * read in one query
     *
     * @param list<Row> $rows
     *
     * @return list<Job>
     *
     * @throws DatabaseException
     */
    private function jobs(array $rows): array
    {
        if ([] === $rows) {
            return [];
        }

        $ids = array_map(
            static fn(Row $row): int => $row->integer('id'),
            $rows,
        );
        $siteTotals = $this->connection->rows(
            $this->connection->prepare(new Fragment(
                'SELECT `job_id`, SUM(`state` = %s) AS `completed_count`,'
                    . ' SUM(`state` = %s) AS `unreached_count`,'
                    . ' SUM(`state` = %s) AS `incomplete_count`,'
                    . ' SUM(`state` <> %s) AS `finished_count`,'
                    . ' SUM(`conclusion` = %s) AS `error_count`,'
                    . ' SUM(`conclusion` = %s) AS `warning_count`,'
                    . ' MAX(COALESCE(`finish_time`, `call_finish_time`,'
                    . ' `call_time`)) AS `activity_time`'
                    . ' FROM %i WHERE `job_id` IN ('
                    . Connection::placeholders($ids)
                    . ') GROUP BY `job_id`',
                [
                    JobSiteState::Completed->value,
                    JobSiteState::Unreached->value,
                    JobSiteState::Incomplete->value,
                    JobSiteState::Running->value,
                    Conclusion::Error->value,
                    Conclusion::Warning->value,
                    $this->sitesName(),
                    ...$ids,
                ],
            )),
        );
        $totals = [];

        foreach ($siteTotals as $sites) {
            $totals[$sites->integer('job_id')] = $sites;
        }

        return array_map(
            fn(Row $row): Job
                => $this->job($row, $totals[$row->integer('id')] ?? null),
            $rows,
        );
    }

    /**
     * the job a row of the table holds, with the totals of its sites
     * where it has any
     *
     * @throws DatabaseException when a time column holds no moment,
     *                           the parameters none of a job, or a column
     *                           a value the core does not keep there
     */
    private function job(Row $row, ?Row $sites): Job
    {
        return Row::read(self::NAME, fn(): Job => $this->readJob($row, $sites));
    }

    /**
     * @throws DatabaseException when a time column holds no moment,
     *                           the parameters none of a job of a kind
     *                           this process knows, or the reason of its stop
     *                           does not go with the cause
     */
    private function readJob(Row $row, ?Row $sites): Job
    {
        $trigger  = $row->nullableText('trigger');
        $claimed  = $row->integer('claimed_site_id');
        $finish   = $row->nullableMoment('finish_time');
        $activity = $finish ?? $row->moment('start_time');
        $siteTime = $sites?->nullableMoment('activity_time');

        try {
            $parameters = $this->parameters->decode(
                $row->text('kind'),
                JsonColumn::decoded($row->text('parameters')),
            );
        } catch (UnexpectedValueException $exception) {
            throw JsonColumn::unreadable('parameters', $exception);
        }

        return new Job(
            new JobId($row->integer('id')),
            new NetworkId($row->integer('network_id')),
            new Origin(
                EntryPoint::from($row->text('entry_point')),
                $row->integer('user_id'),
                null === $trigger ? null : Trigger::from($trigger),
                $row->nullableText('application_password_uuid'),
            ),
            $parameters,
            $row->integer('site_count'),
            State::from($row->text('state')),
            self::stoppage(
                $row->nullableText('stop_cause'),
                $row->nullableReason('stop_reason'),
            ),
            $row->moment('start_time'),
            null !== $siteTime && $siteTime > $activity ? $siteTime : $activity,
            $finish,
            self::NO_CLAIMED_SITE === $claimed ? null : new SiteId($claimed),
            new Counts(
                $sites?->integer('completed_count') ?? 0,
                $sites?->integer('unreached_count') ?? 0,
                $sites?->integer('incomplete_count') ?? 0,
                $sites?->integer('finished_count') ?? 0,
                $sites?->integer('error_count') ?? 0,
                $sites?->integer('warning_count') ?? 0,
            ),
        );
    }

    /**
     * the reason beside the cause of the stoppage, as its column keeps it;
     * null where the cause tells it all
     *
     * @throws DatabaseException when the reason takes more than the column
     */
    private static function encodedReason(Stoppage $stoppage): ?string
    {
        if (! $stoppage instanceof ExplainedStoppage) {
            return null;
        }

        return JsonColumn::encodedReason(
            $stoppage->reason,
            Column::TEXT_CAPACITY_BYTES,
        );
    }

    /**
     * why the job stopped, from the cause and the reason its row keeps;
     * null where it did not stop
     *
     * @throws DatabaseException when the reason does not go with the cause:
     *                           one beside a cause that tells it all,
     *                           or none beside a cause that does not
     */
    private static function stoppage(?string $cause, ?Reason $reason): ?Stoppage
    {
        $stopCause = null === $cause ? null : StopCause::from($cause);

        return match ($stopCause) {
            null                => self::alone(null, $reason),
            StopCause::Operator => self::alone(
                new OperatorStoppage(),
                $reason,
            ),
            StopCause::NetworkGone => self::alone(
                new NetworkGoneStoppage(),
                $reason,
            ),
            StopCause::LockHeld => new LockHeldStoppage(self::told($reason)),
            StopCause::Failure  => new FailureStoppage(self::told($reason)),
        };
    }

    /**
     * the stoppage of a cause that tells it all, or none where the job
     * did not stop, which no reason goes beside
     *
     * @throws DatabaseException when the row keeps a reason beside it
     */
    private static function alone(
        ?Stoppage $stoppage,
        ?Reason $reason,
    ): ?Stoppage {
        if (null !== $reason) {
            throw self::unreadableStop();
        }

        return $stoppage;
    }

    /**
     * the reason a cause that does not tell it all goes with
     *
     * @throws DatabaseException when the row keeps none
     */
    private static function told(?Reason $reason): Reason
    {
        if (null === $reason) {
            throw self::unreadableStop();
        }

        return $reason;
    }

    /**
     * the failure of a reason that does not go with the cause beside it
     */
    private static function unreadableStop(): DatabaseException
    {
        return JsonColumn::unreadable('stop_reason');
    }
}
