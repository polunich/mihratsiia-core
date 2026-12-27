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

namespace Polunich\Mihratsiia\Core\Shared\Domain\Lock;

use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use RuntimeException;
use Throwable;

/**
 * another process holds the lock: a conflict, not a failure;
 * the same call succeeds once that process lets go
 *
 * @api
 */
final class LockHeldException extends RuntimeException implements Explained
{
    /**
     * another process holds the lock: `waitSeconds`, how long this one waited,
     * 0 for not at all
     */
    public const string HELD = QualifiedName::PLATFORM_NAMESPACE . '/lock held';

    /**
     * a process of another network
     * of the installation holds the lock of what the networks share:
     * `waitSeconds`, how long this one waited, 0 for not at all
     */
    public const string HELD_BY_ANOTHER_NETWORK
        = QualifiedName::PLATFORM_NAMESPACE . '/lock held by another network';

    /**
     * @internal
     *
     * @param string|null $message the reason with what the lock kept
     *                             from being done, null for the reason alone
     */
    public function __construct(
        public readonly Reason $reason,
        ?string $message = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            $message ?? $reason->summary(),
            previous: $previous,
        );
    }

    /**
     * @internal
     */
    public static function afterWaiting(int $waitSeconds): self
    {
        return new self(new Reason(
            self::HELD,
            ['waitSeconds' => $waitSeconds],
        ));
    }

    /**
     * @internal
     */
    public static function byAnotherNetwork(
        int $waitSeconds,
        ?Throwable $previous = null,
    ): self {
        return new self(
            new Reason(
                self::HELD_BY_ANOTHER_NETWORK,
                ['waitSeconds' => $waitSeconds],
            ),
            previous: $previous,
        );
    }
}
