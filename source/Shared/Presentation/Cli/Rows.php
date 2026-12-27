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

namespace Polunich\Mihratsiia\Core\Shared\Presentation\Cli;

use LogicException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;

/**
 * the rows WP-CLI prints of a kind of item: the fields of its own,
 * then those each module adds (`Columns`), as a module adds a relationship
 * to the resource of another over the REST API. a field a module holds
 * nothing of for an item is null in its row
 *
 * a class of rows declares its fields in `FIELDS` and gives their values
 * in `valuesOf()`, whose closed array shape the reference reads
 * their types from
 *
 * @template T the item a row is of
 * @template K the key a module knows an item by
 */
abstract readonly class Rows
{
    /**
     * the fields of a row of its own, each with what it tells,
     * in the order they show
     *
     * @var array<string, string>
     */
    public const array FIELDS = [];

    /**
     * @var array<string, string>
     */
    private array $fields;

    /**
     * @param list<Columns<K>> $columns the fields each module adds,
     *                                  in the order they show
     *
     * @throws LogicException when a module adds a field a row has already
     */
    public function __construct(private array $columns)
    {
        $fields = static::FIELDS;

        foreach ($columns as $module) {
            foreach ($module::fields() as $name => $description) {
                if (array_key_exists($name, $fields)) {
                    throw new LogicException(
                        sprintf(
                            '%s adds the field "%s", which a row of %s has already',
                            $module::class,
                            $name,
                            static::class,
                        ),
                    );
                }

                $fields[$name] = $description;
            }
        }

        $this->fields = $fields;
    }

    /**
     * every field of a row, each with what it tells: those of its own,
     * then those of each module
     *
     * @return array<string, string>
     */
    final public function fields(): array
    {
        return $this->fields;
    }

    /**
     * @param list<T> $items
     *
     * @return list<array<string, int|string|null>> a row of each item,
     *                                              in their order; no item
     *                                              asks any module
     *
     * @throws DatabaseException
     */
    final public function of(array $items): array
    {
        if ([] === $items) {
            return [];
        }

        $keys  = array_map($this->key(...), $items);
        $added = [];

        foreach ($this->columns as $module) {
            $added[] = [
                array_fill_keys(array_keys($module::fields()), null),
                $module->of($keys),
            ];
        }

        $rows = [];

        foreach ($this->valuesOf($items) as $position => $row) {
            foreach ($added as [$empty, $values]) {
                $row = [...$row, ...$empty, ...($values[$position] ?? [])];
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * the values of the fields of its own for each item, in their order.
     * the items come at once, so what their rows read elsewhere,
     * as the address of a site, is read in one query for all of them
     *
     * @param non-empty-list<T> $items
     *
     * @return list<array<string, int|string|null>>
     *
     * @throws DatabaseException
     */
    abstract protected function valuesOf(array $items): array;

    /**
     * the key the modules know the item by
     *
     * @param T $item
     *
     * @return K
     */
    abstract protected function key(mixed $item): mixed;
}
