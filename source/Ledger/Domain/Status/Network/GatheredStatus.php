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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Status\Network;

use LogicException;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\RegisteredMigration;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Status;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusPage;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * where the migrations of several sites stand, as their processes read them,
 * and why a process of a site could not be asked
 */
final readonly class GatheredStatus
{
    /**
     * @param Status $status each migration on each target and each refusal
     *                       once, those above the sites as the first process
     *                       that answered read them
     * @param array<string, SiteId> $registeringSites by the key of each entry
     *                                                (`EntryId::key()`),
     *                                                the site
     *                                                whose process read it
     * @param array<string, true> $unrefused by the key of an entry, those
     *                                       whose extension the process
     *                                       of a site does not refuse
     * @param array<int, Reason> $unreachedReasons why no process of a site
     *                                             served the read, none reached
     *                                             or the one reached failed,
     *                                             by the value of its id,
     *                                             in the order
     *                                             the sites were asked
     */
    private function __construct(
        public Status $status,
        private array $registeringSites,
        private array $unrefused,
        public array $unreachedReasons,
    ) {}

    /**
     * @param array<int, Status> $statuses by the value of the id of each site,
     *                                     what its process read, in the order
     *                                     the sites were asked
     * @param array<int, Reason> $unreachedReasons as the property tells them
     */
    public static function of(array $statuses, array $unreachedReasons): self
    {
        $entries   = [];
        $sites     = [];
        $unrefused = [];
        $refusals  = [];

        foreach ($statuses as $siteId => $status) {
            foreach ($status->entries as $entry) {
                $key = $entry->id->key();

                $entries[$key] ??= $entry;
                $sites[$key] ??= new SiteId($siteId);

                if (! $status->refuses($entry->id->migrationId->extensionId)) {
                    $unrefused[$key] = true;
                }
            }

            // the processes of several sites refuse an extension alike,
            // each telling what the refusal holds back as it sees it
            foreach ($status->refusals as $refusal) {
                $told  = $refusal->subject . ' ' . $refusal->reason->summary();
                $first = $refusals[$told] ?? $refusal;

                $refusals[$told] = $first->holdingBackAlso(
                    $refusal->targetKinds,
                );
            }
        }

        return new self(
            new Status(array_values($entries), array_values($refusals)),
            $sites,
            $unrefused,
            $unreachedReasons,
        );
    }

    /**
     * the migrations a query of their fields (`StatusEntryFields`) keeps,
     * each with the site that registers it
     *
     * @throws LogicException never: a process of a site read each entry
     *                        of the page
     */
    public function page(Query $query): StatusPage
    {
        return $this->status->page($query, $this->registered(...));
    }

    /**
     * whether a migrate run over the sites leaves the migration out:
     * every process that reads it refuses its extension
     */
    public function isHeldBack(StatusEntry $entry): bool
    {
        return ! isset($this->unrefused[$entry->id->key()]);
    }

    /**
     * @throws LogicException when no process of a site read the entry
     */
    private function registered(StatusEntry $entry): RegisteredMigration
    {
        $siteId = $this->registeringSites[$entry->id->key()] ?? null;

        if (null === $siteId) {
            throw new LogicException(
                sprintf(
                    'no process of a site read the migration %s',
                    $entry->id->label(),
                ),
            );
        }

        return new RegisteredMigration($entry, $siteId);
    }
}
