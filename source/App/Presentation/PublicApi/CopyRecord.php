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

namespace Polunich\Mihratsiia\Core\App\Presentation\PublicApi;

use Polunich\Mihratsiia\Core\App\Application\CopyView;
use Polunich\Mihratsiia\Core\App\Domain\Standing;

/**
 * a copy of the core on the site, read once:
 * what the selection made of it and whether it is as new as the tables need,
 * as the REST API and WP-CLI show it
 *
 * @api
 */
final readonly class CopyRecord
{
    /**
     * @param string $directory where the copy is, inside the plugin or theme
     *                          that bundles it
     * @param string $namespace the namespace of its classes,
     *                          another where a tool prefixed them
     * @param bool $canUseTables false for a copy older
     *                           than the lowest version of the core the tables
     *                           of the installation need:
     *                           where the site runs it, the core refuses
     *                           to use them; true for any other copy,
     *                           and for every copy where no tables were made
     */
    public function __construct(
        public string $version,
        public Standing $standing,
        public string $directory,
        public string $namespace,
        public string $requiredPhpVersion,
        public string $requiredWordPressVersion,
        public bool $canUseTables,
    ) {}

    /**
     * @internal
     */
    public static function fromView(CopyView $view): self
    {
        $copy = $view->copy;

        return new self(
            $copy->version,
            $view->standing,
            $copy->directory,
            $copy->namespace,
            $copy->requiredPhpVersion,
            $copy->requiredWordPressVersion,
            canUseTables: $view->canUseTables,
        );
    }
}
