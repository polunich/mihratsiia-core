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

namespace Polunich\Mihratsiia\Core\Site\Presentation\Cli;

use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Shared\Presentation\WholeNumber;

/**
 * the site a command is given, by its id
 */
final readonly class SiteArgument
{
    public function __construct(
        private Console $console,
    ) {}

    /**
     * the id the argument gives;
     * the command fails where it is no number from 1 on that an integer holds
     */
    public function id(string $value): SiteId
    {
        $id = WholeNumber::positive($value);

        if (null === $id) {
            $this->console->fail(
                sprintf(
                    'a site is named by a whole number from 1 to %d, "%s" given',
                    PHP_INT_MAX,
                    $value,
                ),
            );
        }

        return new SiteId($id);
    }
}
