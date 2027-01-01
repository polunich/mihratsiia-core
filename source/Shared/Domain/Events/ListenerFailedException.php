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

namespace Polunich\Mihratsiia\Core\Shared\Domain\Events;

use RuntimeException;
use Throwable;

/**
 * a listener of an action or a filter the core fires threw.
 * the work ends there,
 * and the failure is never recorded as what the work came to:
 * the listener is code outside the core.
 * a listener of an event fails after what the event announced was written
 *
 * @api
 */
final class ListenerFailedException extends RuntimeException
{
    /**
     * @internal
     *
     * @param Throwable $previous what the listener threw
     */
    public static function inAction(string $action, Throwable $previous): self
    {
        return new self(
            sprintf(
                'a listener of the action %s failed: %s',
                $action,
                $previous->getMessage(),
            ),
            previous: $previous,
        );
    }

    /**
     * @internal
     *
     * @param Throwable $previous what the listener threw
     */
    public static function inFilter(string $filter, Throwable $previous): self
    {
        return new self(
            sprintf(
                'a listener of the filter %s failed: %s',
                $filter,
                $previous->getMessage(),
            ),
            previous: $previous,
        );
    }
}
