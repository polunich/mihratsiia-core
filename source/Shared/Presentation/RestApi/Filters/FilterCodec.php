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

use DateTimeImmutable;
use InvalidArgumentException;
use Override;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Comparison;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Field;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\FieldKind;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Fields;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\Codec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\DateTimeCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\DecodeException;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\Pointer;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\Schema\JsonType;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\Schema\Schema;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\ViolationCode;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\VisibilityFilter;
use stdClass;

/**
 * @internal a filter written as the filter of a list of the REST API is:
 *           an object of fields, each an object of operators and their values,
 *           the fields joined by all,
 *           and `@and`, `@or` and `@not` over such objects,
 *           as `{"url": {"@containsi": "shop"}}` or `{"id": {"@in": [2, 3]}}`;
 *           a field of a record the listed one points
 *           at is written in the object of the relationship it is named
 *           by, as `{"<relationship>": {"<field>": {"@gt": 0}}}`.
 *           a client names the fields the list has (`Fields`),
 *           each with the comparisons it opens (`Field::opens()`),
 *           and no other; a moment is written as the REST API writes one.
 *           null is a value of a field that opens a test of null:
 *           `@eq` keeps the records with none,
 *           and `@in` does where its list holds one.
 *           an operand is a member of an object, so a moment is read
 *           for the phases of the filter it is given, nested
 *
 * @implements Codec<Filter>
 */
final readonly class FilterCodec implements Codec
{
    /**
     * the comparison each operator of the library names
     */
    private const array COMPARISONS = [
        '@eq'        => Comparison::Equal,
        '@lt'        => Comparison::Less,
        '@gt'        => Comparison::Greater,
        '@in'        => Comparison::In,
        '@null'      => Comparison::IsNull,
        '@containsi' => Comparison::ContainsIgnoringCase,
    ];

    /**
     * @param string $recordsName what the list holds, in the plural
     */
    public function __construct(
        private Fields $fields,
        private string $recordsName,
    ) {}

    public static function comparison(string $operator): ?Comparison
    {
        return self::COMPARISONS[$operator] ?? null;
    }

    public static function operator(Comparison $comparison): string
    {
        return (string) array_search($comparison, self::COMPARISONS, true);
    }

    /**
     * the operators of the comparisons the field opens, in its order
     *
     * @return list<string>
     */
    public static function operators(Field $field): array
    {
        return array_map(self::operator(...), $field->comparisons);
    }

    #[Override]
    public function decode(
        mixed $input,
        Pointer $pointer,
        ?VisibilityFilter $visibilityFilter = null,
    ): Filter {
        return $this->filter(
            '',
            $input,
            $pointer,
            $visibilityFilter?->nested(),
        );
    }

    #[Override]
    public function encode(mixed $value): mixed
    {
        if (! $value instanceof Filter) {
            throw new InvalidArgumentException(
                sprintf('a filter is encoded from a %s', Filter::class),
            );
        }

        return $value->accept(new FilterEncoder());
    }

    #[Override]
    public function schema(?VisibilityFilter $visibilityFilter = null): Schema
    {
        return new Schema(
            type: JsonType::Object,
            description: sprintf(
                'the %1$s, as the filter of the %1$s list writes them:'
                    . ' fields with their operators, %2$s;'
                    . ' a field named by a path is written in the objects of'
                    . ' its steps; `@and` and `@or` over a list of such'
                    . ' objects, `@not` over one',
                $this->recordsName,
                $this->fieldListing(),
            ),
        );
    }

    /**
     * each field a filter may name with the operators it opens,
     * as `id @eq @in; url @containsi`
     */
    public function fieldListing(): string
    {
        $filterable = array_filter(
            $this->fields->all(),
            static fn(Field $field): bool => [] !== $field->comparisons,
        );

        return implode('; ', array_map(
            static fn(Field $field): string
                => $field->name . ' ' . implode(' ', self::operators($field)),
            array_values($filterable),
        ));
    }

    /**
     * the filter an object writes, its fields named below the path given
     *
     * @param string $path the steps of the object, each followed by a dot,
     *                     none at the top
     * @param ?VisibilityFilter $operands the phases an operand is read for
     *
     * @throws DecodeException when the value is no object with a member,
     *                         or a member is no filter
     */
    private function filter(
        string $path,
        mixed $value,
        Pointer $pointer,
        ?VisibilityFilter $operands,
    ): Filter {
        $members = self::members($value, $pointer);
        $parts   = [];

        foreach ($members as $key => $member) {
            $at = $pointer->descend((string) $key);

            $parts[] = match ((string) $key) {
                '@and',
                '@or' => $this->joined(
                    $path,
                    (string) $key,
                    $member,
                    $at,
                    $operands,
                ),
                '@not' => Filter::not(
                    $this->filter($path, $member, $at, $operands),
                ),
                default => $this->named(
                    $path,
                    (string) $key,
                    $member,
                    $at,
                    $operands,
                ),
            };
        }

        return 1 === count($parts) ? $parts[0] : Filter::allOf(...$parts);
    }

    /**
     * @throws DecodeException when the value is no list with an item,
     *                         or an item is no filter
     */
    private function joined(
        string $path,
        string $key,
        mixed $value,
        Pointer $pointer,
        ?VisibilityFilter $operands,
    ): Filter {
        if (! is_array($value) || [] === $value || ! array_is_list($value)) {
            throw self::invalidType($pointer, JsonType::Array);
        }

        $parts = [];

        foreach ($value as $index => $item) {
            $parts[] = $this->filter(
                $path,
                $item,
                $pointer->descend((string) $index),
                $operands,
            );
        }

        return '@and' === $key
            ? Filter::allOf(...$parts)
            : Filter::anyOf(...$parts);
    }

    /**
     * the conditions on a field, or the filter of the object of a step towards
     * fields below it
     *
     * @throws DecodeException when the name is neither a field
     *                         nor a step towards one
     */
    private function named(
        string $path,
        string $key,
        mixed $value,
        Pointer $pointer,
        ?VisibilityFilter $operands,
    ): Filter {
        $name  = $path . $key;
        $field = $this->fields->named($name);

        if (null !== $field) {
            return $this->conditions($field, $value, $pointer, $operands);
        }

        $below = array_filter(
            $this->fields->all(),
            static fn(Field $field): bool
                => str_starts_with($field->name, $name . '.'),
        );

        if ([] === $below) {
            throw new DecodeException(
                [ViolationCode::UnexpectedMember->at($pointer, $key)],
            );
        }

        return $this->filter($name . '.', $value, $pointer, $operands);
    }

    /**
     * @throws DecodeException when an operator is not opened on the field,
     *                         the value is no object with a member,
     *                         or an operand is not of the type
     *                         its comparison takes
     */
    private function conditions(
        Field $field,
        mixed $value,
        Pointer $pointer,
        ?VisibilityFilter $operands,
    ): Filter {
        $parts = [];

        foreach (self::members($value, $pointer) as $operator => $operand) {
            $at         = $pointer->descend((string) $operator);
            $comparison = self::comparison((string) $operator);

            if (null === $comparison || ! $field->opens($comparison)) {
                throw new DecodeException([
                    ViolationCode::UnexpectedMember->at(
                        $at,
                        (string) $operator,
                    ),
                ]);
            }

            $parts[] = self::condition(
                $field,
                $comparison,
                $operand,
                $at,
                $operands,
            );
        }

        return 1 === count($parts) ? $parts[0] : Filter::allOf(...$parts);
    }

    /**
     * the members of a JSON object, which the library decodes as `stdClass`
     *
     * @return non-empty-array<string, mixed>
     *
     * @throws DecodeException when the value is no object with a member
     */
    private static function members(mixed $value, Pointer $pointer): array
    {
        $members = null;

        if ($value instanceof stdClass) {
            $members = get_object_vars($value);
        } elseif (is_array($value) && ! array_is_list($value)) {
            $members = $value;
        }

        if (null === $members || [] === $members) {
            throw self::invalidType($pointer, JsonType::Object);
        }

        /**
         * the keys of a JSON object are text
         *
         * @var non-empty-array<string, mixed> $members
         */
        return $members;
    }

    /**
     * the condition an operator and its operand write, the operand read
     * as the JSON type the comparison takes: a boolean for a test of null,
     * an array of the field's values for "in", else one value of the field
     *
     * @throws DecodeException at the operand, or at the item of a list,
     *                         that is no value of the field
     */
    private static function condition(
        Field $field,
        Comparison $comparison,
        mixed $operand,
        Pointer $pointer,
        ?VisibilityFilter $operands,
    ): Filter {
        if ($comparison->takesBoolean()) {
            if (! is_bool($operand)) {
                throw self::invalidType($pointer, JsonType::Boolean);
            }

            return Filter::where($field, $comparison, $operand);
        }

        if ($comparison->takesList()) {
            if (! is_array($operand) || ! array_is_list($operand)) {
                throw self::invalidType($pointer, JsonType::Array);
            }

            $values = [];

            foreach ($operand as $index => $item) {
                $at = $pointer->descend((string) $index);

                $values[] = self::isNone($field, $item)
                    ? null
                    : self::value($field, $item, $at, $operands);
            }

            return Filter::oneOf($field, $values);
        }

        if (
            Comparison::Equal === $comparison
            && self::isNone($field, $operand)
        ) {
            return Filter::where($field, Comparison::IsNull, true);
        }

        return Filter::where(
            $field,
            $comparison,
            self::value($field, $operand, $pointer, $operands),
        );
    }

    /**
     * whether the operand is the null of a field that may hold none
     */
    private static function isNone(Field $field, mixed $operand): bool
    {
        return null === $operand && $field->opens(Comparison::IsNull);
    }

    /**
     * a value of the field by its kind: a number, text, one of its choices,
     * a boolean, or a moment as the REST API writes one,
     * read by the library's codec of a moment
     *
     * @throws DecodeException when the value is of another JSON type,
     *                         a moment written otherwise,
     *                         or none of the choices
     */
    private static function value(
        Field $field,
        mixed $value,
        Pointer $pointer,
        ?VisibilityFilter $operands,
    ): int|string|bool|DateTimeImmutable {
        if (FieldKind::Moment === $field->kind) {
            return new DateTimeCodec()->decode($value, $pointer, $operands);
        }

        if (FieldKind::Number === $field->kind) {
            if (! is_int($value)) {
                throw self::invalidType($pointer, JsonType::Integer);
            }

            return $value;
        }

        if (FieldKind::Boolean === $field->kind) {
            if (! is_bool($value)) {
                throw self::invalidType($pointer, JsonType::Boolean);
            }

            return $value;
        }

        if (! is_string($value)) {
            throw self::invalidType($pointer, JsonType::String);
        }

        if (! $field->holds($value)) {
            throw new DecodeException([
                ViolationCode::ValueNotAllowed->at(
                    $pointer,
                    implode(', ', $field->choices),
                ),
            ]);
        }

        return $value;
    }

    private static function invalidType(
        Pointer $pointer,
        JsonType $expected,
    ): DecodeException {
        return new DecodeException(
            [ViolationCode::InvalidType->at($pointer, $expected->value)],
        );
    }
}
