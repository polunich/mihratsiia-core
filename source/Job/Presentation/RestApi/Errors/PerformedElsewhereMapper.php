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

namespace Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Errors;

use Override;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\PerformedElsewhereException;
use Polunich\Mihratsiia\Core\Job\Presentation\Wording;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\ConflictException;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\ErrorDescription;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\ExceptionMapper;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\JsonApiException;
use Throwable;

/**
 * @internal a step of a job another process performs,
 *           or as many steps of which are under way as it serves at a time:
 *           409, since the same step succeeds once the others ended.
 *           each has a code of its own: a client leaves the job to the process
 *           that performs it, and asks again once a step under way ended
 *
 * @implements ExceptionMapper<PerformedElsewhereException>
 */
final readonly class PerformedElsewhereMapper implements ExceptionMapper
{
    public const string PERFORMED = QualifiedName::PLATFORM_NAMESPACE
        . '_job_performed_elsewhere';

    public const string STEP_UNDER_WAY = QualifiedName::PLATFORM_NAMESPACE
        . '_job_step_under_way';

    #[Override]
    public function exceptionClass(): string
    {
        return PerformedElsewhereException::class;
    }

    #[Override]
    public function map(Throwable $exception): JsonApiException
    {
        $reason = Reason::of($exception);

        return new ConflictException(
            [
                new ErrorDescription(
                    match ($reason->code) {
                        PerformedElsewhereException::STEP_UNDER_WAY
                                => self::STEP_UNDER_WAY,
                        default => self::PERFORMED,
                    },
                    detail: Wording::of($reason),
                ),
            ],
            $exception,
        );
    }
}
