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

namespace Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Operations;

use Closure;
use Override;
use Polunich\Mihratsiia\Core\Job\Application\Perform\Stop;
use Polunich\Mihratsiia\Core\Job\Application\Read\Reader;
use Polunich\Mihratsiia\Core\Job\Application\Read\View;
use Polunich\Mihratsiia\Core\Job\Domain\NotFoundException;
use Polunich\Mihratsiia\Core\Job\Domain\State;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Members;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\ErrorDescription;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\UnprocessableContentException;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Operation\UpdateResource;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\ResourceNotFoundException;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\ResourceUpdater;

/**
 * @internal stops a job: its state is the one member a client writes,
 *           and `stopped` the one value it takes;
 *           the steps in flight end as they are
 *
 * @implements ResourceUpdater<View>
 */
final readonly class Updater implements ResourceUpdater
{
    public const string STATE_REFUSED = QualifiedName::PLATFORM_NAMESPACE
        . '_state_refused';

    /**
     * @param Closure(): Stop $stop
     * @param Closure(): Reader $read
     */
    public function __construct(
        private Closure $stop,
        private Closure $read,
    ) {}

    /**
     * @throws ResourceNotFoundException when no job has the id
     * @throws UnprocessableContentException when the state asked
     *                                       for is not stopped
     * @throws DatabaseException
     * @throws NotFoundException
     * @throws LockUnavailableException
     */
    #[Override]
    public function update(UpdateResource $operation): View
    {
        if ((int) $operation->target->id < JobId::MINIMUM) {
            throw new ResourceNotFoundException();
        }

        $jobId = new JobId((int) $operation->target->id);

        if ($operation->attributes->has('state')) {
            if (
                State::Stopped !== Members::required(
                    $operation->attributes,
                    'state',
                )
            ) {
                throw new UnprocessableContentException([
                    new ErrorDescription(
                        self::STATE_REFUSED,
                        pointer: '/data/attributes/state',
                    ),
                ]);
            }

            ($this->stop)()($jobId);
        }

        $job = ($this->read)()->find($jobId);

        if (null === $job) {
            throw new ResourceNotFoundException();
        }

        return $job;
    }
}
