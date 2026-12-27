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
use LogicException;
use Override;
use Polunich\Mihratsiia\Core\Job\Application\Delete\Delete;
use Polunich\Mihratsiia\Core\Job\Domain\Deletion\DeletionRefusedException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Endpoint\Handler;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Endpoint\Request;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Endpoint\Response;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\ErrorDescription;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\UnprocessableContentException;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Operation\Linkage;

/**
 * @internal deletes the jobs the body names, all of them or none (`Delete`):
 *           204 once they went, 409 with every reason one of them stays
 *           (`DeletionRefusedMapper`)
 */
final readonly class BatchDeleteHandler implements Handler
{
    /**
     * an id below the first job id, which the digits of an id allow
     */
    public const string ID_REFUSED = QualifiedName::PLATFORM_NAMESPACE
        . '_job_id_refused';

    /**
     * @param Closure(): Delete $delete
     * @param Closure(): Limits $requestLimits the limits of work
     *                                         inside this request
     */
    public function __construct(
        private Closure $delete,
        private Closure $requestLimits,
    ) {}

    /**
     * @throws UnprocessableContentException when an id
     *                                       is below the first job id
     * @throws DeletionRefusedException
     * @throws LockHeldException
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    #[Override]
    public function handle(Request $request): Response
    {
        if (! $request->body instanceof Linkage) {
            throw new LogicException('the deletion of jobs reads a linkage');
        }

        $jobIds  = [];
        $refused = [];

        foreach ($request->body->identifiers() as $position => $identifier) {
            if ((int) $identifier->id < JobId::MINIMUM) {
                $refused[] = new ErrorDescription(
                    self::ID_REFUSED,
                    pointer: sprintf('/data/%d/id', $position),
                );

                continue;
            }

            $jobIds[] = new JobId((int) $identifier->id);
        }

        if ([] !== $refused) {
            throw new UnprocessableContentException($refused);
        }

        ($this->delete)()($jobIds, ($this->requestLimits)());

        return Response::noContent();
    }
}
