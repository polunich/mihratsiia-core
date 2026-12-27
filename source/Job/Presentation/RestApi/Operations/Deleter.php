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
use Polunich\Mihratsiia\Core\Job\Application\Delete\Delete;
use Polunich\Mihratsiia\Core\Job\Domain\Deletion\DeletionRefusedException;
use Polunich\Mihratsiia\Core\Job\Domain\NotFoundException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Operation\DeleteResource;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\Accepted;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\ResourceDeleter;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\ResourceNotFoundException;

/**
 * @internal deletes one job, as a deletion of a list of one (`Delete`):
 *           404 where no job has the id,
 *           409 with every other reason it stays (`DeletionRefusedMapper`)
 */
final readonly class Deleter implements ResourceDeleter
{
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
     * @throws ResourceNotFoundException when no job has the id
     * @throws DeletionRefusedException
     * @throws LockHeldException
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    #[Override]
    public function delete(DeleteResource $operation): ?Accepted
    {
        if ((int) $operation->target->id < JobId::MINIMUM) {
            throw new ResourceNotFoundException();
        }

        try {
            ($this->delete)()(
                [new JobId((int) $operation->target->id)],
                ($this->requestLimits)(),
            );
        } catch (DeletionRefusedException $exception) {
            if (self::isNotFound($exception)) {
                throw new ResourceNotFoundException($exception);
            }

            throw $exception;
        }

        return null;
    }

    private static function isNotFound(DeletionRefusedException $exception): bool
    {
        foreach ($exception->reasons as $reason) {
            if (NotFoundException::NOT_FOUND === $reason->code) {
                return true;
            }
        }

        return false;
    }
}
