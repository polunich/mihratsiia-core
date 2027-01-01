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

namespace Polunich\Mihratsiia\Core\Seed\Domain\Files;

use Polunich\Mihratsiia\Core\Seed\Domain\Context;
use Polunich\Mihratsiia\Core\Seed\Domain\Seed;

/**
 * what a new seed file holds: a `Seed` that writes nothing yet
 *
 * @internal
 */
final readonly class SeedTemplate
{
    private function __construct() {}

    /**
     * the classes are named by the code that is loaded,
     * so a copy under another namespace writes its own
     */
    public static function contents(): string
    {
        return sprintf(
            <<<'PHP'
                <?php

                declare(strict_types=1);

                use %s;
                use %s;

                return new class implements Seed {
                    public function run(Context $context): void
                    {
                        // safe to run again: look for a row before adding it
                    }
                };

                PHP,
            Context::class,
            Seed::class,
        );
    }
}
