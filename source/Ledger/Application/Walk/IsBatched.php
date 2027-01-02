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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Walk;

use Polunich\Mihratsiia\Core\Migration\Domain\Batched;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\Resolver;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Throwable;

/**
 * whether a file holds a batched migration.
 * to tell it the file is run, so the answer is remembered
 * for as long as the process runs, which one instance serves:
 * a run asks of the same file more than once
 *
 * @internal
 */
final class IsBatched
{
    /**
     * @var array<string, bool> by the path of the file
     */
    private array $answers = [];

    public function __construct(
        private readonly Resolver $resolver,
    ) {}

    /**
     * a file that gives no migration holds no batched one,
     * and fails as it is resolved
     */
    public function __invoke(MigrationFile $file): bool
    {
        return $this->answers[$file->path] ??= $this->holdsBatched($file);
    }

    private function holdsBatched(MigrationFile $file): bool
    {
        try {
            return $this->resolver->resolve($file) instanceof Batched;
        } catch (Throwable) {
            return false;
        }
    }
}
