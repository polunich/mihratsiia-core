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

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure\Database;

use Closure;
use DateTimeImmutable;
use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Json\JsonColumn;
use ValueError;

/**
 * a row of `wpdb::get_results()`, whose columns are all strings or null,
 * read as the type each column holds
 */
final readonly class Row
{
    public function __construct(
        private object $fields,
    ) {}

    /**
     * a value of the core made of what a table holds:
     * a value it does not take, as a release newer than this code
     * may have written, fails the read as the tables do,
     * whether a constructor refuses it or a backed enum has no case of it
     *
     * @template T
     *
     * @param string $table the table, by its name without the prefix
     * @param Closure(): T $make
     *
     * @param-immediately-invoked-callable $make
     *
     * @return T
     *
     * @throws DatabaseException
     */
    public static function read(string $table, Closure $make): mixed
    {
        try {
            return $make();
        } catch (InvalidArgumentException|ValueError $exception) {
            throw new DatabaseException(
                sprintf(
                    'a row of the table %s holds a value the Mihratsiia core does not keep there: %s',
                    $table,
                    $exception->getMessage(),
                ),
                0,
                $exception,
            );
        }
    }

    public function text(string $column): string
    {
        return $this->nullableText($column) ?? '';
    }

    public function nullableText(string $column): ?string
    {
        $value = $this->fields->{$column} ?? null;

        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * the reason a column keeps as JSON (`JsonColumn`),
     * null where it keeps none
     *
     * @throws DatabaseException when the column holds no reason
     */
    public function nullableReason(string $column): ?Reason
    {
        return JsonColumn::decodedReason($column, $this->nullableText($column));
    }

    public function integer(string $column): int
    {
        return (int) $this->text($column);
    }

    public function nullableInteger(string $column): ?int
    {
        $value = $this->nullableText($column);

        return null === $value ? null : (int) $value;
    }

    /**
     * @throws DatabaseException when the column holds no moment
     */
    public function moment(string $column): DateTimeImmutable
    {
        return Moment::fromColumn($this->text($column));
    }

    /**
     * @throws DatabaseException when the column holds text that is no moment
     */
    public function nullableMoment(string $column): ?DateTimeImmutable
    {
        $value = $this->nullableText($column);

        return null === $value ? null : Moment::fromColumn($value);
    }
}
