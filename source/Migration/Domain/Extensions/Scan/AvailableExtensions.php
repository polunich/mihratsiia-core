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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan;

use ArrayIterator;
use Closure;
use IteratorAggregate;
use Override;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Presences;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;

/**
 * extensions whose migration files are known, each with those files,
 * in run order. it is walked by extension id,
 * which PHP gives as an integer where it is of digits
 *
 * @implements IteratorAggregate<string, AvailableMigrations>
 */
final readonly class AvailableExtensions implements IteratorAggregate
{
    /**
     * @param array<string, AvailableMigrations> $byId
     */
    private function __construct(private array $byId) {}

    /**
     * @param list<AvailableMigrations> $extensions in run order (`RunOrder`)
     */
    public static function of(array $extensions): self
    {
        $byId = [];

        foreach ($extensions as $migrations) {
            $byId[$migrations->extension->id->value] = $migrations;
        }

        return new self($byId);
    }

    /**
     * @return ArrayIterator<string, AvailableMigrations>
     */
    #[Override]
    public function getIterator(): ArrayIterator
    {
        return new ArrayIterator($this->byId);
    }

    public function isEmpty(): bool
    {
        return [] === $this->byId;
    }

    public function migrationsOf(ExtensionId $extensionId): ?AvailableMigrations
    {
        return $this->byId[$extensionId->value] ?? null;
    }

    /**
     * @return list<ExtensionId>
     */
    public function ids(): array
    {
        return array_map(
            static fn(Extension $extension): ExtensionId => $extension->id,
            $this->extensions(),
        );
    }

    /**
     * @return list<Extension>
     */
    public function extensions(): array
    {
        return array_map(
            static fn(AvailableMigrations $migrations): Extension
                => $migrations->extension,
            array_values($this->byId),
        );
    }

    public function activeOn(Target $target, Presences $presences): self
    {
        return $this->filtered(
            static fn(AvailableMigrations $migrations): bool
                => $migrations->extension->isActiveOn($target, $presences),
        );
    }

    /**
     * those with a migration for the kind of target,
     * on disk or declared removed
     */
    public function declaring(TargetKind $targetKind): self
    {
        return $this->filtered(
            static fn(AvailableMigrations $migrations): bool
                => $migrations->declares($targetKind),
        );
    }

    /**
     * those that tell a migration of the kind of target removed
     */
    public function removing(TargetKind $targetKind): self
    {
        return $this->filtered(
            static fn(AvailableMigrations $migrations): bool
                => $migrations->extension->declarations->removed->has($targetKind),
        );
    }

    /**
     * @param array<array-key, mixed> $others by extension id
     */
    public function only(array $others): self
    {
        return new self(array_intersect_key($this->byId, $others));
    }

    /**
     * @param array<array-key, mixed> $others by extension id
     */
    public function without(array $others): self
    {
        return new self(array_diff_key($this->byId, $others));
    }

    /**
     * @param Closure(AvailableMigrations): bool $isKept
     *
     * @param-immediately-invoked-callable $isKept
     */
    private function filtered(Closure $isKept): self
    {
        return new self(array_filter($this->byId, $isKept));
    }
}
