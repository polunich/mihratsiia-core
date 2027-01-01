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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi;

use LogicException;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Parameters;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\ParametersTooLargeException;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\SiteNotServedException;
use Polunich\Mihratsiia\Core\Job\Presentation\PublicApi\AnsweredJob;
use Polunich\Mihratsiia\Core\Job\Presentation\PublicApi\JobStarter;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;

/**
 * performs a job on the extensions registered in this process.
 * of the failures that the work of a job may explain (`Explained`),
 * such a job knows one, an extension registered wrongly:
 * any other is a defect
 *
 * @internal
 */
final readonly class ExtensionJobStarter
{
    public function __construct(
        private JobStarter $jobs,
    ) {}

    /**
     * starts the job and performs it here (`JobStarter::startAndPerform()`)
     *
     * @template A of object
     *
     * @param Parameters<A> $parameters
     * @param class-string<A> $answerClass what the site's process answers a job
     *                                     of the kind
     *
     * @return AnsweredJob<A>
     *
     * @throws InvalidExtensionException when an extension
     *                                   is registered wrongly,
     *                                   or extensions run
     *                                   after each other in a cycle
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
        try {
            return $this->jobs->startAndPerform($parameters, $answerClass);
        } catch (
            InvalidExtensionException
            |LockHeldException
            |SiteNotServedException
            |ParametersTooLargeException $exception
        ) {
            throw $exception;
        } catch (Explained $exception) {
            throw new LogicException(
                sprintf(
                    'a job of the extensions failed for another reason than an extension registered wrongly: %s',
                    $exception->getMessage(),
                ),
                previous: $exception,
            );
        }
    }
}
