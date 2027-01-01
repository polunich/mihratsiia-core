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

use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;

/**
 * the migrations of an extension that wait for an operator:
 * a migrate run that nobody asked for passes over them.
 * each is kept as the code names it, a name no migration takes included,
 * since none of the files bears it (`AvailableMigrations`)
 *
 * @internal
 */
final readonly class ManualMigrations
{
    /**
     * @param list<string> $names in the order of their bytes, each once
     */
    private function __construct(
        public array $names,
    ) {}

    public static function none(): self
    {
        return new self([]);
    }

    /**
     * @param list<string> $names
     */
    public static function of(array $names): self
    {
        $ordered = array_unique($names);

        sort($ordered, SORT_STRING);

        return new self($ordered);
    }

    /**
     * @return list<string> a line for each migration (`Declarations::facts()`)
     */
    public function facts(): array
    {
        return array_map(
            static fn(string $name): string => 'manual ' . base64_encode($name),
            $this->names,
        );
    }

    public function has(MigrationName $name): bool
    {
        return in_array($name->value, $this->names, true);
    }
}
