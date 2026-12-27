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

namespace Polunich\Mihratsiia\Core\Shared\Presentation;

use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;

/**
 * a reason in the words of whoever reads it, in the locale wordpress translates
 * to for the request: the reasons the shared kernel tells.
 * the wording of each module words its own reasons
 * and hands the rest to the module it depends on,
 * down to this one, which gives a code no module words,
 * one an earlier or a later release kept, as it is kept
 *
 * @internal
 */
final class Wording
{
    private function __construct() {}

    public static function of(Reason $reason): string
    {
        return match ($reason->code) {
            Reason::FAILED => sprintf(
                /* translators: %s: what the code threw,
                 * as PHP or the database wrote it, in english */
                __('failed: %s', 'mihratsiia-core'),
                $reason->text('detail'),
            ),
            LockHeldException::HELD => self::held(
                $reason->number('waitSeconds'),
            ),
            LockHeldException::HELD_BY_ANOTHER_NETWORK
                    => self::heldByAnotherNetwork($reason->number('waitSeconds')),
            default => $reason->summary(),
        };
    }

    /**
     * that another process holds the lock, after how long this one waited
     * for it, 0 for not at all
     */
    public static function held(int $waitSeconds): string
    {
        if (0 === $waitSeconds) {
            return __(
                'another process holds the lock; retry once it lets go',
                'mihratsiia-core',
            );
        }

        return sprintf(
            /* translators: %d: how many seconds
             * this process waited for the lock */
            _n(
                'another process holds the lock after %d s of waiting; retry once it lets go',
                'another process holds the lock after %d s of waiting; retry once it lets go',
                $waitSeconds,
                'mihratsiia-core',
            ),
            $waitSeconds,
        );
    }

    /**
     * that another network is at work on what the networks share,
     * after how long this process waited for it, 0 for not at all
     */
    private static function heldByAnotherNetwork(int $waitSeconds): string
    {
        if (0 === $waitSeconds) {
            return __(
                'another network of the installation is changing what the networks share; retry once it is done',
                'mihratsiia-core',
            );
        }

        return sprintf(
            /* translators: %d: how many seconds
             * this process waited for the other network */
            _n(
                'another network of the installation is still changing what the networks share after %d s of waiting; retry once it is done',
                'another network of the installation is still changing what the networks share after %d s of waiting; retry once it is done',
                $waitSeconds,
                'mihratsiia-core',
            ),
            $waitSeconds,
        );
    }
}
