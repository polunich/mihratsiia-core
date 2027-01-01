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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Baselines;

use DateTimeImmutable;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * @internal one row of a history table: a migration its runner applied
 */
final readonly class HistoryRow
{
    /**
     * @param SiteId|null $siteId the site whose table holds the row,
     *                            null where one table tells of the network
     *                            or of the installation
     * @param string $name the name as the table holds it
     * @param DateTimeImmutable|null $time when the runner applied it,
     *                                     null where the table tells none
     */
    public function __construct(
        public ?SiteId $siteId,
        public string $name,
        public ?DateTimeImmutable $time,
    ) {}
}
