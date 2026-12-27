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
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\ParametersTooLargeException;
use Polunich\Mihratsiia\Core\Job\Presentation\Wording;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\ErrorDescription;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\ExceptionMapper;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\JsonApiException;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\UnprocessableContentException;
use Throwable;

/**
 * @internal a job whose parameters take more than a job keeps:
 *           422 at the attributes that name them, with how much they take
 *
 * @implements ExceptionMapper<ParametersTooLargeException>
 */
final readonly class ParametersTooLargeMapper implements ExceptionMapper
{
    public const string CODE = QualifiedName::PLATFORM_NAMESPACE
        . '_parameters_too_large';

    #[Override]
    public function exceptionClass(): string
    {
        return ParametersTooLargeException::class;
    }

    #[Override]
    public function map(Throwable $exception): JsonApiException
    {
        return new UnprocessableContentException(
            [
                new ErrorDescription(
                    self::CODE,
                    pointer: '/data/attributes',
                    detail: Wording::of(Reason::of($exception)),
                ),
            ],
            $exception,
        );
    }
}
