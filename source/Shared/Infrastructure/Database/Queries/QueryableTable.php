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

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Queries;

use Closure;
use LogicException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Field;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Order;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Row;

/**
 * a table a query reads: its filter, its sort and its window become those
 * of one prepared statement, so the database leaves a record out
 * and PHP reads the rows of the window alone. the id of the records
 * ends every sort
 */
final readonly class QueryableTable
{
    /**
     * @param Closure(Field): literal-string $column the expression of a field
     *                                               in the statement
     * @param Field $id the field no two records are equal by
     */
    public function __construct(
        private Connection $connection,
        private Closure $column,
        private Field $id,
    ) {}

    /**
     * a table whose fields are columns of its own
     *
     * @param array<string, literal-string> $columns the column of each field,
     *                                               by the field's name
     */
    public static function ofColumns(
        Connection $connection,
        array $columns,
        Field $id,
    ): self {
        return new self(
            $connection,
            static fn(Field $field): string
                => self::columnOf($columns, $field),
            $id,
        );
    }

    /**
     * @param array<string, literal-string> $columns
     *
     * @return literal-string
     *
     * @throws LogicException when no column holds the field
     */
    private static function columnOf(array $columns, Field $field): string
    {
        $column = $columns[$field->name] ?? null;

        if (null === $column) {
            throw new LogicException(
                sprintf('no column holds the field %s', $field->name),
            );
        }

        return $column;
    }

    /**
     * @param literal-string $columns what the statement selects
     * @param Fragment $source what it selects from: the table, with the joins
     *                         that bring the columns of the fields
     * @param Fragment|null $scope what every record read meets
     *                             beside the filter
     *
     * @return Page<Row> the rows of the window, and how many the filter keeps
     *                   where they were asked to be counted
     *
     * @throws DatabaseException
     */
    public function page(
        string $columns,
        Fragment $source,
        Query $query,
        ?Fragment $scope = null,
    ): Page {
        $from = Fragment::joined(
            ' ',
            'FROM',
            $source,
            'WHERE',
            $this->condition($query->filter, $scope),
        );

        return $this->connection->page(
            Fragment::joined(
                ' ',
                'SELECT ' . $columns,
                $from,
                'ORDER BY ' . $this->order($query),
            ),
            $query->window,
            $query->isTotalCountRequested
                ? Fragment::joined(' ', 'SELECT COUNT(*)', $from)
                : null,
        );
    }

    /**
     * the condition a record the filter keeps meets, which every record meets
     * where there is no filter
     */
    public function condition(
        ?Filter $filter,
        ?Fragment $scope = null,
    ): Fragment {
        $conditions = array_values(array_filter([
            $scope,
            $filter?->accept(
                new SqlFilterConverter($this->connection, $this->column),
            ),
        ]));

        return [] === $conditions
            ? new Fragment('1 = 1')
            : Fragment::joined(' AND ', ...$conditions);
    }

    /**
     * @return literal-string
     */
    private function order(Query $query): string
    {
        return implode(
            ', ',
            array_map(
                $this->orderTerm(...),
                $query->orderEndingWith($this->id),
            ),
        );
    }

    /**
     * @return literal-string
     */
    private function orderTerm(Order $part): string
    {
        return ($this->column)($part->field) . ' '
            . Connection::orderKeyword($part->direction);
    }
}
