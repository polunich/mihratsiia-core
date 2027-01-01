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

use LogicException;
use Override;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Window;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Comparison;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Field;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Order;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\CoreTables;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Queries\QueryableTable;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Row;
use Polunich\Mihratsiia\Core\Site\Domain\Site;
use Polunich\Mihratsiia\Core\Site\Domain\SiteDirectory;
use Polunich\Mihratsiia\Core\Site\Domain\SiteFields;

/**
 * the sites of the network, read by a query of sites in one prepared statement
 * over the sites table and the tables the sources of the fields it names
 * join to it (`FieldSources`), so the filter, the sort and the window
 * are the database's and no site is read into PHP to be left out there.
 * a single site has no sites table: it is the one site there is
 */
final readonly class WpdbSiteDirectory implements SiteDirectory
{
    private const array STATES = [
        'isArchived' => '(`site`.`archived` <> 0)',
        'isSpam'     => '(`site`.`spam` <> 0)',
        'isDeleted'  => '(`site`.`deleted` <> 0)',
    ];

    private const string IS_BLOCKED = '('
        . self::STATES['isArchived']
        . ' OR ' . self::STATES['isSpam']
        . ' OR ' . self::STATES['isDeleted']
        . ')';

    private const string ADDRESS = 'CONCAT(`site`.`domain`, `site`.`path`)';

    private QueryableTable $table;

    public function __construct(
        private Connection $connection,
        private CoreTables $coreTables,
        private FieldSources $sources,
        private Sites $sites,
        private Networks $networks,
    ) {
        $this->table = new QueryableTable(
            $connection,
            $sources->column(...),
            SiteFields::id(),
        );
    }

    /**
     * where the platform's own fields come from: the sites table itself,
     * joined to nothing
     */
    public static function source(): FieldSource
    {
        return new FieldSource(
            'site',
            null,
            [
                SiteFields::id()->name        => '`site`.`blog_id`',
                SiteFields::url()->name       => self::ADDRESS,
                SiteFields::isBlocked()->name => self::IS_BLOCKED,
                ...self::STATES,
            ],
        );
    }

    /**
     * @throws DatabaseException
     * @throws LogicException when no source gives a field the query names
     */
    #[Override]
    public function find(Query $query): Page
    {
        $fields = [
            ...self::namedBy($query->filter),
            ...array_map(
                static fn(Order $part): Field => $part->field,
                $query->order,
            ),
        ];

        return $this->table->page(
            $this->sources->column(SiteFields::id()) . ' AS `id`, '
                . $this->sources->column(SiteFields::url()) . ' AS `url`, '
                . self::STATES['isArchived'] . ' AS `is_archived`, '
                . self::STATES['isSpam'] . ' AS `is_spam`, '
                . self::STATES['isDeleted'] . ' AS `is_deleted`',
            $this->from($fields),
            $query,
            $this->scope(),
        )->map(self::site(...));
    }

    /**
     * @throws DatabaseException
     * @throws LogicException when no source gives a field the query names
     */
    #[Override]
    public function load(array $siteIds): array
    {
        if ([] === $siteIds) {
            return [];
        }

        $ids = array_map(
            static fn(SiteId $siteId): int => $siteId->value,
            $siteIds,
        );
        $sites = $this->find(
            new Query(Filter::where(SiteFields::id(), Comparison::In, $ids)),
        )->items;
        $loaded = [];

        foreach ($sites as $site) {
            $loaded[$site->id->value] = $site;
        }

        return $loaded;
    }

    /**
     * @throws DatabaseException
     * @throws LogicException when no source gives a field the filter names
     */
    #[Override]
    public function count(?Filter $filter): int
    {
        return (int) $this->connection->value(
            $this->connection->prepare(Fragment::joined(
                ' ',
                'SELECT COUNT(*) FROM',
                $this->from(self::namedBy($filter)),
                'WHERE',
                $this->table->condition($filter, $this->scope()),
            )),
        );
    }

    /**
     * @throws DatabaseException
     * @throws LogicException when no source gives a field the filter names
     */
    #[Override]
    public function nextAfter(?SiteId $siteId, ?Filter $filter): ?SiteId
    {
        $conditions = null === $filter ? [] : [$filter];

        if (null !== $siteId) {
            $conditions[] = Filter::where(
                SiteFields::id(),
                Comparison::Greater,
                $siteId->value,
            );
        }

        $next = $this->find(new Query(
            [] === $conditions ? null : Filter::allOf(...$conditions),
            window: new Window(limit: 1),
        ))->items;

        return [] === $next ? null : $next[0]->id;
    }

    /**
     * one sum for each filter
     * over the sites joined to every table any of the filters names:
     * a site adds one where the condition of `count()` holds,
     * and nothing where it is false or null, as `WHERE` keeps it or not
     *
     * @throws DatabaseException
     * @throws LogicException when no source gives a field a filter names
     */
    #[Override]
    public function countEach(array $filters): array
    {
        if ([] === $filters) {
            return [];
        }

        $listed    = array_values($filters);
        $sums      = array_map($this->sumOf(...), array_keys($listed), $listed);
        $names     = array_merge(...array_map(self::namedBy(...), $listed));
        $statement = $this->connection->prepare(Fragment::joined(
            ' ',
            'SELECT',
            Fragment::joined(', ', ...$sums),
            'FROM',
            $this->from($names),
            'WHERE',
            $this->table->condition(null, $this->scope()),
        ));
        $row    = $this->connection->rows($statement)[0] ?? null;
        $counts = array_map(
            static fn(int $index): int
                => $row?->integer('count_' . $index) ?? 0,
            array_keys($listed),
        );

        return array_combine(array_keys($filters), $counts);
    }

    /**
     * the sum of the sites a filter keeps, as the column `count_<index>`
     *
     * @throws LogicException when no source gives a field the filter names
     */
    private function sumOf(int $index, ?Filter $filter): Fragment
    {
        return Fragment::joined(
            '',
            'SUM(CASE WHEN ',
            $this->table->condition($filter),
            ' THEN 1 ELSE 0 END) AS ',
            new Fragment('%i', ['count_' . $index]),
        );
    }

    /**
     * the condition that keeps the sites of the network of the process,
     * null on a single site
     */
    private function scope(): ?Fragment
    {
        if (null === $this->coreTables->sites()) {
            return null;
        }

        return new Fragment(
            '`site`.`site_id` = %d',
            [$this->networks->servedId()->value],
        );
    }

    /**
     * the sites as `site`, with the tables of the fields named joined to them
     *
     * @param list<Field> $fields
     *
     * @throws DatabaseException
     * @throws LogicException when no source gives a field
     */
    private function from(array $fields): Fragment
    {
        $table = $this->coreTables->sites();

        if (null === $table) {
            // the address as the sites table holds one: no scheme
            $url   = (string) preg_replace('#^https?://#', '', home_url('/'));
            $sites = new Fragment(
                '(SELECT %d AS `blog_id`, %s AS `domain`, \'\' AS `path`,'
                    . ' 0 AS `archived`, 0 AS `spam`, 0 AS `deleted`)'
                    . ' AS `site`',
                [$this->sites->servedId()->value, $url],
            );
        } else {
            $sites = new Fragment('%i AS `site`', [$table]);
        }

        return Fragment::joined(' ', $sites, ...$this->sources->joins($fields));
    }

    /**
     * @return list<Field>
     */
    private static function namedBy(?Filter $filter): array
    {
        return null === $filter ? [] : $filter->accept(new NamedFields());
    }

    private static function site(Row $row): Site
    {
        return new Site(
            new SiteId($row->integer('id')),
            $row->text('url'),
            isArchived: 1 === $row->integer('is_archived'),
            isSpam: 1 === $row->integer('is_spam'),
            isDeleted: 1 === $row->integer('is_deleted'),
        );
    }
}
