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

namespace Polunich\Mihratsiia\Core\Migration\Presentation\RestApi;

use Override;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Presentation\Wordings;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\ErrorDescription;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\ExceptionMapper;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\JsonApiException;
use Throwable;

/**
 * @internal an extension the code of the site registers wrongly:
 *           409, a conflict with the state of the installation,
 *           which the operator resolves in that code before asking again.
 *           the detail names the extension and what is wrong with it
 *
 * @implements ExceptionMapper<InvalidExtensionException>
 */
final readonly class InvalidExtensionMapper implements ExceptionMapper
{
    public const string CODE = Area::NAMESPACE_NAME . '_invalid_extension';

    public const int STATUS = 409;

    /**
     * what the status means to a client of a route that serves a site,
     * with `%s` for the code
     */
    public const string DESCRIPTION
        = 'a plugin or theme of the site served registers its extension'
        . ' wrongly, `%s`: the detail names the extension and what is wrong'
        . ' with it, in the locale of the request;'
        . ' the request succeeds once that code is mended or deactivated';

    /**
     * @param Wordings $wordings the reasons of every module in words
     */
    public function __construct(
        private Wordings $wordings,
    ) {}

    #[Override]
    public function exceptionClass(): string
    {
        return InvalidExtensionException::class;
    }

    #[Override]
    public function map(Throwable $exception): JsonApiException
    {
        return new JsonApiException(
            self::STATUS,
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
