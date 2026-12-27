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
use Polunich\Mihratsiia\Core\Job\Domain\NotFoundException;
use Polunich\Mihratsiia\Core\Job\Presentation\Wording;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\ErrorDescription;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\ExceptionMapper;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\JsonApiException;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\NotFoundException as RestApiNotFoundException;
use Throwable;

/**
 * @internal a job gone since the library loaded it for the request:
 *           404, as for a job the library cannot load
 *
 * @implements ExceptionMapper<NotFoundException>
 */
final readonly class NotFoundMapper implements ExceptionMapper
{
    public const string CODE = QualifiedName::PLATFORM_NAMESPACE
        . '_job_not_found';

    #[Override]
    public function exceptionClass(): string
    {
        return NotFoundException::class;
    }

    #[Override]
    public function map(Throwable $exception): JsonApiException
    {
        return new RestApiNotFoundException(
            [
                new ErrorDescription(
                    self::CODE,
                    detail: Wording::of(Reason::of($exception)),
                ),
            ],
            $exception,
        );
    }
}
