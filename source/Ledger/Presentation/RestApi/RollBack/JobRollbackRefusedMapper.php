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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\RollBack;

use Override;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\JobRollbackRefusedException;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Presentation\Wordings;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\ConflictException;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\ErrorDescription;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\ExceptionMapper;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\JsonApiException;
use Throwable;

/**
 * @internal the plan of a rollback asked of a job that did not end:
 *           409, a conflict with the state of the job,
 *           which its end or a stop resolves
 *
 * @implements ExceptionMapper<JobRollbackRefusedException>
 */
final readonly class JobRollbackRefusedMapper implements ExceptionMapper
{
    public const string CODE = Area::NAMESPACE_NAME . '_job_rollback_refused';

    /**
     * what the status means to a client of a route that reads the plan,
     * with `%s` for the code
     */
    public const string DESCRIPTION
        = 'a job that did not end, `%s`: it may still apply more, so what'
        . ' a rollback of it would undo is told once it is performed to its end'
        . ' or stopped';

    /**
     * @param Wordings $wordings the reasons of every module in words
     */
    public function __construct(
        private Wordings $wordings,
    ) {}

    #[Override]
    public function exceptionClass(): string
    {
        return JobRollbackRefusedException::class;
    }

    #[Override]
    public function map(Throwable $exception): JsonApiException
    {
        return new ConflictException(
            [
                new ErrorDescription(
                    self::CODE,
                    detail: $this->wordings->of(Reason::of($exception)),
                ),
            ],
            $exception,
        );
    }
}
