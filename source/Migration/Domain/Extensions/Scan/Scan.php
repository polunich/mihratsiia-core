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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan;

use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Registry;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Files;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\InvalidMigrationFileException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;

/**
 * @internal the registered extensions as they are on disk now:
 *           the available migrations of each that can be read, the refusal
 *           of each other, with the reason `AvailableMigrations::of()` gave,
 *           and every extension read, the refused among them
 */
final readonly class Scan
{
    /**
     * @param array<
     *     string,
     *     AvailableMigrations,
     * > $availableMigrations by extension id, in run order (`RunOrder`)
     * @param array<string, Refusal> $refusals by extension id, in run order;
     *                                         those `refusing()` adds after
     * @param array<string, Extension> $registered every extension read,
     *                                             by its id, in run order
     */
    private function __construct(
        public array $availableMigrations,
        public array $refusals,
        public array $registered,
    ) {}

    /**
     * @param list<ExtensionId>|null $extensions the extensions to read,
     *                                           null for every one; an id
     *                                           not registered is passed over
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     */
    public static function of(
        Registry $registry,
        Files $files,
        ?array $extensions,
    ): self {
        $registered = $registry->extensions();

        if (null === $extensions) {
            return self::ofExtensions($registered, $files);
        }

        return self::ofExtensions(
            array_values(
                array_filter(
                    $registered,
                    static fn(Extension $extension): bool
                        => array_any($extensions, $extension->id->equals(...)),
                ),
            ),
            $files,
        );
    }

    /**
     * @param list<Extension> $extensions the extensions to read,
     *                                    in run order (`RunOrder`)
     */
    public static function ofExtensions(array $extensions, Files $files): self
    {
        $availableMigrations = [];
        $refusals            = [];
        $registered          = [];

        foreach ($extensions as $extension) {
            $registered[$extension->id->value] = $extension;

            try {
                $availableMigrations[$extension->id->value]
                    = AvailableMigrations::of(
                        $extension,
                        $files,
                    );
            } catch (
                InvalidExtensionException
                |InvalidMigrationFileException $exception
            ) {
                $refusals[$extension->id->value] = new Refusal(
                    $extension->id->value,
                    $exception->reason,
                );
            }
        }

        return new self($availableMigrations, $refusals, $registered);
    }

    /**
     * the extensions that could be read, in run order
     *
     * @return list<Extension>
     */
    public function extensions(): array
    {
        return array_values(
            array_map(
                static fn(AvailableMigrations $migrations): Extension
                    => $migrations->extension,
                $this->availableMigrations,
            ),
        );
    }

    /**
     * the scan with more of its extensions refused: their migrations
     * no longer available, their refusals after the scan's own
     *
     * @param array<string, Refusal> $refusals by extension id
     */
    public function refusing(array $refusals): self
    {
        return new self(
            array_diff_key($this->availableMigrations, $refusals),
            [...$this->refusals, ...$refusals],
            $this->registered,
        );
    }
}
