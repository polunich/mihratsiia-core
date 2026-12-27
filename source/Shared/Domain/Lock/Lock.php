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

namespace Polunich\Mihratsiia\Core\Shared\Domain\Lock;

use LogicException;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\NetworkId;

/**
 * a lock across every process of the installation, held by one at a time.
 * each network has one, which every owner takes for what that network keeps:
 * the work it guards excludes the work of every other owner on the network.
 * the lock that is of no network guards what the networks share
 * (`InstallationLock`), and each purpose of each owner is a lock of its own,
 * one for the whole installation, whichever lock gives it
 */
interface Lock
{
    /**
     * the longest purpose every implementation takes in the longest namespace
     * (`QualifiedName::NAMESPACE_MAXIMUM_LENGTH`)
     */
    public const int MAXIMUM_PURPOSE_LENGTH = 23;

    /**
     * the lock of a purpose of one owner, in the owner's namespace,
     * so two owners may each have a purpose of one spelling
     *
     * @param string $namespace the owner's (`QualifiedName::isNamespace()`)
     * @param string $purpose a-z, 0-9 and `_`,
     *                        1 to `MAXIMUM_PURPOSE_LENGTH` characters
     *
     * @throws LogicException when the namespace or the purpose breaks its rule
     */
    public function forPurpose(string $namespace, string $purpose): self;

    /**
     * the lock of a network of the installation, held while a process
     * of that network writes what the network keeps
     */
    public function forNetwork(NetworkId $networkId): self;

    /**
     * the connection id of the process that holds the lock,
     * null while it is free
     *
     * @throws LockUnavailableException when the lock cannot be asked about
     */
    public function holder(): ?int;

    /**
     * the connection id of the process that holds the lock of each purpose
     * of one owner, as `forPurpose()` gives it, null for each lock
     * that is free; the server is asked about all of them at once
     *
     * @param string $namespace the owner's (`QualifiedName::isNamespace()`)
     * @param list<string> $purposes each as `forPurpose()` takes it
     *
     * @return array<string, int|null> by the purpose
     *
     * @throws LogicException when the namespace or a purpose breaks its rule
     * @throws LockUnavailableException when the locks cannot be asked about
     */
    public function holdersOf(string $namespace, array $purposes): array;

    /**
     * takes the lock for the work handed to it (`HeldLock::run()`).
     * a process that holds it takes it again at once,
     * and lets it go as the outermost of its work ends
     *
     * @param int $waitSeconds how long to wait for another holder
     *
     * @throws LockHeldException when another process holds the lock
     *                           past the wait
     * @throws LockUnavailableException when the lock cannot be taken at all
     */
    public function take(int $waitSeconds = 0): HeldLock;
}
