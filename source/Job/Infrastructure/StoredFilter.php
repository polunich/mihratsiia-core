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

namespace Polunich\Mihratsiia\Core\Job\Infrastructure;

use DateTimeImmutable;
use InvalidArgumentException;
use Override;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\AllOf;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\AnyOf;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Comparison;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Condition;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Field;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\FieldKind;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Fields;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\FilterVisitor;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Not;
use UnexpectedValueException;

/**
 * the sites of a job as its row keeps them:
 * a condition as the name of its field, its comparison and operand, and `all`,
 * `any` and `not` over such forms. a row is read back against the fields
 * the core knows (`Fields`), so a condition on a field no module adds,
 * or by a comparison its field does not open, is refused as no form a job has.
 * a moment is kept as its seconds since the epoch, which only the core reads
 *
 * @phpstan-import-type Operand from Filter
 *
 * @implements FilterVisitor<array<string, mixed>>
 */
final readonly class StoredFilter implements FilterVisitor
{
    /**
     * @throws UnexpectedValueException when the value is no form a filter
     *                                  is kept in
     */
    public static function decode(mixed $value, Fields $fields): Filter
    {
        if (
            ! is_array($value)
            || (1 !== count($value) && 3 !== count($value))
        ) {
            throw new UnexpectedValueException(
                'a site filter is a condition, or all, any or not of filters',
            );
        }

        if (array_key_exists('field', $value)) {
            return self::decodeCondition($value, $fields);
        }

        $key   = (string) array_key_first($value);
        $parts = $value[$key];

        if ('not' === $key) {
            return Filter::not(self::decode($parts, $fields));
        }

        $filters = self::decodeJoined($key, $parts, $fields);
        $first   = array_shift($filters);

        return 'all' === $key
            ? Filter::allOf($first, ...$filters)
            : Filter::anyOf($first, ...$filters);
    }

    #[Override]
    public function condition(Condition $condition): array
    {
        $operand = is_array($condition->operand)
            ? array_map(self::value(...), $condition->operand)
            : self::value($condition->operand);

        return [
            'field'      => $condition->field->name,
            'comparison' => $condition->comparison->value,
            'operand'    => $operand,
        ];
    }

    #[Override]
    public function allOf(AllOf $filter): array
    {
        return [
            'all' => array_map(
                fn(Filter $part): array => $part->accept($this),
                $filter->filters,
            ),
        ];
    }

    #[Override]
    public function anyOf(AnyOf $filter): array
    {
        return [
            'any' => array_map(
                fn(Filter $part): array => $part->accept($this),
                $filter->filters,
            ),
        ];
    }

    #[Override]
    public function not(Not $filter): array
    {
        return ['not' => $filter->filter->accept($this)];
    }

    /**
     * the filters `all` or `any` joins, one at least
     *
     * @return non-empty-list<Filter>
     *
     * @throws UnexpectedValueException when the key is neither,
     *                                  or joins no list of filters
     */
    private static function decodeJoined(
        string $key,
        mixed $parts,
        Fields $fields,
    ): array {
        if (
            ('all' !== $key && 'any' !== $key)
            || ! is_array($parts)
            || ! array_is_list($parts)
            || [] === $parts
        ) {
            throw new UnexpectedValueException(
                sprintf('"%s" joins no site filter', $key),
            );
        }

        return array_map(
            static fn(mixed $part): Filter => self::decode($part, $fields),
            $parts,
        );
    }

    /**
     * @param array<mixed> $value
     *
     * @throws UnexpectedValueException
     */
    private static function decodeCondition(
        array $value,
        Fields $fields,
    ): Condition {
        $name       = is_string($value['field']) ? $value['field'] : '';
        $field      = $fields->named($name);
        $comparison = Comparison::tryFrom(
            is_string($value['comparison'] ?? null) ? $value['comparison'] : '',
        );
        $operand = $value['operand'] ?? null;

        if (null === $field) {
            throw new UnexpectedValueException(
                sprintf(
                    'a condition of a site filter names a field of the sites, "%s" given',
                    $name,
                ),
            );
        }

        if (null === $comparison) {
            throw new UnexpectedValueException(
                'a condition of a site filter names a field, a comparison and an operand',
            );
        }

        if (! $field->opens($comparison)) {
            throw new UnexpectedValueException(
                sprintf(
                    'a site filter makes no comparison "%s" on the field %s',
                    $comparison->value,
                    $field->name,
                ),
            );
        }

        try {
            return Filter::where(
                $field,
                $comparison,
                self::readOperand($field, $operand),
            );
        } catch (InvalidArgumentException $exception) {
            throw new UnexpectedValueException(
                $exception->getMessage(),
                previous: $exception,
            );
        }
    }

    /**
     * a kept operand as the field holds it: yes or no as it is,
     * a list value by value
     *
     * @return Operand
     *
     * @throws InvalidArgumentException when a value is no number, no text
     *                                  and no yes or no
     */
    private static function readOperand(
        Field $field,
        mixed $operand,
    ): bool|int|string|DateTimeImmutable|array {
        if (is_bool($operand)) {
            return $operand;
        }

        if (is_array($operand) && array_is_list($operand)) {
            return array_map(
                static fn(mixed $kept): int|string|bool|DateTimeImmutable
                    => self::read($field, $kept),
                $operand,
            );
        }

        return self::read($field, $operand);
    }

    /**
     * a kept value as the field holds it: a moment from its seconds
     *
     * @throws InvalidArgumentException when the value is no number, no text
     *                                  and no yes or no
     */
    private static function read(
        Field $field,
        mixed $kept,
    ): int|string|bool|DateTimeImmutable {
        if (FieldKind::Moment === $field->kind && is_int($kept)) {
            return DateTimeImmutable::createFromTimestamp($kept);
        }

        if (is_int($kept) || is_string($kept) || is_bool($kept)) {
            return $kept;
        }

        throw new InvalidArgumentException(
            'a site filter compares with a number, text or a yes or no',
        );
    }

    /**
     * a value as a row keeps it: a moment as its seconds
     */
    private static function value(
        int|string|bool|DateTimeImmutable $value,
    ): int|string|bool {
        return $value instanceof DateTimeImmutable
            ? $value->getTimestamp()
            : $value;
    }
}
