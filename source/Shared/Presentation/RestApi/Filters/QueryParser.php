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

namespace Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters;

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Direction;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Field;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Fields;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Order;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\DecodeException;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\Lifecycle;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\Pointer;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\Violation;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\VisibilityFilter;

/**
 * @internal the filter and the order of a query as WP-CLI and the code API
 *           read them, in the forms a list of the REST API takes: the filter
 *           decoded from JSON (`FilterCodec`), and a field to sort on,
 *           descending where it starts with `-`. a refusal names the filter
 *           and the sort as the interface that reads them names them
 */
final readonly class QueryParser
{
    /**
     * @param string $recordsName what the list holds, in the plural
     * @param string $filterName what the interface calls the filter,
     *                           as `--filter`
     * @param string $sortName what the interface calls the sort, as `--sort`
     */
    public function __construct(
        private Fields $fields,
        private string $recordsName,
        private string $filterName,
        private string $sortName,
    ) {}

    /**
     * the parser of a query code hands a method in its arguments
     *
     * @param string $recordsName what the list holds, in the plural
     */
    public static function forArguments(
        Fields $fields,
        string $recordsName,
    ): self {
        return new self($fields, $recordsName, 'the filter', 'the sort');
    }

    /**
     * @param mixed $value the filter decoded from JSON, objects as arrays
     *                     or as objects
     *
     * @throws InvalidArgumentException when it names a field or an operator
     *                                  the list does not open,
     *                                  with the fields and their operators
     */
    public function filter(mixed $value): Filter
    {
        $codec = new FilterCodec($this->fields, $this->recordsName);

        try {
            return $codec->decode(
                $value,
                Pointer::root(),
                VisibilityFilter::anyOf(Lifecycle::Query),
            );
        } catch (DecodeException $exception) {
            throw new InvalidArgumentException(
                sprintf(
                    '%s is no filter of the %s: %s; the fields and their operators are %s',
                    $this->filterName,
                    $this->recordsName,
                    implode(', ', array_map(
                        self::locatedCode(...),
                        $exception->violations(),
                    )),
                    $codec->fieldListing(),
                ),
                0,
                $exception,
            );
        }
    }

    /**
     * @param list<string> $terms the fields to sort on, the first first
     *
     * @return list<Order>
     *
     * @throws InvalidArgumentException when a term names a field the list
     *                                  is not sorted on,
     *                                  with the fields it is sorted on
     */
    public function orders(array $terms): array
    {
        return array_map($this->order(...), $terms);
    }

    /**
     * the code of a violation with the place it is at
     */
    private static function locatedCode(Violation $violation): string
    {
        return $violation->code . ' at ' . $violation->pointer->toString();
    }

    /**
     * @param string $term a field, descending where it starts with `-`
     *
     * @throws InvalidArgumentException when it names a field the list
     *                                  is not sorted on,
     *                                  with the fields it is sorted on
     */
    private function order(string $term): Order
    {
        $isDescending = str_starts_with($term, '-');
        $name         = $isDescending ? substr($term, 1) : $term;
        $field        = $this->fields->named($name);

        if (null === $field || ! $field->isSortable()) {
            throw new InvalidArgumentException(
                sprintf(
                    '%s names "%s", which the %s are not sorted on; they are sorted on %s',
                    $this->sortName,
                    $name,
                    $this->recordsName,
                    implode(', ', array_map(
                        static fn(Field $sortable): string => $sortable->name,
                        $this->fields->sortable(),
                    )),
                ),
            );
        }

        return new Order(
            $field,
            $isDescending ? Direction::Descending : Direction::Ascending,
        );
    }
}
