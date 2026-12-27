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

use LogicException;

/**
 * the section `## AVAILABLE FIELDS` of a command that prints rows of a kind
 * (`Tabular`): the doc comment of its `__invoke()` tells what a row
 * is in the paragraph of the section alone,
 * and the fields of the rows, those of the modules among them, are listed
 * after it where WP-CLI shows the help and where the reference reads it
 */
final class AvailableFields
{
    private const string SECTION = '## AVAILABLE FIELDS';

    private function __construct() {}

    /**
     * the doc comment with each field listed after the paragraph
     * of the section, one item a line, as WP-CLI shows a list
     *
     * @param array<string, string> $fields each field with what it tells
     *
     * @throws LogicException when the doc comment has no such section,
     *                        or its section holds more than a paragraph
     */
    public static function listed(string $docComment, array $fields): string
    {
        $lines   = explode("\n", $docComment);
        $heading = self::heading($lines);
        $index   = $heading + 1;

        while ('' === self::text($lines[$index] ?? '*/')) {
            ++$index;
        }

        $paragraphEnd = $index;

        while (self::isProse(self::text($lines[$paragraphEnd] ?? '*/'))) {
            ++$paragraphEnd;
        }

        $next = $paragraphEnd;

        while ('' === self::text($lines[$next] ?? '*/')) {
            ++$next;
        }

        if ($paragraphEnd === $index || ! self::isEnd($lines[$next] ?? '*/')) {
            throw new LogicException(
                sprintf(
                    'the section "%s" of the doc comment holds anything but the one paragraph that tells what a row is, and the fields are listed from the rows',
                    self::SECTION,
                ),
            );
        }

        $prefix = substr(
            $lines[$heading],
            0,
            (int) strpos($lines[$heading], self::SECTION),
        );
        $items = [rtrim($prefix)];

        foreach ($fields as $name => $description) {
            $items[] = sprintf('%s* %s: %s', $prefix, $name, $description);
        }

        array_splice($lines, $paragraphEnd, 0, $items);

        return implode("\n", $lines);
    }

    /**
     * the index of the line of the section
     *
     * @param list<string> $lines
     *
     * @throws LogicException
     */
    private static function heading(array $lines): int
    {
        foreach ($lines as $index => $line) {
            if (self::SECTION === self::text($line)) {
                return $index;
            }
        }

        throw new LogicException(
            sprintf('the doc comment has no section "%s"', self::SECTION),
        );
    }

    /**
     * the text of a line of a doc comment, without the star
     * that leads it and the space after the star
     */
    private static function text(string $line): string
    {
        return trim((string) preg_replace('/^\s*\*(?!\/)\s?/', '', $line));
    }

    /**
     * a line of the paragraph: text that is no item of a list,
     * no section, no tag and not the end of the doc comment
     */
    private static function isProse(string $text): bool
    {
        return '' !== $text
            && ! str_starts_with($text, '* ')
            && ! str_starts_with($text, '#')
            && ! str_starts_with($text, '@')
            && ! str_ends_with($text, '*/');
    }

    /**
     * a line that ends the section: the next section, a tag,
     * or the end of the doc comment
     */
    private static function isEnd(string $line): bool
    {
        $text = self::text($line);

        return str_starts_with($text, '## ')
            || str_starts_with($text, '@')
            || str_ends_with($text, '*/');
    }
}
