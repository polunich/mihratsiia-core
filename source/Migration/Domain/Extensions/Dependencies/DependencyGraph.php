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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Dependencies;

use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Declarations\Declarations;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;

/**
 * the dependencies between the migrations of several extensions,
 * those told from either side (`Extension::withDependencies()`,
 * `Extension::withDependents()`)
 *
 * @internal
 */
final readonly class DependencyGraph
{
    /**
     * @param array<
     *     string,
     *     non-empty-list<Dependency>,
     * > $byDependent by the label of the migration that waits
     */
    public function __construct(
        private array $byDependent = [],
    ) {}

    /**
     * @param list<
     *     array{ExtensionId, Declarations},
     * > $extensions each with what it declares
     */
    public static function of(array $extensions): self
    {
        $byDependent = [];

        foreach ($extensions as [$extensionId, $declarations]) {
            $pairs = $declarations->dependencies->pairs($extensionId);

            foreach ($pairs as [$dependent, $needed]) {
                $byDependent[$dependent->label()][] = new Dependency(
                    $dependent,
                    $needed,
                    isRequired: true,
                );
            }
        }

        foreach ($extensions as [$extensionId, $declarations]) {
            $pairs = $declarations->dependents->pairs($extensionId);

            foreach ($pairs as [$needed, $waiting]) {
                $byDependent[$waiting->label()][] = new Dependency(
                    $waiting,
                    $needed,
                    isRequired: false,
                );
            }
        }

        return new self($byDependent);
    }

    public function isEmpty(): bool
    {
        return [] === $this->byDependent;
    }

    /**
     * what the migration waits for: first what its own extension declares,
     * then what others ask, in the order of the extensions
     *
     * @return list<Dependency>
     */
    public function dependenciesOf(MigrationId $dependent): array
    {
        return $this->byDependent[$dependent->label()] ?? [];
    }

    /**
     * whether a migration of the extension waits for another one
     */
    public function hasDependentOf(ExtensionId $extensionId): bool
    {
        return array_any(
            $this->byDependent,
            static fn(array $dependencies): bool
                => $dependencies[0]->dependent->extensionId->equals($extensionId),
        );
    }

    /**
     * @return list<Dependency> by the migration that waits, in the order
     *                          of the extensions
     */
    public function all(): array
    {
        return array_merge(...array_values($this->byDependent));
    }

    /**
     * the dependencies on the migrations of the extension
     *
     * @return list<Dependency> in the order of `all()`
     */
    public function dependenciesOn(ExtensionId $needed): array
    {
        return array_values(array_filter(
            $this->all(),
            static fn(Dependency $dependency): bool
                => $dependency->needed->extensionId->equals($needed),
        ));
    }

    /**
     * the extensions whose migrations those of the given ones wait for,
     * directly or through another, the given ones left out
     *
     * @param list<ExtensionId> $extensionIds
     *
     * @return list<ExtensionId>
     */
    public function neededBy(array $extensionIds): array
    {
        $needed = [];

        foreach ($this->byDependent as $dependencies) {
            foreach ($dependencies as $dependency) {
                $id    = $dependency->dependent->extensionId->value;
                $other = $dependency->needed->extensionId;

                $needed[$id][$other->value] = $other;
            }
        }

        $found = [];
        $next  = $extensionIds;

        while ([] !== $next) {
            foreach ($needed[array_pop($next)->value] ?? [] as $id => $other) {
                if (
                    ! isset($found[$id])
                    && ! array_any($extensionIds, $other->equals(...))
                ) {
                    $found[$id] = $other;
                    $next[]     = $other;
                }
            }
        }

        return array_values($found);
    }
}
