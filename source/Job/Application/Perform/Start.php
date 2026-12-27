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

use LogicException;
use Polunich\Mihratsiia\Core\Job\Domain\Job;
use Polunich\Mihratsiia\Core\Job\Domain\Jobs;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Parameters;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\ParametersTooLargeException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Site\Domain\SiteDirectory;
use Polunich\Mihratsiia\Core\Site\Domain\SiteFields;
use Polunich\Mihratsiia\Core\Vendor\Psr\Clock\ClockInterface;

/**
 * records a job running over the sites of its parameters,
 * as many as its filter keeps now
 *
 * @internal
 */
final readonly class Start
{
    public function __construct(
        private Jobs $jobs,
        private SiteDirectory $siteDirectory,
        private ClockInterface $clock,
    ) {}

    /**
     * @param Parameters<object> $parameters
     *
     * @throws ParametersTooLargeException when what the job covers takes more
     *                                     than a job keeps
     * @throws DatabaseException
     * @throws LogicException when the job just recorded cannot be read back
     */
    public function __invoke(Parameters $parameters, Origin $origin): Job
    {
        $id = $this->jobs->start(
            $parameters,
            $origin,
            $this->siteDirectory->count(
                SiteFields::covered($parameters->siteFilter),
            ),
            $this->clock->now(),
        );

        // a deletion refuses a job that recorded activity
        // within the silence of the policy (`Delete`), as this one did
        $recorded = $this->jobs->find($id);

        if (null === $recorded) {
            throw new LogicException(
                sprintf(
                    'the job %d recorded a moment ago cannot be read back',
                    $id->value,
                ),
            );
        }

        return $recorded;
    }
}
