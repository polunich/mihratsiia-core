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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes;

use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\InvalidMigrationFileException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Throwable;

/**
 * @internal the text a failure is recorded with,
 *           PHP's own text of a throwable without its trace:
 *           the class tells a type error from a refusal of the database,
 *           the place the line that threw
 */
final readonly class ErrorDescription
{
    private function __construct() {}

    /**
     * why the code of an extension failed: the reason of an extension
     * or a migration file refused, the text of any other failure
     */
    public static function reason(Throwable $exception): Reason
    {
        if (
            $exception instanceof InvalidMigrationFileException
            || $exception instanceof InvalidExtensionException
        ) {
            return $exception->reason;
        }

        return Reason::failure(self::of($exception));
    }

    public static function of(Throwable $exception): string
    {
        return sprintf(
            '%s: %s in %s:%d',
            $exception::class,
            $exception->getMessage(),
            $exception->getFile(),
            $exception->getLine(),
        );
    }
}
