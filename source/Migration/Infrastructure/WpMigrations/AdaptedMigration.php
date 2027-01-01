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

// the message of an exception is plain text, which escaping as HTML would alter
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

namespace Polunich\Mihratsiia\Core\Migration\Infrastructure\WpMigrations;

use LogicException;
use Override;
use Polunich\Mihratsiia\Core\Migration\Domain\Context;
use Polunich\Mihratsiia\Core\Migration\Domain\Migration;

/**
 * a migration of `deliciousbrains/wp-migrations` seen as one of the core's:
 * `up()` calls its `run()`
 *
 * @internal made by `Adapter`
 */
final readonly class AdaptedMigration implements Migration
{
    /**
     * @param class-string $class
     */
    public function __construct(
        private string $class,
    ) {}

    #[Override]
    public function up(Context $context): void
    {
        $this->call('run');
    }

    /**
     * makes the migration and calls one of its methods without arguments,
     * as its runner does. the runner loads the upgrade functions
     * of wordpress as it starts, so a migration calls `dbDelta()`
     * without loading it
     */
    public function call(string $method): void
    {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $callable = [new $this->class(), $method];

        if (! is_callable($callable)) {
            throw new LogicException(
                sprintf('%s has no public %s()', $this->class, $method),
            );
        }

        $callable();
    }
}
