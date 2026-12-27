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

use BackedEnum;
use Closure;
use DateTimeImmutable;
use LogicException;
use Override;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Comparison;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Field;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\FieldKind;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Fields;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Query\Filter\AllOf;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Query\Filter\AnyOf;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Query\Filter\Condition;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Query\Filter\Not;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Query\Filter\RelationshipCondition;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Query\Filter\Visitor;

/**
 * @internal the filter of a request as a filter of the core (`Filter`):
 *           the library's tree, node by node,
 *           the conditions of a cursor among them.
 *           a field and an operator come from the fields the records have
 *           (`Fields`) and `Comparison`, never from the text of the request,
 *           and the library opens to a client no other than the type declares;
 *           a condition through a relationship is one on the field
 *           named by the path to it.
 *           a null is a value of a nullable field: `@eq` keeps the records
 *           with none, and `@in` does where its list holds one
 *
 * @implements Visitor<Filter>
 */
final readonly class RequestFilterConverter implements Visitor
{
    /**
     * `$idOf` reads the id of a resource as the field `id` of the record
     * holds it; without it, that is the number its digits write
     *
     * @param (Closure(string): (int|string))|null $idOf
     * @param string $path the relationships the conditions are read through,
     *                     each followed by a dot, none at the top
     */
    public function __construct(
        private Fields $fields,
        private ?Closure $idOf = null,
        private string $path = '',
    ) {}

    /**
     * @throws LogicException when the library passes a field or an operator
     *                        the records do not have
     */
    #[Override]
    public function condition(Condition $node): Filter
    {
        $field      = $this->field($node);
        $comparison = FilterCodec::comparison($node->operator);

        if (null === $comparison) {
            throw new LogicException(
                sprintf(
                    'the operator %s is not opened on %s',
                    $node->operator,
                    $field->name,
                ),
            );
        }

        if ($comparison->takesBoolean()) {
            return Filter::where($field, $comparison, true === $node->value);
        }

        if ($comparison->takesList()) {
            return Filter::oneOf($field, array_map(
                fn(mixed $value): int|string|bool|DateTimeImmutable|null
                    => $this->value($field, $value),
                is_array($node->value)
                    ? array_values($node->value)
                    : [$node->value],
            ));
        }

        $operand = $this->value($field, $node->value);

        if (null !== $operand) {
            return Filter::where($field, $comparison, $operand);
        }

        // nothing comes before no value or after it, so no record is kept
        return Comparison::Equal === $comparison
            ? Filter::where($field, Comparison::IsNull, true)
            : Filter::oneOf($field, []);
    }

    #[Override]
    public function allOf(AllOf $node): Filter
    {
        return Filter::allOf(
            ...array_map(
                fn($child): Filter => $child->accept($this),
                $node->nodes,
            ),
        );
    }

    #[Override]
    public function anyOf(AnyOf $node): Filter
    {
        return Filter::anyOf(
            ...array_map(
                fn($child): Filter => $child->accept($this),
                $node->nodes,
            ),
        );
    }

    #[Override]
    public function not(Not $node): Filter
    {
        return Filter::not($node->node->accept($this));
    }

    /**
     * the conditions through a relationship a module contributes,
     * on the fields it names below it: a site the relationship points
     * at nothing for has a null in each, as SQL's left join gives
     */
    #[Override]
    public function relationshipCondition(RelationshipCondition $node): Filter
    {
        return $node->condition->accept(
            new self(
                $this->fields,
                $this->idOf,
                $this->path . $node->relationship . '.',
            ),
        );
    }

    /**
     * @throws LogicException when the records have no field of the name
     */
    private function field(Condition $node): Field
    {
        $name  = $this->path . $node->field->toString();
        $field = $this->fields->named($name);

        if (null === $field) {
            throw new LogicException(
                sprintf('the field %s is not opened', $name),
            );
        }

        return $field;
    }

    /**
     * a decoded operand as the field holds it, null where it is none
     *
     * @throws LogicException when the value is not of the field's kind
     */
    private function value(
        Field $field,
        mixed $value,
    ): int|string|bool|DateTimeImmutable|null {
        $isNumber = FieldKind::Number === $field->kind;

        $read = match (true) {
            $value instanceof BackedEnum => $value->value,
            ! is_string($value)          => $value,
            'id' === $field->name        => $this->id($value),
            $isNumber                    => (int) $value,
            default                      => $value,
        };

        if (
            null === $read
            || is_int($read)
            || is_string($read)
            || is_bool($read)
            || $read instanceof DateTimeImmutable
        ) {
            return $read;
        }

        throw new LogicException(
            sprintf(
                '%s compares with a number, text, a moment or a yes or no, %s given',
                $field->name,
                get_debug_type($read),
            ),
        );
    }

    private function id(string $value): int|string
    {
        return null === $this->idOf ? (int) $value : ($this->idOf)($value);
    }
}
