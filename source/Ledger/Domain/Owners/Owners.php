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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Owners;

use LogicException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Owner;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;

/**
 * the owner recorded for each extension id: the plugin, must-use plugin
 * or theme whose migrations the ledger's rows of the id hold,
 * one for the installation, as its networks share the code
 */
interface Owners
{
    /**
     * @param list<ExtensionId> $extensionIds
     *
     * @return array<string, Owner> by the value of the extension id;
     *                              an extension with none recorded has none
     *
     * @throws DatabaseException
     */
    public function load(array $extensionIds): array;

    /**
     * @return array<string, Owner> by the value of the extension id
     *
     * @throws DatabaseException
     */
    public function all(): array;

    /**
     * records the owner of an extension that has none, in one step:
     * of two processes that add an owner at once, one does
     *
     * @return bool false where the extension has an owner, which stays
     *
     * @throws DatabaseException
     */
    public function add(ExtensionId $extensionId, Owner $owner): bool;

    /**
     * hands the extension from the owner recorded to another
     *
     * @throws DatabaseException also when the owner recorded is not `$from`
     * @throws LogicException when `$to` is `$from`, before anything is read:
     *                        a database that counts the rows
     *                        an update changes finds none to change and could
     *                        not tell it from an owner recorded since
     */
    public function handOver(
        ExtensionId $extensionId,
        Owner $from,
        Owner $to,
    ): void;

    /**
     * @throws DatabaseException
     */
    public function remove(ExtensionId $extensionId): void;
}
