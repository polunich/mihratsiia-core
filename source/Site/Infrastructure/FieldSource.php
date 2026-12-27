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

namespace Polunich\Mihratsiia\Core\Site\Infrastructure;

use Closure;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;

/**
 * where the fields of one table come from in a query of sites:
 * the table, joined to the sites as `site`, and the expression
 * of each of its fields there. the join brings at most one row to each site:
 * a query of sites counts sites by its rows, with `COUNT(*)` and with the sums
 * of `WpdbSiteDirectory::countEach()`, and reads each row as a site,
 * so a second row of one site would count it twice and list it twice
 */
final readonly class FieldSource
{
    /**
     * @param string $key names the source, each once
     * @param (Closure(): Fragment)|null $join the join that brings the table,
     *                                         built as the query is,
     *                                         so it can stand for a table
     *                                         not yet created;
     *                                         null for the sites themselves
     * @param array<string, literal-string> $columns the expression
     *                                               of each field,
     *                                               by the field's name
     */
    public function __construct(
        public string $key,
        private ?Closure $join,
        public array $columns,
    ) {}

    /**
     * @throws DatabaseException
     */
    public function join(): ?Fragment
    {
        return null === $this->join ? null : ($this->join)();
    }
}
