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

// the message of an exception is plain text, which escaping as HTML would alter
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Entries;

use LogicException;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * @internal what a baseline declares, as ledger entries of its extension.
 *           of two entries of one migration on one target
 *           the one declared last counts
 */
final readonly class DeclaredEntries
{
    /**
     * @var array<string, array<string, Entry>> by the target
     *                                          (`Target::key()`),
     *                                          then by migration name
     */
    private array $byTarget;

    /**
     * @param list<Entry> $entries in the order declared
     * @param SiteId|null $siteId the one site whose entries the baseline
     *                            was read for; null where it was read
     *                            for every site
     */
    public function __construct(
        array $entries,
        private ?SiteId $siteId = null,
    ) {
        $byTarget = [];

        foreach ($entries as $entry) {
            $name = $entry->id->migrationId->migrationName->value;

            $byTarget[$entry->id->target->key()][$name] = $entry;
        }

        $this->byTarget = $byTarget;
    }

    /**
     * the entries declared for the target
     *
     * @return array<string, Entry> by migration name
     *
     * @throws LogicException when the target is a site the baseline
     *                        was not read for:
     *                        it would pass for one that declares nothing
     */
    public function at(Target $target): array
    {
        if (
            null !== $this->siteId
            && null !== $target->siteId
            && ! $target->siteId->equals($this->siteId)
        ) {
            throw new LogicException(
                sprintf(
                    'the baseline was read for site %d, and site %d is asked of it',
                    $this->siteId->value,
                    $target->siteId->value,
                ),
            );
        }

        return $this->byTarget[$target->key()] ?? [];
    }

    /**
     * @return list<Entry> every entry, target after target
     *                     in the order they were first declared
     */
    public function all(): array
    {
        return array_merge(
            ...array_map(array_values(...), array_values($this->byTarget)),
        );
    }
}
