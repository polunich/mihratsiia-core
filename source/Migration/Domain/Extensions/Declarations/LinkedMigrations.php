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

use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;

/**
 * other migrations by the migration of an extension they are linked with:
 * those that it needs, or those that wait for it
 *
 * @internal
 */
final readonly class LinkedMigrations
{
    /**
     * @param array<
     *     string,
     *     non-empty-array<string, MigrationId>,
     * > $linked by the name of the migration of the extension,
     *           then by the label of the other one, each in its order
     */
    private function __construct(
        private array $linked,
    ) {}

    public static function none(): self
    {
        return new self([]);
    }

    /**
     * with one more link, once however often it is told
     *
     * @param MigrationName $name the migration of the extension
     */
    public function with(MigrationName $name, MigrationId $other): self
    {
        $linked = $this->linked;

        $linked[$name->value][$other->label()] = $other;

        ksort($linked, SORT_STRING);
        ksort($linked[$name->value], SORT_STRING);

        return new self($linked);
    }

    /**
     * @return array<string, non-empty-list<string>> the labels of the others
     *                                               by the name
     *                                               of the migration
     *                                               of the extension
     */
    public function labels(): array
    {
        return array_map(array_keys(...), $this->linked);
    }

    /**
     * @param string $link the word for what links the two
     *
     * @return list<string> a line for each link (`Declarations::facts()`)
     */
    public function facts(string $link): array
    {
        $facts = [];

        foreach ($this->labels() as $name => $labels) {
            foreach ($labels as $label) {
                $facts[] = implode(' ', [$link, $name, $label]);
            }
        }

        return $facts;
    }

    /**
     * the others linked with the migration of the extension
     *
     * @return list<MigrationId> in the order of their labels
     */
    public function of(MigrationName $name): array
    {
        return array_values($this->linked[$name->value] ?? []);
    }

    /**
     * each link as the two migrations
     *
     * @param ExtensionId $extensionId the extension that tells of them
     *
     * @return list<array{MigrationId, MigrationId}> the one
     *                                               of the extension first
     */
    public function pairs(ExtensionId $extensionId): array
    {
        $pairs = [];

        foreach ($this->linked as $name => $others) {
            $ofExtension = new MigrationId(
                $extensionId,
                new MigrationName($name),
            );

            foreach ($others as $other) {
                $pairs[] = [$ofExtension, $other];
            }
        }

        return $pairs;
    }

    /**
     * the extensions of the others, each once
     *
     * @return array<array-key, ExtensionId> by id
     */
    public function extensionIds(): array
    {
        $extensionIds = [];

        foreach ($this->linked as $others) {
            foreach ($others as $other) {
                $extensionIds[$other->extensionId->value] = $other->extensionId;
            }
        }

        return $extensionIds;
    }
}
