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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Files;

use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;

/**
 * how often a migration applies to a target,
 * decided by its name (`MigrationName`): a versioned one once,
 * a repeatable one again whenever its file changes.
 * a repeatable one holds a definition, roles, options, a view, reference data,
 * written so that applying it again is safe. a minor version may add a case,
 * so code outside that matches on one keeps a `default` arm
 *
 * @api
 */
enum MigrationCategory: string
{
    case Versioned  = 'versioned';
    case Repeatable = 'repeatable';

    /**
     * @internal
     */
    public static function fromName(MigrationName $name): self
    {
        return str_starts_with($name->value, MigrationName::REPEATABLE_PREFIX)
            ? self::Repeatable
            : self::Versioned;
    }
}
