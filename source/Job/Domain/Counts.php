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

/**
 * what the sites of a job came to, counted over them
 */
final readonly class Counts
{
    /**
     * @param int $completedCount sites completed
     * @param int $unreachedCount sites no process served
     * @param int $incompleteCount sites left incomplete
     * @param int $finishedCount sites whose last call ended them:
     *                           completed, unreached, left incomplete
     *                           or failed; a site to be called again is not
     * @param int $errorCount sites that came to an error (`Conclusion::Error`)
     * @param int $warningCount sites that came
     *                          to a warning (`Conclusion::Warning`)
     */
    public function __construct(
        public int $completedCount = 0,
        public int $unreachedCount = 0,
        public int $incompleteCount = 0,
        public int $finishedCount = 0,
        public int $errorCount = 0,
        public int $warningCount = 0,
    ) {}
}
