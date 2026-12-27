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

use Closure;
use Polunich\Mihratsiia\Core\App\Domain\Copies;
use Polunich\Mihratsiia\Core\App\Domain\Standing;

/**
 * tells the developer of each prefixed copy of the core,
 * as wordpress tells of code that calls it wrongly
 * (`_doing_it_wrong()`, shown where `WP_DEBUG` is on).
 * the words are translated, so it reports once the core's languages loaded
 */
final readonly class PrefixedCopies
{
    /**
     * @param Closure(): Copies $copies
     * @param string $registration what a prefixed copy registers by,
     *                             the name the notice gives
     * @param string $version the version of the core that adds the notice
     */
    public function __construct(
        private Closure $copies,
        private string $registration,
        private string $version,
    ) {}

    public function report(): void
    {
        foreach (($this->copies)()->withStanding(Standing::Prefixed) as $copy) {
            _doing_it_wrong(
                esc_html($this->registration),
                esc_html(sprintf(
                    /* translators: %s: the directory of a copy of the core */
                    __(
                        'the copy of the Mihratsiia core in %s is prefixed, so it never runs and nothing loads its classes: bundle the core without prefixing its namespace.',
                        'mihratsiia-core',
                    ),
                    $copy->directory,
                )),
                esc_html($this->version),
            );
        }
    }
}
