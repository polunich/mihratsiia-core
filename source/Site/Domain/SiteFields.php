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

namespace Polunich\Mihratsiia\Core\Site\Domain;

use Polunich\Mihratsiia\Core\Shared\Domain\Query\Comparison;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Field;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\FieldKind;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * the platform's own fields of a site for a query of sites,
 * beside those a module adds below a site
 */
final readonly class SiteFields
{
    public static function id(): Field
    {
        return new Field(
            'id',
            FieldKind::Number,
            [Comparison::Equal, Comparison::In],
        );
    }

    /**
     * the filter that keeps the one site of the id
     */
    public static function withId(SiteId $siteId): Filter
    {
        return Filter::where(self::id(), Comparison::Equal, $siteId->value);
    }

    /**
     * the address of the site, its domain and its path
     */
    public static function url(): Field
    {
        return new Field(
            'url',
            FieldKind::Text,
            [Comparison::ContainsIgnoringCase],
        );
    }

    /**
     * whether wordpress blocks the site (`Site::isBlocked()`)
     */
    public static function isBlocked(): Field
    {
        return self::flag('isBlocked');
    }

    public static function isArchived(): Field
    {
        return self::flag('isArchived');
    }

    public static function isSpam(): Field
    {
        return self::flag('isSpam');
    }

    public static function isDeleted(): Field
    {
        return self::flag('isDeleted');
    }

    /**
     * @return list<Field>
     */
    public static function all(): array
    {
        return [
            self::id(),
            self::url(),
            self::isBlocked(),
            self::isArchived(),
            self::isSpam(),
            self::isDeleted(),
        ];
    }

    /**
     * the filter that keeps every site wordpress does not block
     */
    public static function notBlocked(): Filter
    {
        return Filter::where(self::isBlocked(), Comparison::Equal, false);
    }

    /**
     * the sites work over the network covers: those its filter names,
     * a blocked one among them where it names one, and without a filter
     * every site that is not blocked, as wordpress upgrades a network
     */
    public static function covered(?Filter $siteFilter): Filter
    {
        return $siteFilter ?? self::notBlocked();
    }

    private static function flag(string $name): Field
    {
        return new Field($name, FieldKind::Boolean, [Comparison::Equal]);
    }
}
