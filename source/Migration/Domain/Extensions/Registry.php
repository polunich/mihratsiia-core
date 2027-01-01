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

    /**
     * @var array<string, Extension> those that switched automatic migration on
     *                               and whose operator was not asked yet
     */
    private array $unasked = [];

    private bool $isDiscovered = false;

    public function __construct(
        private readonly Discovery $discovery,
        private readonly AutomaticMigrationPolicy $automaticMigrationPolicy,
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

        if ($extension->declarations->isAutomatic) {
            $this->unasked[$extension->id->value] = $extension;
        }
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
        $this->settle();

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
            throw InvalidExtensionException::notRegistered($id);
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
        $this->settle();

        return $this->extensions[$id->value] ?? null;
    }

    /**
     * discovers the extensions, then has the operator decide over each
     * that switched automatic migration on, once for each
     *
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     * @throws LogicException
     */
    private function settle(): void
    {
        $this->discover();

        while ([] !== $this->unasked) {
            $this->ask($this->unasked[array_key_first($this->unasked)]);
        }
    }

    /**
     * marked before the operator is asked, so code that reads the registry
     * as it answers does not have the same question asked again:
     * it reads the extension as one that waits for an operator.
     * a question that failed is asked again at the next read
     *
     * @throws ListenerFailedException
     */
    private function ask(Extension $extension): void
    {
        $id = $extension->id->value;

        unset($this->unasked[$id]);
        $this->extensions[$id] = $extension->withoutAutomaticMigration();

        try {
            $isAllowed = $this->automaticMigrationPolicy->allows($extension->id);
        } catch (ListenerFailedException $exception) {
            $this->unasked[$id] = $extension;

            throw $exception;
        }

        if ($isAllowed) {
            $this->extensions[$id] = $extension;
        }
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
        $unasked            = $this->unasked;
        $this->isDiscovered = true;

        try {
            $this->discovery->discover($this);
        } catch (Throwable $exception) {
            $this->extensions   = $extensions;
            $this->adapters     = $adapters;
            $this->unasked      = $unasked;
            $this->isDiscovered = false;

            throw $exception;
        }
    }
}
