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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Extensions;

use LogicException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Throwable;

/**
 * the extensions and adapters registered in this process.
 * a process carries the code of one site (its theme,
 * its plugins, the network plugins, the must-use plugins),
 * so the registry holds what that code registers and no other. the code
 * is asked at the first read, so every registration made until then counts,
 * and a read fails where asking the code fails (`Discovery::discover()`)
 *
 * @api
 */
final class Registry
{
    /**
     * @var array<string, Extension>
     */
    private array $extensions = [];

    /**
     * @var list<Adapter>
     */
    private array $adapters = [];

    private bool $isDiscovered = false;

    public function __construct(
        private readonly Discovery $discovery,
    ) {}

    /**
     * registers an extension of migrations, a plugin or a theme
     * with its directories, under its id
     *
     * @throws InvalidExtensionException when an extension of the id
     *                                   is registered already
     */
    public function register(Extension $extension): void
    {
        if (isset($this->extensions[$extension->id->value])) {
            throw InvalidExtensionException::registeredTwice($extension->id);
        }

        $this->extensions[$extension->id->value] = $extension;
    }

    /**
     * an adapter for the files of every extension
     */
    public function registerAdapter(Adapter $adapter): void
    {
        $this->adapters[] = $adapter;
    }

    /**
     * @internal
     *
     * @return list<Adapter>
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws LogicException when it is read before the code could register
     */
    public function adapters(): array
    {
        $this->discover();

        return $this->adapters;
    }

    /**
     * every extension, in the order a migrate run takes them (`RunOrder`)
     *
     * @internal
     *
     * @return list<Extension>
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws LogicException when it is read before the code could register
     */
    public function extensions(): array
    {
        $this->discover();

        return RunOrder::of($this->extensions);
    }

    /**
     * @internal
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly,
     *                                   or no extension of the id is registered
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws LogicException when it is read before the code could register
     */
    public function extension(ExtensionId $id): Extension
    {
        $extension = $this->find($id);

        if (null === $extension) {
            throw InvalidExtensionException::unknown($id);
        }

        return $extension;
    }

    /**
     * the extension of the id, none where no extension of it is registered
     *
     * @internal
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws LogicException when it is read before the code could register
     */
    public function find(ExtensionId $id): ?Extension
    {
        $this->discover();

        return $this->extensions[$id->value] ?? null;
    }

    /**
     * marked before the code is asked, so code that reads the registry
     * while it registers reads what is registered so far.
     * code that fails leaves the registry as it found it, to be asked again
     * at the next read: kept, its half would look like every extension it has
     */
    private function discover(): void
    {
        if ($this->isDiscovered) {
            return;
        }

        $extensions         = $this->extensions;
        $adapters           = $this->adapters;
        $this->isDiscovered = true;

        try {
            $this->discovery->discover($this);
        } catch (Throwable $exception) {
            $this->extensions   = $extensions;
            $this->adapters     = $adapters;
            $this->isDiscovered = false;

            throw $exception;
        }
    }
}
