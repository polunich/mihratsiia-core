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

namespace Polunich\Mihratsiia\Core\Job\Presentation\PublicApi;

use Closure;
use InvalidArgumentException;
use LogicException;
use Polunich\Mihratsiia\Core\Job\Application\Perform\Start;
use Polunich\Mihratsiia\Core\Job\Application\Perform\StartAndPerform;
use Polunich\Mihratsiia\Core\Job\Application\Read\Reader;
use Polunich\Mihratsiia\Core\Job\Domain\Job;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Parameters;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\ParametersTooLargeException;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\SiteNotServedException;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\Step;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\LockHeldStoppage;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\EntryPoint;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Fields;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\QueryParser;
use Polunich\Mihratsiia\Core\Site\Domain\SiteFields;

/**
 * starts the jobs code outside the core asks of a module,
 * recorded in the history with the origin `php` and the user of the request:
 * over the sites a filter keeps, for any process to perform,
 * or on the site of this process, performed at once
 *
 * @internal
 */
final readonly class JobStarter
{
    /**
     * @param Fields $siteFields the fields a filter of the sites names
     * @param Closure(): Limits $processLimits the limits of this process,
     *                                         which every call is narrowed to
     */
    public function __construct(
        private Start $start,
        private StartAndPerform $startAndPerform,
        private Reader $reader,
        private JobRecords $records,
        private Sites $sites,
        private Fields $siteFields,
        private Closure $processLimits,
    ) {}

    /**
     * @param Parameters<object> $parameters
     *
     * @throws ParametersTooLargeException when what the job covers takes more
     *                                     than a job keeps
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    public function start(Parameters $parameters): JobRecord
    {
        return $this->recordOf(($this->start)($parameters, self::origin()));
    }

    /**
     * the job as code outside the core reads it
     *
     * @throws LockUnavailableException
     */
    public function recordOf(Job $job): JobRecord
    {
        return $this->records->ofJob($this->reader->view($job));
    }

    /**
     * starts the job, performs it here and hands it back with what the site's
     * process answered last; the job's parameters name this process's own site,
     * which it serves itself
     *
     * @template A of object
     *
     * @param Parameters<A> $parameters
     * @param class-string<A> $answerClass what the site's process answers a job
     *                                     of the kind
     *
     * @return AnsweredJob<A>
     *
     * @throws Explained what the work of the job's kind explains
     * @throws LockHeldException when another process held the lock,
     *                           which stopped the job
     * @throws SiteNotServedException when the job ended
     *                                without the site's answer otherwise
     * @throws ParametersTooLargeException when what the job covers takes more
     *                                     than a job keeps
     * @throws LockUnavailableException
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener of the core's actions
     *                                 threw, which stopped the job
     */
    public function startAndPerform(
        Parameters $parameters,
        string $answerClass,
    ): AnsweredJob {
        $served = null;

        $job = ($this->startAndPerform)(
            $parameters,
            self::origin(),
            ($this->processLimits)(),
            static function (Step $step) use (&$served): void {
                $served = self::lastServed($step, $served);
            },
        );

        if ($served?->answer instanceof $answerClass) {
            return new AnsweredJob($job, $served->answer);
        }

        if ($job->stoppage instanceof LockHeldStoppage) {
            $reason = $job->stoppage->reason;

            throw new LockHeldException(
                $reason,
                sprintf(
                    'job %d stopped at a lock another process holds: %s',
                    $job->id->value,
                    $reason->summary(),
                ),
            );
        }

        throw SiteNotServedException::inJob(
            $job,
            $this->sites->servedId(),
            $served?->reason,
        );
    }

    /**
     * the sites a filter keeps, written as `Core::sites()` takes one
     *
     * @param array<string, mixed>|null $filter
     *
     * @return Filter|null null for every site that is not blocked
     *
     * @throws InvalidArgumentException when it names a field or an operator
     *                                  the sites do not open
     */
    public function sitesOf(?array $filter): ?Filter
    {
        if (null === $filter) {
            return null;
        }

        return QueryParser::forArguments($this->siteFields, 'sites')
            ->filter($filter);
    }

    /**
     * the site of this process alone (`servedSiteId()`), as a job covers it
     *
     * @throws LogicException while code keeps the process switched
     *                        to another site
     */
    public function servedSite(string $alternative): Filter
    {
        return SiteFields::withId($this->servedSiteId($alternative));
    }

    /**
     * the site of this process, for a call that works on it alone.
     * where code switched to another site, such a call would silently leave out
     * what that site registers, which this process did not load
     *
     * @param string $alternative the methods that take a site by its id,
     *                            and what each does, for the message
     *
     * @throws LogicException while code keeps the process switched
     *                        to another site
     */
    public function servedSiteId(string $alternative): SiteId
    {
        $servedId   = $this->sites->servedId();
        $switchedId = $this->sites->switchedId();

        if (null !== $switchedId) {
            throw new LogicException(
                sprintf(
                    'this process serves site %1$d and is switched to site %2$d, whose plugins and theme it did not load; call restore_current_blog() first, or name site %2$d in the call: %3$s',
                    $servedId->value,
                    $switchedId->value,
                    $alternative,
                ),
            );
        }

        return $servedId;
    }

    /**
     * the last step that served a site: the step where it served one,
     * otherwise the one kept before it
     */
    private static function lastServed(Step $step, ?Step $served): ?Step
    {
        if (null === $step->siteId) {
            return $served;
        }

        return $step;
    }

    private static function origin(): Origin
    {
        return new Origin(EntryPoint::Php, get_current_user_id());
    }
}
