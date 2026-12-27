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

use InvalidArgumentException;

/**
 * @internal how a command prints its rows: the format, and the fields
 *           the operator narrows them to, as the lists of WP-CLI take
 *           `--format`, `--fields` and `--field`
 */
final readonly class Output
{
    /**
     * @param list<string>|null $fields the fields to print, every field
     *                                  of the rows where it is null
     * @param string|null $field the one field whose value alone each row
     *                           prints, null for whole rows
     */
    public function __construct(
        public string $format = 'table',
        public ?array $fields = null,
        public ?string $field = null,
    ) {}

    /**
     * the fields printed of those the rows have: the one `--field` names,
     * else those `--fields` names, else every one
     *
     * @param list<string> $available the fields of the rows, in their order
     *
     * @return list<string>
     *
     * @throws InvalidArgumentException when `--field` or `--fields` names
     *                                  a field the rows do not have
     */
    public function fieldsOf(array $available): array
    {
        if (null !== $this->field) {
            self::check('--field', $this->field, $available);

            return [$this->field];
        }

        foreach ($this->fields ?? [] as $name) {
            self::check('--fields', $name, $available);
        }

        return $this->fields ?? $available;
    }

    /**
     * @param list<string> $available
     *
     * @throws InvalidArgumentException
     */
    private static function check(
        string $option,
        string $name,
        array $available,
    ): void {
        if (! in_array($name, $available, true)) {
            throw new InvalidArgumentException(
                sprintf(
                    '%s names "%s", which the rows do not have; they have %s',
                    $option,
                    $name,
                    implode(', ', $available),
                ),
            );
        }
    }
}
