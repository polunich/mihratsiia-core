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
 * what a field of a query holds, which tells how a condition compares it
 */
enum FieldKind
{
    /**
     * a number, compared as one: an id or a count
     */
    case Number;

    /**
     * text, compared as text and searched ignoring case: an address
     */
    case Text;

    /**
     * a moment, compared as one: when something happened
     */
    case Moment;

    /**
     * one word of a closed set (`Field::$choices`), compared as text:
     * a state. a condition names a word of the set alone,
     * so a misspelled one is refused rather than matched by nothing
     */
    case Choice;

    /**
     * a yes or no, compared with no before yes:
     * whether something holds of a record
     */
    case Boolean;

    /**
     * a reason, kept in no language (`Reason`),
     * so a filter asks only whether a record has one
     */
    case Reason;
}
