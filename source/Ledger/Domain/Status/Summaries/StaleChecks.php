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

use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Variant;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * which checks of the sites are stale, as one process reads it for one answer:
 * the counts a check kept are told with the word that they may be out of date.
 * a check is stale where the plugins or the theme of its site changed
 * since its process began to load them (`StatusSummary::$hasSiteChanged`);
 * where it kept a registration with a fingerprint
 * that is not the one read of that registration since (`$staleVariants`);
 * where it was made no later than the second the code of an owner changed
 * in and a check made since keeps an extension of that owner
 * in a form this one does not hold (`$laterForms`),
 * as a check of that second may have read the code before the change;
 * and where it is the one of the site of the process,
 * whose code registers something else than the check kept (`$changedSiteId`)
 *
 * @internal
 */
final readonly class StaleChecks
{
    /**
     * @param list<Variant> $staleVariants the variants whose fingerprint
     *                                     is not the one the process reads
     *                                     of their registration
     * @param list<LaterForm> $laterForms the forms that checks later
     *                                    than a change of code keep
     * @param SiteId|null $changedSiteId the site of the process
     *                                   where its code registers otherwise
     *                                   than its check kept,
     *                                   null where the two agree
     *                                   or the process cannot tell
     */
    public function __construct(
        public array $staleVariants = [],
        public array $laterForms = [],
        public ?SiteId $changedSiteId = null,
    ) {}
}
