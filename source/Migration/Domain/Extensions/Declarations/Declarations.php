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
 * what an extension declares beside the files of its migrations:
 * which were removed, need others or wait for an operator,
 * whether they are applied automatically, and where its seeds are.
 * the contents of an applied file are frozen,
 * so what is learned of a migration after its release is declared here
 *
 * @internal
 */
final readonly class Declarations
{
    public function __construct(
        public RemovedMigrations $removed,
        /**
         * the migrations each one of the extension needs
         */
        public LinkedMigrations $dependencies,
        /**
         * the migrations of other extensions that wait for each one of it
         */
        public LinkedMigrations $dependents,
        public ManualMigrations $manual,
        public SeedDirectories $seeds,
        /**
         * whether a site applies the migrations of the extension
         * with no operator asking for it, but for the manual ones
         */
        public bool $isAutomatic,
    ) {}

    public static function none(): self
    {
        return new self(
            RemovedMigrations::none(),
            LinkedMigrations::none(),
            LinkedMigrations::none(),
            ManualMigrations::none(),
            SeedDirectories::none(),
            isAutomatic: false,
        );
    }

    /**
     * whether a site applies the migration of the extension
     * with no operator asking for it
     */
    public function appliesAutomatically(MigrationName $name): bool
    {
        return $this->isAutomatic && ! $this->manual->has($name);
    }

    /**
     * a line for each fact declared of the migrations, in a fixed order:
     * the same declarations give the same lines
     *
     * @return list<string>
     */
    public function facts(): array
    {
        return [
            ...$this->removed->facts(),
            ...$this->dependencies->facts('dependency'),
            ...$this->dependents->facts('dependent'),
            ...$this->manual->facts(),
            ...($this->isAutomatic ? ['automatic'] : []),
        ];
    }

    public function withRemoved(RemovedMigrations $removed): self
    {
        return new self(
            $removed,
            $this->dependencies,
            $this->dependents,
            $this->manual,
            $this->seeds,
            isAutomatic: $this->isAutomatic,
        );
    }

    public function withDependencies(LinkedMigrations $dependencies): self
    {
        return new self(
            $this->removed,
            $dependencies,
            $this->dependents,
            $this->manual,
            $this->seeds,
            isAutomatic: $this->isAutomatic,
        );
    }

    public function withDependents(LinkedMigrations $dependents): self
    {
        return new self(
            $this->removed,
            $this->dependencies,
            $dependents,
            $this->manual,
            $this->seeds,
            isAutomatic: $this->isAutomatic,
        );
    }

    public function withManual(ManualMigrations $manual): self
    {
        return new self(
            $this->removed,
            $this->dependencies,
            $this->dependents,
            $manual,
            $this->seeds,
            isAutomatic: $this->isAutomatic,
        );
    }

    public function withSeeds(SeedDirectories $seeds): self
    {
        return new self(
            $this->removed,
            $this->dependencies,
            $this->dependents,
            $this->manual,
            $seeds,
            isAutomatic: $this->isAutomatic,
        );
    }

    public function withAutomaticMigration(): self
    {
        return new self(
            $this->removed,
            $this->dependencies,
            $this->dependents,
            $this->manual,
            $this->seeds,
            isAutomatic: true,
        );
    }

    public function withoutAutomaticMigration(): self
    {
        return new self(
            $this->removed,
            $this->dependencies,
            $this->dependents,
            $this->manual,
            $this->seeds,
            isAutomatic: false,
        );
    }
}
