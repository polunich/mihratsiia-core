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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries;

/**
 * the summary of a site as a reader is told it:
 * what the last check of the site found,
 * and whether that check is stale as the reader asks (`StaleChecks`)
 *
 * @internal
 */
final readonly class ToldSummary
{
    public function __construct(
        public StatusSummary $summary,
        /**
         * whether the counts may be out of date; null while the site
         * was never checked, as the counts are
         */
        public ?bool $isStale,
    ) {}
}
