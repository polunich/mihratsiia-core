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

namespace Polunich\Mihratsiia\Core\App\Application;

use Closure;
use Polunich\Mihratsiia\Core\App\Domain\Copies;
use Polunich\Mihratsiia\Core\App\Domain\Copy;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\NumberedRecord;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;

/**
 * the copies of the core on the site,
 * in the order they registered, each with what the selection made of it
 * and whether it is as new as the tables need, as this process sees them:
 * the plugins and themes active on its site bundle them.
 * composer runs the registration of a version once in a process,
 * so a version that several plugins or themes bundle unprefixed is one copy,
 * with the directory of the one wordpress loads first
 *
 * @internal
 */
final readonly class ReadCopies
{
    /**
     * @param Closure(): Copies $copies
     * @param Closure(): ?string $floor the lowest version of the core
     *                                  the tables of the core need,
     *                                  null where no module made its tables
     */
    public function __construct(
        private Closure $copies,
        private Closure $floor,
    ) {}

    /**
     * the copies numbered in the order they registered. a site holds a few,
     * so a window is cut from all of them
     *
     * @return Page<NumberedRecord<CopyView>>
     *
     * @throws DatabaseException when the lowest version the tables need
     *                           cannot be read
     */
    public function __invoke(Query $query): Page
    {
        $copies = ($this->copies)();
        $floor  = ($this->floor)();
        $older  = null === $floor ? [] : $copies->olderThan($floor);

        return NumberedRecord::listOf(array_map(
            static fn(Copy $copy): CopyView
                => self::viewOf($copy, $copies, $older),
            $copies->all,
        ))->find($query);
    }

    /**
     * @param list<Copy> $older the copies of a version below the lowest
     *                          the tables need
     */
    private static function viewOf(
        Copy $copy,
        Copies $copies,
        array $older,
    ): CopyView {
        return new CopyView(
            $copy,
            $copies->standingOf($copy),
            canUseTables: ! in_array($copy, $older, true),
        );
    }
}
