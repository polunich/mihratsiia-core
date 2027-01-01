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

namespace Polunich\Mihratsiia\Core\Seed\Presentation\PublicApi;

use InvalidArgumentException;
use LogicException;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\ParametersTooLargeException;
use Polunich\Mihratsiia\Core\Job\Domain\NotFoundException;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\SiteNotServedException;
use Polunich\Mihratsiia\Core\Job\Presentation\PublicApi\JobRecord;
use Polunich\Mihratsiia\Core\Job\Presentation\PublicApi\JobStarter;
use Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\ExtensionJobStarter;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Seed\Application\CreateSeedFile;
use Polunich\Mihratsiia\Core\Seed\Application\ReadOutcomes;
use Polunich\Mihratsiia\Core\Seed\Application\ReadRefusals;
use Polunich\Mihratsiia\Core\Seed\Application\ReadSeeds;
use Polunich\Mihratsiia\Core\Seed\Application\Run\PrepareSeedRun;
use Polunich\Mihratsiia\Core\Seed\Domain\Files\CreatedSeedFile;
use Polunich\Mihratsiia\Core\Seed\Domain\Files\InvalidSeedFileException;
use Polunich\Mihratsiia\Core\Seed\Domain\Files\SeedList;
use Polunich\Mihratsiia\Core\Seed\Domain\Identity\SeedName;
use Polunich\Mihratsiia\Core\Seed\Domain\Job\ProductionNotConfirmedException;
use Polunich\Mihratsiia\Core\Seed\Domain\Job\SeedReport;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\OutcomeFields;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\State;
use Polunich\Mihratsiia\Core\Seed\Domain\Refusals\RefusalFields;
use Polunich\Mihratsiia\Core\Seed\Domain\Selection\SeedSelection;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Window;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\QueryParser;

/**
 * the seeds of this process, as `wp mihratsiia seed` reads, runs
 * and creates them: files that fill the tables of an extension
 * with data for development, a demonstration or tests.
 * nothing runs them but a call of this class or that command
 *
 * @api
 */
final readonly class Seeder
{
    /**
     * the method that starts a job of another site,
     * for the message of a call made while the process is switched to it
     */
    private const string OF_ANOTHER_SITE = 'startRun() starts a job of it';

    /**
     * @internal
     */
    public function __construct(
        private ReadSeeds $readSeeds,
        private PrepareSeedRun $prepareSeedRun,
        private ReadOutcomes $readOutcomes,
        private ReadRefusals $readRefusals,
        private CreateSeedFile $createSeedFile,
        private JobStarter $jobs,
        private ExtensionJobStarter $extensionJobs,
    ) {}

    /**
     * the seeds of the installation, of the network and of this site,
     * in the order a run takes them, and what it would refuse:
     * a file that cannot take part, an extension with migrations to apply.
     * a file is found by its name and not loaded, so what it returns is seen
     * by a run alone
     *
     * @param list<string>|null $extensions null for every registered extension
     *
     * @throws LogicException while code keeps this process switched
     *                        to another site (`switch_to_blog()`)
     * @throws InvalidArgumentException when an extension id breaks
     *                                  its rule (`ExtensionId`)
     * @throws InvalidExtensionException when an extension
     *                                   is registered wrongly,
     *                                   or extensions run
     *                                   after each other in a cycle
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener
     *                                 of `mihratsiia_migration_register`
     *                                 threw anything
     *                                 other than an `InvalidExtensionException`
     */
    public function seeds(?array $extensions = null): SeedList
    {
        $this->jobs->servedSiteId(self::OF_ANOTHER_SITE);

        return ($this->readSeeds)(self::selection($extensions, null));
    }

    /**
     * runs the seeds on the installation, on the network and on this site,
     * in that order, each from its start, as a job of its own:
     * a seed is written to be safe to repeat.
     * one that throws stops its extension and those that run after it,
     * and the others go on. an extension with migrations to apply,
     * or one it builds on, is refused and told in the refusals.
     * where the time of the request ends before the seeds do, the job is left
     * running, and `JobControl::perform()` goes on with it
     *
     * @param list<string>|null $extensions null for every extension
     *                                      this site runs
     * @param string|null $seed the one seed to run, by the name of its file
     *                          without `.php`, of the one extension given;
     *                          null for every seed
     * @param bool $isProductionConfirmed whether the seeds are to be run
     *                                    where the environment of wordpress
     *                                    is `production`, as it is
     *                                    where the site names none
     *                                    (`wp_get_environment_type()`)
     *
     * @throws LogicException while code keeps this process switched
     *                        to another site (`switch_to_blog()`)
     * @throws InvalidArgumentException when an extension id or the name
     *                                  of the seed breaks its rule
     *                                  (`ExtensionId`, `SeedName`),
     *                                  or a seed is given without the one
     *                                  extension it is of
     * @throws ProductionNotConfirmedException on production, not confirmed
     * @throws InvalidExtensionException when an extension named does not run
     *                                   on this site;
     *                                   when an extension
     *                                   is registered wrongly,
     *                                   or extensions run
     *                                   after each other in a cycle
     * @throws LockHeldException when another process holds the lock
     *                           past the wait
     * @throws SiteNotServedException
     * @throws NotFoundException when the job was deleted before its outcomes
     *                           were read
     * @throws ParametersTooLargeException when the extensions named take more
     *                                     than a job keeps
     * @throws LockUnavailableException
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener
     *                                 of `mihratsiia_migration_register`
     *                                 threw anything
     *                                 other than an `InvalidExtensionException`
     */
    public function run(
        ?array $extensions = null,
        ?string $seed = null,
        bool $isProductionConfirmed = false,
        Limits $limits = new Limits(),
    ): SeedRunRecord {
        $answered = $this->extensionJobs->startAndPerform(
            ($this->prepareSeedRun)(
                $this->jobs->servedSite(self::OF_ANOTHER_SITE),
                self::selection($extensions, $seed),
                $limits,
                isProductionConfirmed: $isProductionConfirmed,
            ),
            SeedReport::class,
        );

        return new SeedRunRecord(
            $this->jobs->recordOf($answered->job),
            $this->outcomes($answered->job->id->value)->items,
            $answered->answer->refusals,
        );
    }

    /**
     * starts a run of the seeds over the sites the filter keeps:
     * each runs those of the installation, of the network and of itself,
     * and a seed the job ran once on a target is not run there again
     * for another site.
     * a site whose seeds reached the time limit is called again
     * by a later step of the job, until none is left on it
     *
     * @param array<string, mixed>|null $siteFilter the sites, written
     *                                              as `Core::sites()` takes
     *                                              them; null for every site
     *                                              that is not blocked
     *                                              (`SiteRecord::$isBlocked`)
     * @param list<string>|null $extensions null for every extension
     *                                      each site runs
     * @param string|null $seed the one seed to run, by the name of its file
     *                          without `.php`, of the one extension given;
     *                          null for every seed
     * @param bool $isProductionConfirmed whether the seeds are to be run
     *                                    where the environment of wordpress
     *                                    is `production`, as it is
     *                                    where the site names none
     *                                    (`wp_get_environment_type()`)
     * @param Limits $limits those of each call of a site, held within the ones
     *                       of the process that performs the job
     *
     * @return JobRecord the job, started and not performed (`JobControl`)
     *
     * @throws InvalidArgumentException when the filter names a field
     *                                  or an operator the sites do not open,
     *                                  an extension id or the name
     *                                  of the seed breaks its rule
     *                                  (`ExtensionId`, `SeedName`),
     *                                  or a seed is given without the one
     *                                  extension it is of
     * @throws ProductionNotConfirmedException on production, not confirmed
     * @throws InvalidExtensionException when an extension named runs on none
     *                                   of the sites, as their last checks
     *                                   tell (`Migrator::startCheck()`),
     *                                   which the command alone renews first;
     *                                   when an extension
     *                                   is registered wrongly,
     *                                   or extensions run
     *                                   after each other in a cycle
     * @throws ParametersTooLargeException when the filter and the extensions
     *                                     take more than a job keeps
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws ListenerFailedException when a listener
     *                                 of `mihratsiia_migration_register`
     *                                 threw anything
     *                                 other than an `InvalidExtensionException`
     */
    public function startRun(
        ?array $siteFilter,
        ?array $extensions = null,
        ?string $seed = null,
        bool $isProductionConfirmed = false,
        Limits $limits = new Limits(),
    ): JobRecord {
        return $this->jobs->start(($this->prepareSeedRun)(
            $this->jobs->sitesOf($siteFilter),
            self::selection($extensions, $seed),
            $limits,
            isProductionConfirmed: $isProductionConfirmed,
        ));
    }

    /**
     * what each seed came to on each target in a job, in the order they began
     * unless sorted otherwise, and how many there are;
     * a job of another kind has none
     *
     * @param list<State>|null $states the outcomes in these states alone,
     *                                 null for every outcome
     * @param list<string> $sort the fields to sort on, `id` or `state`,
     *                           each descending where it starts with `-`
     * @param int $offset how many outcomes to skip
     * @param int|null $limit how many outcomes to read at most,
     *                        null for every outcome from the offset on
     *
     * @return Page<SeedOutcomeRecord>
     *
     * @throws InvalidArgumentException when the id breaks its rule,
     *                                  the sort names a field the outcomes
     *                                  are not sorted on, the offset
     *                                  is below 0 or the limit below 1
     * @throws NotFoundException when no job has the id
     * @throws DatabaseException
     */
    public function outcomes(
        int $jobId,
        ?array $states = null,
        array $sort = [],
        int $offset = 0,
        ?int $limit = null,
    ): Page {
        $query = new Query(
            null === $states ? null : OutcomeFields::inStates($states),
            QueryParser::forArguments(OutcomeFields::all(), 'outcomes')
                ->orders($sort),
            new Window($offset, $limit),
            isTotalCountRequested: true,
        );

        return ($this->readOutcomes)(new JobId($jobId), $query)
            ->map(SeedOutcomeRecord::fromKept(...));
    }

    /**
     * the extensions whose seeds a job did not run, and why, in the order
     * they were refused unless sorted otherwise, and how many there are.
     * each site of the job tells them for itself, in its last call;
     * a job of another kind has none
     *
     * @param int|null $siteId the refusals of this site alone,
     *                         null for those of every site;
     *                         a site the job did not reach has none
     * @param list<string> $sort the fields to sort on, `id` alone,
     *                           descending where it starts with `-`
     * @param int $offset how many refusals to skip
     * @param int|null $limit how many refusals to read at most,
     *                        null for every refusal from the offset on
     *
     * @return Page<SeedRefusalRecord>
     *
     * @throws InvalidArgumentException when an id breaks its rule,
     *                                  the sort names a field the refusals
     *                                  are not sorted on, the offset
     *                                  is below 0 or the limit below 1
     * @throws NotFoundException when no job has the id
     * @throws DatabaseException
     */
    public function refusals(
        int $jobId,
        ?int $siteId = null,
        array $sort = [],
        int $offset = 0,
        ?int $limit = null,
    ): Page {
        $query = new Query(
            order: QueryParser::forArguments(RefusalFields::all(), 'refusals')
                ->orders($sort),
            window: new Window($offset, $limit),
            isTotalCountRequested: true,
        );

        return ($this->readRefusals)(
            new JobId($jobId),
            null === $siteId ? null : new SiteId($siteId),
            $query,
        )
            ->map(SeedRefusalRecord::fromKept(...));
    }

    /**
     * creates the file of a new seed in the directory the extension registers
     * for the kind of target, making the directory where it is missing,
     * and runs nothing
     *
     * @param string $name the file name without `.php` (`SeedName`):
     *                     the seeds of a target run in the order of their names
     * @param TargetKind|null $targetKind what it fills, null for the one kind
     *                                    the extension registers a directory
     *                                    of seeds for
     *
     * @throws InvalidArgumentException when the extension id or the name breaks
     *                                  its rule (`ExtensionId`, `SeedName`)
     * @throws InvalidExtensionException when an extension
     *                                   is registered wrongly,
     *                                   or the extension is not registered
     * @throws InvalidSeedFileException when the extension registers
     *                                  no directory of seeds for the kind,
     *                                  or several where none is given,
     *                                  or one that is there
     *                                  and cannot be read; when a seed of it
     *                                  has the name, or the file
     *                                  cannot be written
     * @throws ListenerFailedException when a listener
     *                                 of `mihratsiia_migration_register`
     *                                 threw anything
     *                                 other than an `InvalidExtensionException`
     */
    public function createSeed(
        string $extension,
        string $name,
        ?TargetKind $targetKind = null,
    ): CreatedSeedFile {
        return ($this->createSeedFile)(
            new ExtensionId($extension),
            new SeedName($name),
            $targetKind,
        );
    }

    /**
     * @param list<string>|null $extensions
     *
     * @throws InvalidArgumentException when an id or the name breaks its rule,
     *                                  or the name comes without one extension
     */
    private static function selection(
        ?array $extensions,
        ?string $seed,
    ): SeedSelection {
        return new SeedSelection(
            self::extensionIds($extensions),
            null === $seed ? null : new SeedName($seed),
        );
    }

    /**
     * @param list<string>|null $ids
     *
     * @return list<ExtensionId>|null
     *
     * @throws InvalidArgumentException when an id breaks its rule
     */
    private static function extensionIds(?array $ids): ?array
    {
        return null === $ids ? null : ExtensionId::fromValues($ids);
    }
}
