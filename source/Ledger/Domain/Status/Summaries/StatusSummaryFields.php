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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries;

use Polunich\Mihratsiia\Core\Shared\Domain\Query\Comparison;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Field;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\FieldKind;

/**
 * the fields the ledger adds below a site for a query of sites:
 * what a process of the site found when it last checked it (`StatusSummary`),
 * each named by the path through the summary of the site
 */
final readonly class StatusSummaryFields
{
    /**
     * the step from a site to its summary that every field of the summary
     * is named below
     */
    public const string PATH = 'migrationStatusSummary';

    /**
     * the id of the summary, its site's,
     * where the site was checked or not reached: a query only sorts on it,
     * as the library sorts a relationship by the id it points at
     */
    public static function id(): Field
    {
        return new Field(self::PATH . '.id', FieldKind::Number, []);
    }

    public static function outstandingCount(): Field
    {
        return self::count('outstandingCount');
    }

    public static function failedCount(): Field
    {
        return self::count('failedCount');
    }

    public static function invalidCount(): Field
    {
        return self::count('invalidCount');
    }

    public static function refusalCount(): Field
    {
        return self::count('refusalCount');
    }

    /**
     * when a process of the site last checked it: never checked,
     * or checked before a moment
     */
    public static function checkTime(): Field
    {
        return new Field(
            self::PATH . '.checkTime',
            FieldKind::Moment,
            [Comparison::IsNull, Comparison::Less],
        );
    }

    /**
     * why no process of the site could be asked the last time,
     * tested only for null
     */
    public static function error(): Field
    {
        return new Field(
            self::PATH . '.error',
            FieldKind::Reason,
            [Comparison::IsNull],
        );
    }

    /**
     * whether the last check of the site is stale (`StaleChecks`),
     * so its counts may be out of date; null while the site
     * was never checked
     */
    public static function isStale(): Field
    {
        return new Field(
            self::PATH . '.isStale',
            FieldKind::Boolean,
            [Comparison::Equal],
        );
    }

    /**
     * @return list<Field>
     */
    public static function all(): array
    {
        return [
            self::id(),
            self::outstandingCount(),
            self::failedCount(),
            self::invalidCount(),
            self::refusalCount(),
            self::checkTime(),
            self::error(),
            self::isStale(),
        ];
    }

    /**
     * a count: more than some, exactly some, or none while the site
     * was never checked
     */
    private static function count(string $name): Field
    {
        return new Field(
            self::PATH . '.' . $name,
            FieldKind::Number,
            [Comparison::Greater, Comparison::Equal, Comparison::IsNull],
        );
    }
}
