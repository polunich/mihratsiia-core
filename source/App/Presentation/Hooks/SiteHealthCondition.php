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

namespace Polunich\Mihratsiia\Core\App\Presentation\Hooks;

/**
 * a condition of the copies the test of site health found to hold:
 * its paragraph goes to the description,
 * and the first that holds, as the test lists them from the worst,
 * gives the label and the status (`SiteHealth`)
 *
 * @internal
 */
final readonly class SiteHealthCondition
{
    /**
     * @param 'critical'|'recommended'|'good' $status as site health
     *                                                names a result
     */
    public function __construct(
        public string $status,
        public string $label,
        public string $paragraph,
    ) {}
}
