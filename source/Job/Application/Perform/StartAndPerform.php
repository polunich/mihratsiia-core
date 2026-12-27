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

namespace Polunich\Mihratsiia\Core\Job\Application\Perform;

use Closure;
use LogicException;
use Polunich\Mihratsiia\Core\Job\Domain\Job;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Parameters;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\ParametersTooLargeException;
use Polunich\Mihratsiia\Core\Job\Domain\NotFoundException;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\PerformedElsewhereException;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\Step;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;

/**
 * starts a job and performs it at once in the same process (`Start`, `Perform`)
 *
 * @internal
 */
final readonly class StartAndPerform
{
    public function __construct(
        private Start $start,
        private Perform $perform,
    ) {}

    /**
     * @param Parameters<object> $parameters
     * @param Limits $limits the limits of this process,
     *                       which each call is narrowed to
     * @param Closure(Step): void $ended told of each step as it ends
     *
     * @param-immediately-invoked-callable $ended
     *
     * @return Job the job as its last step left it
     *
     * @throws Explained what the work of the job's kind explains,
     *                   which failed a site
     * @throws ParametersTooLargeException when what the job covers
     *                                     takes more than a job keeps,
     *                                     before the job is recorded
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws ListenerFailedException
     */
    public function __invoke(
        Parameters $parameters,
        Origin $origin,
        Limits $limits,
        Closure $ended,
    ): Job {
        $job = ($this->start)($parameters, $origin);

        try {
            return ($this->perform)($job->id, $limits, $ended);
        } catch (PerformedElsewhereException|NotFoundException $exception) {
            // the job started here: no other process performs it,
            // and none deletes a job at work
            throw new LogicException(
                sprintf(
                    'the job %d this process started could not be performed: %s',
                    $job->id->value,
                    $exception->getMessage(),
                ),
                0,
                $exception,
            );
        }
    }
}
