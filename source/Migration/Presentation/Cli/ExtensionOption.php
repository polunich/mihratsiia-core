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

namespace Polunich\Mihratsiia\Core\Migration\Presentation\Cli;

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;

/**
 * the extensions a command takes: `--extension`, their ids comma-separated
 */
final readonly class ExtensionOption
{
    public function __construct(
        private Console $console,
    ) {}

    /**
     * the ids the option names;
     * the command fails where one is no id an extension has
     *
     * @return list<ExtensionId>|null null for every extension,
     *                                where the option is not given
     */
    public function extensionIds(Options $options): ?array
    {
        $ids = $options->text('extension');

        if (null === $ids) {
            return null;
        }

        try {
            return ExtensionId::fromValues(
                array_values(
                    array_filter(
                        array_map(trim(...), explode(',', $ids)),
                        static fn(string $id): bool => '' !== $id,
                    ),
                ),
            );
        } catch (InvalidArgumentException $exception) {
            $this->console->fail($exception->getMessage());
        }
    }
}
