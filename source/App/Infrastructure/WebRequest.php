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

namespace Polunich\Mihratsiia\Core\App\Infrastructure;

use DomainException;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;

/**
 * the web request this process serves
 */
final class WebRequest
{
    /**
     * the constant of `wp-config.php` that tells, in whole seconds,
     * how long the web server waits for PHP to answer before it ends
     * the request: PHP is not told the value of its own server
     */
    public const string SERVER_TIMEOUT_SETTING
        = 'MIHRATSIIA_WEB_SERVER_TIMEOUT_SECONDS';

    /**
     * the wait of the web server where `wp-config.php` sets none:
     * the default of nginx (`fastcgi_read_timeout`)
     * and of apache (`TimeOut`)
     */
    private const int DEFAULT_SERVER_TIMEOUT_SECONDS = 60;

    /**
     * the limits of work done inside it, whose client waits no longer
     * than PHP and the web server let the request go on.
     * `max_execution_time` is read as it stands at the call,
     * since `set_time_limit()` changes it; 0 sets no limit
     *
     * @throws DomainException where `wp-config.php` sets the wait
     *                         of the web server as anything
     *                         but a positive whole number
     */
    public static function limits(): Limits
    {
        $timeLimitSeconds     = (int) ini_get('max_execution_time');
        $serverTimeoutSeconds = self::serverTimeoutSeconds();

        return Limits::forCallerWaiting(
            $timeLimitSeconds > 0
                ? min($timeLimitSeconds, $serverTimeoutSeconds)
                : $serverTimeoutSeconds,
        );
    }

    /**
     * @throws DomainException where the constant is anything
     *                         but a positive whole number
     */
    private static function serverTimeoutSeconds(): int
    {
        if (! defined(self::SERVER_TIMEOUT_SETTING)) {
            return self::DEFAULT_SERVER_TIMEOUT_SECONDS;
        }

        $seconds = constant(self::SERVER_TIMEOUT_SETTING);

        if (! is_int($seconds) || $seconds < 1) {
            throw new DomainException(
                sprintf(
                    '%s in wp-config.php is the wait of the web server in whole seconds, a positive integer such as 60; %s given',
                    self::SERVER_TIMEOUT_SETTING,
                    // the value as PHP writes it, so the message shows its type
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
                    var_export($seconds, true),
                ),
            );
        }

        return $seconds;
    }
}
