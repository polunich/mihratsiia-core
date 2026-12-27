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

namespace Polunich\Mihratsiia\Core\Migration\Infrastructure\Laravel;

use Closure;
use LogicException;
use Override;
use Polunich\Mihratsiia\Core\Migration\Domain\Conditional;
use Polunich\Mihratsiia\Core\Migration\Domain\Context;
use Polunich\Mihratsiia\Core\Migration\Domain\Migration;

/**
 * a laravel migration seen as one of the core's: `up()` calls its `up()`,
 * `isApplicable()` its `shouldRun()` where it has one, true otherwise
 *
 * @internal made by `Adapter`
 */
final readonly class AdaptedMigration implements Migration, Conditional
{
    /**
     * @param (Closure(object, Context): void)|null $prepare
     */
    public function __construct(
        private object $migration,
        private ?Closure $prepare,
    ) {}

    #[Override]
    public function up(Context $context): void
    {
        $this->call('up', $context);
    }

    #[Override]
    public function isApplicable(Context $context): bool
    {
        if (! is_callable([$this->migration, 'shouldRun'])) {
            return true;
        }

        return true === $this->call('shouldRun', $context);
    }

    /**
     * prepares the migration for this context, then calls one of its methods
     * without arguments, as laravel's migrator does
     */
    public function call(string $method, Context $context): mixed
    {
        $callable = [$this->migration, $method];

        if (! is_callable($callable)) {
            throw new LogicException(
                sprintf(
                    '%s has no public %s()',
                    $this->migration::class,
                    $method,
                ),
            );
        }

        if (null !== $this->prepare) {
            ($this->prepare)($this->migration, $context);
        }

        return $callable();
    }
}
