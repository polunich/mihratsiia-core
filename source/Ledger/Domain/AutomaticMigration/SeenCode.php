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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\AutomaticMigration;

use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;

/**
 * the code whose automatic migrations the site of this process
 * has seen to, so that a request of the same code reads no more than this
 */
interface SeenCode
{
    /**
     * as the process read it first, which costs a request nothing.
     * a cache of the site may hold an older value than the site keeps
     */
    public function fingerprints(): SeenFingerprints;

    /**
     * as it is kept at the call: another process may have changed it
     * since this one read it first
     *
     * @throws DatabaseException
     */
    public function storedFingerprints(): SeenFingerprints;

    /**
     * replaces what the site keeps. the requests that follow read it
     * (`fingerprints()`), even where a cache of the site held an older value
     */
    public function keep(SeenFingerprints $fingerprints): void;

    /**
     * the next request sees to the code of the site, whatever it is
     */
    public function forget(): void;
}
