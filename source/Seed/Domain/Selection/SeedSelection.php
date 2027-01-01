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

namespace Polunich\Mihratsiia\Core\Seed\Domain\Selection;

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Seed\Domain\Identity\SeedName;

/**
 * which seeds a job runs: those of every extension, those of the extensions
 * named, or one seed of one extension
 *
 * @internal
 */
final readonly class SeedSelection
{
    /**
     * @param list<ExtensionId>|null $extensions null for every extension
     *                                           a process of each site loads
     * @param SeedName|null $seedName null for every seed of them
     *
     * @throws InvalidArgumentException when a seed is named without
     *                                  the one extension it is of:
     *                                  two extensions may each have
     *                                  a seed of the name
     */
    public function __construct(
        public ?array $extensions = null,
        public ?SeedName $seedName = null,
    ) {
        if (null !== $seedName && 1 !== count($extensions ?? [])) {
            throw new InvalidArgumentException(
                sprintf(
                    'the seed "%s" is named with the one extension it is of; %s given',
                    $seedName->value,
                    null === $extensions
                        ? 'none'
                        : sprintf('%d', count($extensions)),
                ),
            );
        }
    }

    public function includes(ExtensionId $id): bool
    {
        return null === $this->extensions
            || array_any($this->extensions, $id->equals(...));
    }

    /**
     * whether the extensions are named, not every one taken
     */
    public function namesExtensions(): bool
    {
        return null !== $this->extensions;
    }
}
