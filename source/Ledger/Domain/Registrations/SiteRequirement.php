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

use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;

/**
 * what work that names an extension requires of a site to do anything there:
 * a site that does not meet it passes over the id
 *
 * @internal
 */
enum SiteRequirement
{
    /**
     * the code of the site registers the extension: enough where the work
     * reads its files alone, or leaves the migrations of the site
     */
    case Registers;

    /**
     * the site has targets of the extension: itself where the code
     * of the extension runs there, the ones above the sites
     * wherever that code is registered with a directory for them
     */
    case Runs;

    /**
     * @param Registration $registration the extension as the site registers it
     */
    public function isMetBy(Registration $registration): bool
    {
        return match ($this) {
            self::Registers => true,
            self::Runs      => Activation::None !== $registration->activation
                || isset($registration->directories[TargetKind::Installation->value])
                || isset($registration->directories[TargetKind::Network->value]),
        };
    }
}
