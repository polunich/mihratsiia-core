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

namespace Polunich\Mihratsiia\Core\Site\Presentation\RestApi;

use Override;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Site\Domain\UnreachedException;
use Polunich\Mihratsiia\Core\Site\Presentation\Wording;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\ErrorDescription;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\ExceptionMapper;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\JsonApiException;
use Throwable;

/**
 * @internal a process of another site did not serve the request:
 *           502, since the server acted as a gateway to that site
 *           and got no valid response from it (RFC 9110 15.6.3),
 *           with the code core gives a failed loopback
 *           (`wp_edit_theme_plugin_file()`) and the core's own words,
 *           which name the site and why, in the locale of the request.
 *           the library titles a 5xx it has no word of its own for as a 500,
 *           so the error carries the title of 502 itself
 *
 * @implements ExceptionMapper<UnreachedException>
 */
final readonly class UnreachedMapper implements ExceptionMapper
{
    public const string CODE = QualifiedName::PLATFORM_NAMESPACE
        . '_loopback_request_failed';

    public const int STATUS = 502;

    #[Override]
    public function exceptionClass(): string
    {
        return UnreachedException::class;
    }

    #[Override]
    public function map(Throwable $exception): JsonApiException
    {
        return new JsonApiException(
            self::STATUS,
            [
                new ErrorDescription(
                    self::CODE,
                    title: 'bad gateway',
                    detail: Wording::of(Reason::of($exception)),
                ),
            ],
            $exception,
        );
    }
}
