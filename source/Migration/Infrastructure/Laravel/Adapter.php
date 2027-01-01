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

namespace Polunich\Mihratsiia\Core\Migration\Infrastructure\Laravel;

use Closure;
use Override;
use Polunich\Mihratsiia\Core\Migration\Domain\Batched;
use Polunich\Mihratsiia\Core\Migration\Domain\Context;
use Polunich\Mihratsiia\Core\Migration\Domain\Creation\MigrationWriter;
use Polunich\Mihratsiia\Core\Migration\Domain\Creation\NewMigration;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Adapter as AdapterContract;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Migration;

/**
 * runs files in laravel's format unchanged: `<timestamp>_<name>.php` returning
 * an instance of `Illuminate\Database\Migrations\Migration` with `up()` and,
 * where it can be undone, `down()`. the class is named as a string,
 * so the core never loads illuminate itself;
 * the files bring it with the plugin or theme they belong to.
 *
 * as laravel's migrator, it skips a migration whose `shouldRun()`
 * answers false (`Conditional`). it opens no transaction:
 * laravel wraps a migration only where the schema grammar supports
 * transactional DDL, which mysql's and mariadb's do not. so a file
 * of laravel is run again as any migration is (`Migration`, `Reversible`),
 * its `up()` after a migrate run that died midway and its `down()`
 * after a rollback that died, and it guards what it creates and drops:
 * `hasTable()` and `hasColumn()` of the schema builder, `dropIfExists()`.
 *
 * whatever a runner did to a migration before calling it,
 * such as pointing it at a connection, goes into `$prepare`,
 * called before every `up()`, `down()` and `shouldRun()`.
 *
 * a new migration of an extension with this adapter is a file
 * of laravel's format too (`MigrationWriter`)
 *
 * @api
 */
final readonly class Adapter implements AdapterContract, MigrationWriter
{
    private const string BASE_CLASS
        = 'Illuminate\Database\Migrations\Migration';

    /**
     * @param (Closure(object, Context): void)|null $prepare is given
     *                                                       the migration
     *                                                       and the context
     *                                                       it is about to run
     *                                                       in
     *
     * @api
     */
    public function __construct(
        private ?Closure $prepare = null,
    ) {}

    /**
     * a migration of laravel as one of this runner,
     * reversible where it has a `down()`; null for anything else a file returns
     */
    #[Override]
    public function adapt(
        mixed $value,
        MigrationFile $file,
    ): Migration|Batched|null {
        if (
            ! is_object($value)
            || ! is_a($value, self::BASE_CLASS)
            || ! is_callable([$value, 'up'])
        ) {
            return null;
        }

        $migration = new AdaptedMigration($value, $this->prepare);

        return is_callable([$value, 'down'])
            ? new ReversibleAdaptedMigration($migration)
            : $migration;
    }

    /**
     * the file `make:migration` of laravel writes without a table named.
     * it names no `Schema`, a facade that works in an application
     * of laravel alone, and has a `down()` only where one is asked for:
     * a rollback calls an empty one as well
     */
    #[Override]
    public function contents(NewMigration $migration): string
    {
        $down = '';

        if ($migration->isReversible) {
            $down = <<<'PHP'


                    public function down(): void
                    {
                        // safe to run again: drop only what is there
                    }
                PHP;
        }

        return sprintf(
            <<<'PHP'
                <?php

                declare(strict_types=1);

                use %s;

                return new class extends Migration {
                    public function up(): void
                    {
                        // safe to run again: create what is missing
                    }%s
                };

                PHP,
            self::BASE_CLASS,
            $down,
        );
    }
}
