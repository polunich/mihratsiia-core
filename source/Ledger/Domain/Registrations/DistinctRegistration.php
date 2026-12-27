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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Registrations;

use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * one registration of an extension,
 * once however many sites register the extension so:
 * with the variants of it their checks kept,
 * and whether the code of the process registers it so as well
 *
 * @internal
 */
final readonly class DistinctRegistration
{
    /**
     * @param list<Variant> $variants those of the registration that a site
     *                                other than `$processSiteId` keeps,
     *                                in the order of their fingerprints
     */
    public function __construct(
        public Registration $registration,
        public array $variants,
        /**
         * the site of the process,
         * where the code it loaded registers the extension so;
         * null where that code does not, or is not the whole code of its site
         */
        public ?SiteId $processSiteId = null,
        /**
         * a site other than `$processSiteId` whose last check keeps
         * the registration, as it was read; null where none does,
         * which leaves `$variants` empty
         */
        public ?SiteId $keeperSiteId = null,
    ) {}
}
