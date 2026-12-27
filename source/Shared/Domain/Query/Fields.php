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

namespace Polunich\Mihratsiia\Core\Shared\Domain\Query;

use InvalidArgumentException;

/**
 * every field a query of one kind of record knows, each once by its name
 */
final readonly class Fields
{
    /**
     * @var array<string, Field>
     */
    private array $fields;

    /**
     * @throws InvalidArgumentException when two fields share a name
     */
    public function __construct(Field ...$fields)
    {
        $byName = [];

        foreach ($fields as $field) {
            if (isset($byName[$field->name])) {
                throw new InvalidArgumentException(
                    sprintf('the field %s is named twice', $field->name),
                );
            }

            $byName[$field->name] = $field;
        }

        $this->fields = $byName;
    }

    public function named(string $name): ?Field
    {
        return $this->fields[$name] ?? null;
    }

    /**
     * @return list<Field> in the order given
     */
    public function all(): array
    {
        return array_values($this->fields);
    }

    /**
     * the fields a query may sort on (`Field::isSortable()`)
     *
     * @return list<Field> in the order given
     */
    public function sortable(): array
    {
        return array_values(
            array_filter(
                $this->fields,
                static fn(Field $field): bool => $field->isSortable(),
            ),
        );
    }
}
