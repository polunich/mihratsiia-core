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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Declarations;

use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;

/**
 * where the seeds of an extension are, a directory for each kind of target
 * it has seeds for
 *
 * @internal
 */
final readonly class SeedDirectories
{
    /**
     * @param array<value-of<TargetKind>, string> $directories
     */
    public function __construct(
        private array $directories,
    ) {}

    public static function none(): self
    {
        return new self([]);
    }

    /**
     * @return list<TargetKind> the kinds of target the extension has
     *                          a directory of seeds for
     */
    public function targetKinds(): array
    {
        return array_map(
            TargetKind::from(...),
            array_keys($this->directories),
        );
    }

    public function directory(TargetKind $targetKind): ?string
    {
        return $this->directories[$targetKind->value] ?? null;
    }
}
