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

namespace Polunich\Mihratsiia\Core\Site\Infrastructure;

use LogicException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Field;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Fields;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;

/**
 * the sources of the fields a query of sites knows: the platform's own,
 * and those the modules add. a query joins the table of a source once,
 * where its filter or its sort names a field of it
 */
final class FieldSources
{
    /**
     * @var array<string, FieldSource> by the key of the source,
     *                                 in the order registered
     */
    private array $sources = [];

    /**
     * @var array<string, string> the key of the source of each field,
     *                            by the field's name
     */
    private array $keys = [];

    /**
     * @throws LogicException when the key or a field is registered already
     */
    public function register(FieldSource $source): void
    {
        if (isset($this->sources[$source->key])) {
            throw new LogicException(
                sprintf(
                    'the source %s of fields of sites is registered already',
                    $source->key,
                ),
            );
        }

        foreach (array_keys($source->columns) as $name) {
            if (isset($this->keys[$name])) {
                throw new LogicException(
                    sprintf(
                        'the field %s of sites comes from %s already',
                        $name,
                        $this->keys[$name],
                    ),
                );
            }
        }

        $this->sources[$source->key] = $source;

        foreach (array_keys($source->columns) as $name) {
            $this->keys[$name] = $source->key;
        }
    }

    /**
     * fails where a field of the query language of sites has no source,
     * once every module registered
     *
     * @throws LogicException naming the fields without one
     */
    public function verify(Fields $fields): void
    {
        $missing = array_values(
            array_filter(
                array_map(
                    static fn(Field $field): string => $field->name,
                    $fields->all(),
                ),
                fn(string $name): bool => ! isset($this->keys[$name]),
            ),
        );

        if ([] !== $missing) {
            throw new LogicException(
                sprintf(
                    'no source of the fields of sites gives %s',
                    implode(', ', $missing),
                ),
            );
        }
    }

    /**
     * the expression of the field in a query of sites
     *
     * @return literal-string
     *
     * @throws LogicException when no source gives the field
     */
    public function column(Field $field): string
    {
        return $this->source($field)->columns[$field->name];
    }

    /**
     * the joins that bring the tables of the fields, each once,
     * in the order the sources were registered
     *
     * @param list<Field> $fields
     *
     * @return list<Fragment>
     *
     * @throws LogicException when no source gives a field
     * @throws DatabaseException
     */
    public function joins(array $fields): array
    {
        $keys = [];

        foreach ($fields as $field) {
            $keys[$this->source($field)->key] = true;
        }

        $joins = [];

        foreach ($this->sources as $key => $source) {
            $join = isset($keys[$key]) ? $source->join() : null;

            if (null !== $join) {
                $joins[] = $join;
            }
        }

        return $joins;
    }

    /**
     * @throws LogicException when no source gives the field
     */
    private function source(Field $field): FieldSource
    {
        $key = $this->keys[$field->name] ?? null;

        if (null === $key) {
            throw new LogicException(
                sprintf(
                    'no source of the fields of sites gives %s',
                    $field->name,
                ),
            );
        }

        return $this->sources[$key];
    }
}
