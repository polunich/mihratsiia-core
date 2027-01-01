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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Registrations;

use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * the extensions whose migrations a site applies unasked,
 * as the last check of the site kept it
 *
 * @internal
 */
final readonly class AutomaticExtensions
{
    /**
     * an extension whose code runs on past the drop of the tables,
     * and would make them again and apply its migrations over
     * what they made: `extension`
     */
    public const string MIGRATES_AUTOMATICALLY = Area::NAMESPACE_NAME
        . '/extension migrates automatically';

    public function __construct(
        private Registrations $registrations,
    ) {}

    /**
     * why the tables of the core may not be dropped
     * before the code of the extensions is deleted
     *
     * @param list<ExtensionId> $extensionIds
     *
     * @return list<Refusal> in the order of the extension ids
     *
     * @throws DatabaseException
     */
    public function refusalsToDrop(array $extensionIds): array
    {
        $refusals = [];

        foreach ($this->registrations->automaticAmong($extensionIds) as $id) {
            $refusals[] = Refusal::ofExtension(
                $id,
                new Reason(
                    self::MIGRATES_AUTOMATICALLY,
                    ['extension' => $id->value],
                ),
            );
        }

        return $refusals;
    }
}
