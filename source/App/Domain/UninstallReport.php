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

namespace Polunich\Mihratsiia\Core\App\Domain;

use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;

/**
 * what an uninstall of the core did: dropped every table of the core,
 * with what the ledger keeps of each extension, or dropped nothing,
 * as the site does not allow it, or as a plugin, must-use plugin or theme
 * whose migrations the ledger keeps is installed and does not leave
 *
 * @api
 */
final readonly class UninstallReport
{
    /**
     * @param list<Refusal> $refusals
     * @param list<string> $goneExtensionIds
     *
     * @internal
     */
    public function __construct(
        private bool $isAllowed,
        private array $refusals,
        private array $goneExtensionIds,
    ) {}

    /**
     * the report of an uninstall the site does not allow,
     * which read nothing and dropped nothing
     *
     * @internal
     */
    public static function notAllowed(): self
    {
        return new self(
            isAllowed: false,
            refusals: [],
            goneExtensionIds: [],
        );
    }

    /**
     * whether the site allows the uninstall: one that code asks for needs
     * `wp-config.php` to define `MIHRATSIIA_ALLOW_UNINSTALL` as `true`,
     * exactly; one the operator commands is allowed of itself
     */
    public function isAllowed(): bool
    {
        return $this->isAllowed;
    }

    /**
     * why the tables were kept: each plugin, must-use plugin or theme
     * whose migrations the ledger keeps that is installed and does not leave,
     * whose code would find the ledger empty and apply its migrations again;
     * none where the tables were dropped or the site does not allow it
     *
     * @return list<Refusal>
     */
    public function refusals(): array
    {
        return $this->refusals;
    }

    /**
     * the extension ids whose plugin, must-use plugin or theme is gone,
     * which refuse nothing: what the ledger keeps of them goes
     * with the tables
     *
     * @return list<string>
     */
    public function goneExtensionIds(): array
    {
        return $this->goneExtensionIds;
    }

    public function hasDroppedTables(): bool
    {
        return $this->isAllowed && [] === $this->refusals;
    }
}
