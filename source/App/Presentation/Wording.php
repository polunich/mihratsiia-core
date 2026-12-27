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

namespace Polunich\Mihratsiia\Core\App\Presentation;

use Polunich\Mihratsiia\Core\App\Domain\Standing;

/**
 * what the selection made of a copy of the core,
 * in the words of whoever reads it: the check of site health and the REST API
 *
 * @internal
 */
final class Wording
{
    private function __construct() {}

    public static function of(Standing $standing): string
    {
        return match ($standing) {
            Standing::Selected => __('running', 'mihratsiia-core'),
            Standing::Prefixed => __(
                'prefixed, never runs',
                'mihratsiia-core',
            ),
            Standing::NeedsNewerPhp => __(
                'needs a newer PHP than the site runs',
                'mihratsiia-core',
            ),
            Standing::NeedsNewerWordPress => __(
                'needs a newer WordPress than the site runs',
                'mihratsiia-core',
            ),
            Standing::Superseded => __(
                'not running, as the site runs a copy as new or newer',
                'mihratsiia-core',
            ),
            Standing::RegisteredLate => __(
                'newer, registered after the site chose, runs from the next request',
                'mihratsiia-core',
            ),
        };
    }
}
