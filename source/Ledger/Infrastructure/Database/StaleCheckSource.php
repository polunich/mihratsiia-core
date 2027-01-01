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

namespace Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database;

use Closure;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Variant;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\LaterForm;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StaleChecks;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummaryFields;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Schema\Schema;
use Polunich\Mihratsiia\Core\Site\Infrastructure\FieldSource;

/**
 * where a query of sites reads whether the last check of a site is stale
 * (`StatusSummaryFields::isStale()`): the rule of `StaleChecks`
 * as the condition of a join over the summaries and the registrations
 * the checks kept. the stale checks are read as the query is built,
 * so a query that names no such field reads none of it
 *
 * @internal
 */
final readonly class StaleCheckSource
{
    /**
     * the alias of the summaries that hold a check
     */
    private const string CHECKED = 'migration_checked_summary';

    /**
     * the alias of the summaries whose check is stale
     */
    private const string STALE = 'migration_stale_check';

    /**
     * @param Networks $networks the sites of a query are those of the network
     *                           of the process
     * @param Closure(): StaleChecks $staleChecks reads them
     *                                            for the query being built
     */
    public function __construct(
        private Connection $connection,
        private Schema $schema,
        private Networks $networks,
        private Closure $staleChecks,
    ) {}

    /**
     * no value for a site never checked, as its summary has no counts
     */
    public function fieldSource(): FieldSource
    {
        return new FieldSource(
            StatusSummaryFields::isStale()->name,
            $this->join(...),
            [
                StatusSummaryFields::isStale()->name => '(CASE WHEN `'
                    . self::CHECKED . '`.`site_id` IS NULL THEN NULL WHEN `'
                    . self::STALE . '`.`site_id` IS NULL THEN 0 ELSE 1 END)',
            ],
        );
    }

    /**
     * the summary of a site where it holds a check, and the same summary
     * again where the check is stale; two rows of nulls in their place
     * until the schema of the ledger creates the tables
     *
     * @throws DatabaseException
     */
    private function join(): Fragment
    {
        if (! $this->schema->bringUpForReading()) {
            return new Fragment(
                'LEFT JOIN (SELECT NULL AS `site_id`) AS `' . self::CHECKED
                    . '` ON 0 = 1'
                . ' LEFT JOIN (SELECT NULL AS `site_id`) AS `' . self::STALE
                    . '` ON 0 = 1',
            );
        }

        return Fragment::joined(
            ' ',
            new Fragment(
                'LEFT JOIN %i AS `' . self::CHECKED . '` ON `' . self::CHECKED
                    . '`.`site_id` = `site`.`blog_id` AND `' . self::CHECKED
                    . '`.`check_time` IS NOT NULL',
                [$this->summaries()],
            ),
            new Fragment(
                'LEFT JOIN %i AS `' . self::STALE . '` ON `' . self::STALE
                    . '`.`site_id` = `' . self::CHECKED . '`.`site_id` AND (',
                [$this->summaries()],
            ),
            $this->isStale(($this->staleChecks)()),
            ')',
        );
    }

    /**
     * the rule on the summary of a site:
     * the site changed since the process of its check began,
     * or is the changed one the process reads,
     * its check kept a stale variant, or it was made no later
     * than the change of a later form and kept the extension otherwise,
     * or not at all where every site should keep it.
     * what a site keeps is read by scalar subqueries,
     * each by the primary key of the registrations,
     * so a page of sites reads the registrations of its sites alone.
     * `EXISTS` would read the same, but mysql 8.4
     * and 9.7 make a semijoin of one in the condition of an outer join,
     * and answer wrongly where they materialize it
     */
    private function isStale(StaleChecks $staleChecks): Fragment
    {
        $conditions = [
            WpdbStatusSummaries::hasSiteChanged(
                '`' . self::STALE . '`.',
                $this->networks->servedId(),
            ),
        ];

        if (null !== $staleChecks->changedSiteId) {
            $conditions[] = new Fragment(
                '`' . self::STALE . '`.`site_id` = %d',
                [$staleChecks->changedSiteId->value],
            );
        }

        if ([] !== $staleChecks->staleVariants) {
            $conditions[] = $this->keepsAnyOf($staleChecks->staleVariants);
        }

        return Fragment::joined(
            ' OR ',
            ...$conditions,
            ...array_map(
                $this->isLeftBehind(...),
                $staleChecks->laterForms,
            ),
        );
    }

    /**
     * @param non-empty-list<Variant> $variants
     */
    private function keepsAnyOf(array $variants): Fragment
    {
        return Fragment::joined(
            ' ',
            new Fragment(
                '(SELECT 1 FROM %i AS `kept` WHERE `kept`.`site_id` = `'
                    . self::STALE . '`.`site_id` AND (',
                [$this->registrations()],
            ),
            Fragment::joined(
                ' OR ',
                ...array_map(self::isVariant(...), $variants),
            ),
            ') LIMIT 1) IS NOT NULL',
        );
    }

    private static function isVariant(Variant $variant): Fragment
    {
        return new Fragment(
            '(`kept`.`extension_id` = %s'
                . ' AND `kept`.`registration_digest` = %s'
                . ' AND `kept`.`fingerprint` = %s)',
            [
                $variant->extensionId->value,
                $variant->digest,
                $variant->fingerprint->value,
            ],
        );
    }

    /**
     * a site checked no later than the second of the change: the digest
     * it keeps of the extension is another one, or none where every site
     * should keep the form. a site keeps one registration of an extension,
     * so the subquery answers one digest or none
     */
    private function isLeftBehind(LaterForm $form): Fragment
    {
        $kept = '(SELECT `kept`.`registration_digest` FROM %i AS `kept`'
            . ' WHERE `kept`.`site_id` = `' . self::STALE . '`.`site_id`'
            . ' AND `kept`.`extension_id` = %s)';
        $arguments = [
            $form->changeTime,
            $this->registrations(),
            $form->extensionId->value,
            $form->digest,
        ];

        if ($form->coversEverySite) {
            return new Fragment(
                '(`' . self::STALE . '`.`check_time` <= %s AND NOT ('
                    . $kept . ' <=> %s))',
                $arguments,
            );
        }

        return new Fragment(
            '(`' . self::STALE . '`.`check_time` <= %s AND '
                . $kept . ' <> %s)',
            $arguments,
        );
    }

    private function summaries(): string
    {
        return $this->connection->tableName(WpdbStatusSummaries::NAME);
    }

    private function registrations(): string
    {
        return $this->connection->tableName(WpdbRegistrations::NAME);
    }
}
