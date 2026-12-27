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

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure;

use Override;
use Polunich\Mihratsiia\Core\Vendor\Psr\Log\AbstractLogger;
use Polunich\Mihratsiia\Core\Vendor\Psr\Log\InvalidArgumentException;
use Polunich\Mihratsiia\Core\Vendor\Psr\Log\LogLevel;
use Stringable;
use Throwable;

/**
 * PSR-3 over `error_log()`, where core writes and `WP_DEBUG_LOG` points:
 * `wp_trigger_error()` records nothing without `WP_DEBUG`.
 * a placeholder takes a context value that has a form as text and stays
 * as written otherwise, since PSR-3 lets no context value raise an error.
 * a throwable under `exception` follows
 * on the next lines with its trace and previous throwables
 */
final class ErrorLogLogger extends AbstractLogger
{
    private const array LEVELS = [
        LogLevel::EMERGENCY,
        LogLevel::ALERT,
        LogLevel::CRITICAL,
        LogLevel::ERROR,
        LogLevel::WARNING,
        LogLevel::NOTICE,
        LogLevel::INFO,
        LogLevel::DEBUG,
    ];

    /**
     * @param array<array-key, mixed> $context
     *
     * @throws InvalidArgumentException when the level is none
     *                                  of the eight of PSR-3
     */
    #[Override]
    public function log(
        $level,
        string|Stringable $message,
        array $context = [],
    ): void {
        if (! is_string($level) || ! in_array($level, self::LEVELS, true)) {
            throw new InvalidArgumentException(
                sprintf(
                    'the log level %s is none of the eight of PSR-3',
                    is_string($level) ? $level : get_debug_type($level),
                ),
            );
        }

        $line = sprintf(
            'mihratsiia %s: %s',
            $level,
            self::interpolated((string) $message, $context),
        );
        $exception = $context['exception'] ?? null;

        if ($exception instanceof Throwable) {
            $line .= "\n" . $exception;
        }

        // the one log of the core, which must write in production too
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        error_log($line);
    }

    /**
     * @param array<array-key, mixed> $context
     */
    private static function interpolated(
        string $message,
        array $context,
    ): string {
        $replacements = [];

        foreach ($context as $key => $value) {
            if (
                is_scalar($value)
                || null === $value
                || $value instanceof Stringable
            ) {
                $replacements['{' . $key . '}'] = match ($value) {
                    true    => 'true',
                    false   => 'false',
                    default => (string) $value,
                };
            }
        }

        return strtr($message, $replacements);
    }
}
