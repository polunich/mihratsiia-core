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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Status;

use LogicException;
use Polunich\Mihratsiia\Core\Ledger\Application\AskSite;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\Selection;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Network\GatheredStatus;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Status;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusCall;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Site\Domain\Site;
use Polunich\Mihratsiia\Core\Site\Domain\SiteDirectory;
use Polunich\Mihratsiia\Core\Site\Domain\SiteFields;
use Polunich\Mihratsiia\Core\Site\Domain\UnreachedException;

/**
 * where the migrations of the sites of a selection stand, each site read
 * by a process of its own: this process's own site first, every other in id
 * order. the network is one table every process reads, so its rows come
 * from the first answer. a failure of this process's own read ends the read;
 * another site whose process could not be reached or failed is told,
 * and the others are read still
 *
 * @internal
 */
final readonly class GatherStatus
{
    public function __construct(
        private AskSite $askSite,
        private Sites $sites,
        private SiteDirectory $siteDirectory,
    ) {}

    /**
     * @param Selection $selection its sites, every one that is not blocked
     *                             where it names none, and its extensions
     *
     * @throws InvalidExtensionException when an extension of this process
     *                                   is registered wrongly
     * @throws DatabaseException when the core's tables fail this process
     * @throws ListenerFailedException when this process's code fails otherwise
     *                                 while it registers
     */
    public function __invoke(Selection $selection): GatheredStatus
    {
        $servedId  = $this->sites->servedId();
        $siteIds   = $selection->sites ?? $this->notBlocked();
        $statuses  = [];
        $unreached = [];

        if (array_any($siteIds, $servedId->equals(...))) {
            $statuses[$servedId->value] = $this->readServed(
                $servedId,
                $selection,
            );
        }

        foreach (self::others($servedId, $siteIds) as $siteId) {
            try {
                $statuses[$siteId->value] = $this->read($siteId, $selection);
            } catch (
                UnreachedException
                |InvalidExtensionException
                |ListenerFailedException
                |DatabaseException $exception
            ) {
                $unreached[$siteId->value] = Reason::of($exception);
            }
        }

        return GatheredStatus::of($statuses, $unreached);
    }

    /**
     * the installation, the network and one site,
     * as a process of the site reads them
     *
     * @param list<ExtensionId>|null $extensions null for every extension
     *
     * @throws InvalidExtensionException
     * @throws DatabaseException
     * @throws ListenerFailedException
     * @throws UnreachedException
     */
    public function ofSite(SiteId $siteId, ?array $extensions = null): Status
    {
        return $this->askSite->named(
            $siteId,
            self::call($siteId, $extensions),
        );
    }

    /**
     * this process's own site, which it reads itself,
     * so no process of it goes unreached
     *
     * @throws InvalidExtensionException
     * @throws DatabaseException
     * @throws ListenerFailedException
     */
    private function readServed(SiteId $servedId, Selection $selection): Status
    {
        try {
            return $this->read($servedId, $selection);
        } catch (UnreachedException $exception) {
            throw new LogicException(
                'this process reads its own site itself, yet the site was unreached',
                0,
                $exception,
            );
        }
    }

    /**
     * the installation, the network and the site as a process of the site
     * reads them, the extensions of the selection alone
     *
     * @throws InvalidExtensionException
     * @throws DatabaseException
     * @throws ListenerFailedException
     * @throws UnreachedException
     */
    private function read(SiteId $siteId, Selection $selection): Status
    {
        return ($this->askSite)(
            $siteId,
            self::call($siteId, $selection->extensions),
        );
    }

    /**
     * the installation, the network and the site
     *
     * @param list<ExtensionId>|null $extensions null for every extension
     */
    private static function call(
        SiteId $siteId,
        ?array $extensions,
    ): StatusCall {
        return new StatusCall(
            Selection::networkAndSite($siteId)->withExtensions($extensions),
        );
    }

    /**
     * @return list<SiteId>
     *
     * @throws DatabaseException
     */
    private function notBlocked(): array
    {
        return array_map(
            static fn(Site $site): SiteId => $site->id,
            $this->siteDirectory
                ->find(new Query(SiteFields::covered(null)))
                ->items,
        );
    }

    /**
     * the sites but this process's own, in id order
     *
     * @param list<SiteId> $siteIds
     *
     * @return list<SiteId>
     */
    private static function others(SiteId $servedId, array $siteIds): array
    {
        $others = array_values(
            array_filter(
                $siteIds,
                static fn(SiteId $siteId): bool => ! $servedId->equals($siteId),
            ),
        );
        usort(
            $others,
            static fn(SiteId $left, SiteId $right): int
                => $left->value <=> $right->value,
        );

        return $others;
    }
}
