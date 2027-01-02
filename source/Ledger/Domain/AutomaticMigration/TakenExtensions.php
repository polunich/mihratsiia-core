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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\AutomaticMigration;

use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;

/**
 * the extensions of a run that applies what migrates automatically:
 * those that ask for it, and every one they run after,
 * directly or through others, as one of these with a migration to apply
 * holds them back
 *
 * @internal
 */
final readonly class TakenExtensions
{
    private function __construct() {}

    /**
     * @param list<Extension> $extensions each after those it runs after
     *
     * @return list<Extension> in the order given, none where no extension
     *                         migrates automatically
     */
    public static function of(array $extensions): array
    {
        $needed = [];
        $taken  = [];

        foreach (array_reverse($extensions) as $extension) {
            $id = $extension->id->value;

            if (! $extension->declarations->isAutomatic && ! isset($needed[$id])) {
                continue;
            }

            $taken[] = $extension;

            foreach ($extension->after as $before) {
                $needed[$before->value] = true;
            }
        }

        return array_reverse($taken);
    }
}
