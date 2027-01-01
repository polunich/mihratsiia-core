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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Creation;

use Override;
use Polunich\Mihratsiia\Core\Migration\Domain\Context;
use Polunich\Mihratsiia\Core\Migration\Domain\Migration;
use Polunich\Mihratsiia\Core\Migration\Domain\Reversible;

/**
 * the core's own format: a file that returns a `Migration`.
 * it has a `down()` only where one is asked for:
 * an empty one would pass for a migration that can be undone
 */
final readonly class CoreMigrationWriter implements MigrationWriter
{
    /**
     * the classes are named by the code that is loaded,
     * so a copy under another namespace writes its own
     */
    #[Override]
    public function contents(NewMigration $migration): string
    {
        $imports    = [Context::class, Migration::class];
        $interfaces = 'Migration';
        $down       = '';

        if ($migration->isReversible) {
            $imports[]  = Reversible::class;
            $interfaces = 'Migration, Reversible';
            $down       = <<<'PHP'


                    public function down(Context $context): void
                    {
                        // safe to run again: drop only what is there
                    }
                PHP;
        }

        $uses = implode(
            "\n",
            array_map(
                static fn(string $class): string => sprintf('use %s;', $class),
                $imports,
            ),
        );

        return sprintf(
            <<<'PHP'
                <?php

                declare(strict_types=1);

                %s

                return new class implements %s {
                    public function up(Context $context): void
                    {
                        // safe to run again: create what is missing
                    }%s
                };

                PHP,
            $uses,
            $interfaces,
            $down,
        );
    }
}
