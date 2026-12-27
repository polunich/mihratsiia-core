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

namespace Polunich\Mihratsiia\Core\Shared\Presentation\RestApi;

use Override;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Shared\Presentation\Wordings;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\ConflictException;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\ErrorDescription;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\ExceptionMapper;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\JsonApiException;
use Throwable;

/**
 * @internal another process holds the lock of the network
 *           or of the installation, which a request does not wait for:
 *           409, in the words of the module that names who holds it,
 *           where one does
 *
 * @implements ExceptionMapper<LockHeldException>
 */
final readonly class LockHeldMapper implements ExceptionMapper
{
    public const string CODE = QualifiedName::PLATFORM_NAMESPACE
        . '_lock_held';

    /**
     * @param Wordings $wordings the reasons of every module in words
     */
    public function __construct(
        private Wordings $wordings,
    ) {}

    #[Override]
    public function exceptionClass(): string
    {
        return LockHeldException::class;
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
