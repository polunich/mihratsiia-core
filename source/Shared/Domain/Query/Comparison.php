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

namespace Polunich\Mihratsiia\Core\Shared\Domain\Query;

/**
 * how a condition of a query compares a field with its operand
 */
enum Comparison: string
{
    case Equal                = 'equal';
    case Less                 = 'less';
    case Greater              = 'greater';
    case In                   = 'in';
    case IsNull               = 'is null';
    case ContainsIgnoringCase = 'contains ignoring case';

    /**
     * whether the operand is a list of values
     */
    public function takesList(): bool
    {
        return self::In === $this;
    }

    /**
     * whether the operand is a yes or no whatever the field holds:
     * is the field null, or not
     */
    public function takesBoolean(): bool
    {
        return self::IsNull === $this;
    }

    /**
     * whether the comparison searches text for its operand,
     * and so opens on a field of text alone
     */
    public function searchesText(): bool
    {
        return self::ContainsIgnoringCase === $this;
    }
}
