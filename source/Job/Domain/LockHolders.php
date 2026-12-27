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

namespace Polunich\Mihratsiia\Core\Job\Domain;

use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;

/**
 * who holds the lock of the network, as a module that takes it knows:
 * the reason of a held lock told with its holder, where the module holds it
 */
interface LockHolders
{
    /**
     * @param Reason $held the reason the lock gave,
     *                     as `LockHeldException` carries it
     *
     * @return Reason|null the reason naming who holds the lock,
     *                     null where this module does not hold it
     *
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    public function holderOf(Reason $held): ?Reason;
}
