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
use JsonException;
use LogicException;
use Override;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Json\Json;
use WP_CLI;
use WP_CLI\Formatter;

final readonly class WpCliConsole implements Console
{
    #[Override]
    public function log(string $message): void
    {
        WP_CLI::log($message);
    }

    #[Override]
    public function success(string $message): void
    {
        WP_CLI::success($message);
    }

    #[Override]
    public function warning(string $message): void
    {
        WP_CLI::warning($message);
    }

    #[Override]
    public function fail(string $message): never
    {
        WP_CLI::error($message);
    }

    #[Override]
    public function items(Output $output, array $rows, array $fields): void
    {
        try {
            $shown = $output->fieldsOf($fields);
        } catch (InvalidArgumentException $exception) {
            $this->fail($exception->getMessage());
        }

        $arguments = ['format' => $output->format, 'fields' => $shown];

        if (null !== $output->field) {
            $arguments['field'] = $output->field;
        }

        new Formatter($arguments)->display_items(
            array_map(self::row(...), $rows),
        );
    }

    #[Override]
    public function confirm(string $question, bool $isConfirmed): void
    {
        WP_CLI::confirm($question, $isConfirmed ? ['yes' => true] : []);
    }

    /**
     * the row with its text in UTF-8. a cell may name a path of the file
     * system, in whatever bytes its directories are named, and the JSON
     * of WP-CLI prints a cell with a byte of no character as null;
     * such a byte becomes U+FFFD, as in every other output of the core
     *
     * @param array<string, scalar|null> $row
     *
     * @return array<string, scalar|null>
     */
    private static function row(array $row): array
    {
        return array_map(self::cell(...), $row);
    }

    private static function cell(
        bool|float|int|string|null $value,
    ): bool|float|int|string|null {
        if (! is_string($value)) {
            return $value;
        }

        $json = Json::encode($value, JSON_INVALID_UTF8_SUBSTITUTE);

        try {
            /**
             * the JSON of a string decodes to a string
             *
             * @var string $text
             */
            $text = Json::decode($json);
        } catch (JsonException $exception) {
            throw new LogicException(
                sprintf('JSON refuses %s, which it encoded itself', $json),
                0,
                $exception,
            );
        }

        return $text;
    }
}
