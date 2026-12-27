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

use DateTimeImmutable;
use InvalidArgumentException;
use Override;

/**
 * a field compared with its operand.
 * a condition holds any comparison the kind of the field gives a meaning to;
 * which of them a client may ask for is told by the field (`Field::opens()`)
 * and kept by what reads the filter of a client
 *
 * @phpstan-import-type Operand from Filter
 */
final readonly class Condition extends Filter
{
    /**
     * @var Operand
     */
    public int|string|bool|DateTimeImmutable|array $operand;

    /**
     * @param Operand $operand
     *                         as `Filter::where()` takes it
     *
     * @throws InvalidArgumentException when the operand does not fit
     *                                  the field and the comparison
     */
    public function __construct(
        public Field $field,
        public Comparison $comparison,
        int|string|bool|DateTimeImmutable|array $operand,
    ) {
        if (! self::fits($field, $comparison, $operand)) {
            throw new InvalidArgumentException(
                sprintf(
                    'a condition "%s %s" takes %s',
                    $field->name,
                    $comparison->value,
                    self::takes($field, $comparison),
                ),
            );
        }

        /** @var Operand $operand */
        $this->operand = $operand;
    }

    /**
     * the values the field is compared with: the one operand,
     * or the list of "in"; none for a test of null, whose operand
     * says which way the test goes
     *
     * @return list<int|string|bool|DateTimeImmutable>
     */
    public function values(): array
    {
        return match (true) {
            $this->comparison->takesBoolean() => [],
            is_array($this->operand)          => $this->operand,
            default                           => [$this->operand],
        };
    }

    #[Override]
    public function accept(FilterVisitor $visitor): mixed
    {
        return $visitor->condition($this);
    }

    private static function fits(
        Field $field,
        Comparison $comparison,
        mixed $operand,
    ): bool {
        return match (true) {
            $comparison->takesBoolean()        => is_bool($operand),
            FieldKind::Reason === $field->kind => false,
            $comparison->takesList()           => is_array($operand)
                && array_is_list($operand)
                && array_all($operand, $field->holds(...)),
            $comparison->searchesText() => FieldKind::Text === $field->kind
                && is_string($operand),
            default => $field->holds($operand),
        };
    }

    private static function value(Field $field): string
    {
        return match ($field->kind) {
            FieldKind::Moment  => 'a moment',
            FieldKind::Number  => 'a number',
            FieldKind::Text    => 'text',
            FieldKind::Choice  => 'one of ' . implode(', ', $field->choices),
            FieldKind::Boolean => 'yes or no',
            FieldKind::Reason  => 'a reason',
        };
    }

    /**
     * what a condition of the field and the comparison takes, in words
     */
    private static function takes(Field $field, Comparison $comparison): string
    {
        if ($comparison->takesBoolean()) {
            return 'yes or no';
        }

        if (FieldKind::Reason === $field->kind) {
            return 'nothing: a reason is tested only for null';
        }

        if ($comparison->takesList()) {
            return sprintf('a list, each value %s', self::value($field));
        }

        if ($comparison->searchesText()) {
            return 'text, on a field of text';
        }

        return self::value($field);
    }
}
