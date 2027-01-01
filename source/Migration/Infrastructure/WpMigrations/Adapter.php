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

namespace Polunich\Mihratsiia\Core\Migration\Infrastructure\WpMigrations;

use Override;
use Polunich\Mihratsiia\Core\Migration\Domain\Batched;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Adapter as AdapterContract;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationCategory;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Migration;
use ReflectionClass;

/**
 * runs files in the format of `deliciousbrains/wp-migrations` unchanged:
 * `<yyyy>_<mm>_<dd>_<class>.php` declaring a class with `run()` and,
 * where it can be undone, `rollback()`. the class is the one that runner
 * takes for the file: the rest of the file name in camel case,
 * `_` parting its words, in any namespace.
 * it is looked for among the classes the file itself declares,
 * where that runner takes the first class of the process
 * whose name ends alike, which may be one of other code.
 * nothing of that package is needed but by a file that extends
 * its `AbstractMigration`: the plugin or theme of such a file
 * keeps the package installed.
 *
 * as that runner, it makes the migration without arguments each time
 * it calls it and loads `dbDelta()` first, opens no transaction,
 * and takes a class without `rollback()` for one that cannot be undone.
 * a file of that runner is run again as any migration is (`Migration`,
 * `Reversible`), its `run()` after a migrate run that died midway
 * and its `rollback()` after a rollback that died,
 * so it guards what it creates and drops
 *
 * @api
 */
final readonly class Adapter implements AdapterContract
{
    /**
     * a migration of that runner as one of this,
     * reversible where its class has a `rollback()`;
     * null for a file that declares no such class
     */
    #[Override]
    public function adapt(
        mixed $value,
        MigrationFile $file,
    ): Migration|Batched|null {
        $class = self::classOf($file);

        if (null === $class || ! method_exists($class, 'run')) {
            return null;
        }

        $migration = new AdaptedMigration($class);

        return method_exists($class, 'rollback')
            ? new ReversibleAdaptedMigration($migration)
            : $migration;
    }

    /**
     * the class the file declares under the name that runner derives
     *
     * @return class-string|null
     */
    private static function classOf(MigrationFile $file): ?string
    {
        $path = realpath($file->path);

        // that runner has no repeatable migration
        if (
            false === $path
            || MigrationCategory::Versioned !== $file->category
        ) {
            return null;
        }

        // the words after the date: `<yyyy>_<mm>_<dd>_<words>`
        [, , , $words] = explode('_', $file->name->value, 4);
        $name          = str_replace('_', '', ucwords($words, '_'));

        return array_find(
            get_declared_classes(),
            static fn(string $class): bool
                => self::isDeclaredIn($class, $name, $path),
        );
    }

    /**
     * whether the class bears the name, in whatever namespace,
     * and the file at the path declares it
     *
     * @param class-string $class
     */
    private static function isDeclaredIn(
        string $class,
        string $name,
        string $path,
    ): bool {
        if ($class !== $name && ! str_ends_with($class, '\\' . $name)) {
            return false;
        }

        return $path === new ReflectionClass($class)->getFileName();
    }
}
