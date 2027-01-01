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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Check;

use Polunich\Mihratsiia\Core\Ledger\Application\Registrations\ReadRegistrations;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadStatus;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\RefusedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\RecordedRegistration;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Registrations;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\Selection;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummaries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummary;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\LoadedCode;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Shared\Domain\UnitOfWork;
use Polunich\Mihratsiia\Core\Vendor\Psr\Clock\ClockInterface;

/**
 * reads where every extension stands on this process's own site
 * and keeps what it found as one observation of the site: the counts
 * of the site target (`StatusSummary`), outstanding, failed and invalid
 * migrations and the extensions and migrations refused, with what the code
 * of the site registers (`Registration`), all read from the registry
 * and the files once.
 * the installation and the network belong to no site and are not read:
 * their applied files would be hashed for nothing on every site.
 * two checks of a site may run at once: the one that began later is kept,
 * whichever is written last, so a slow check never undoes the check
 * that followed a run. a process that does not carry the whole code
 * of its site (`LoadedCode`) answers what it found and keeps nothing,
 * since what it registers is a part of what the site does
 *
 * @internal
 */
final readonly class Check
{
    public function __construct(
        private StatusSummaries $summaries,
        private Registrations $registrations,
        private RefusedExtensions $refusedExtensions,
        private ReadStatus $status,
        private ReadRegistrations $readRegistrations,
        private LoadedCode $loadedCode,
        private Sites $sites,
        private ClockInterface $clock,
        private UnitOfWork $unitOfWork,
    ) {}

    /**
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws DatabaseException
     */
    public function __invoke(): StatusSummary
    {
        $siteId      = $this->sites->servedId();
        $checkNumber = $this->loadedCode->isWhole()
            ? $this->summaries->beginCheck($siteId)
            : null;
        $checkTime  = $this->clock->now();
        $extensions = $this->refusedExtensions->among(null);
        $counts     = $this->status
            ->among(Selection::site($siteId), $extensions)
            ->counts();
        $found = new StatusSummary(
            $siteId,
            $counts->outstandingCount,
            $counts->failedCount,
            $counts->invalidCount,
            $counts->refusalCount,
            $checkTime,
        );

        if (null === $checkNumber) {
            return $found;
        }

        $registrations = ($this->readRegistrations)($siteId, $extensions);

        $this->unitOfWork->run(
            fn() => $this->keep($found, $checkNumber, $registrations),
        );

        return $found;
    }

    /**
     * the counts and the registrations, both or neither: the registrations
     * only where the counts are kept, so the two are of one check.
     * how long ago the process loaded its code goes with them,
     * as the site may have changed since
     *
     * @param list<RecordedRegistration> $registrations
     *
     * @throws DatabaseException
     */
    private function keep(
        StatusSummary $found,
        int $checkNumber,
        array $registrations,
    ): void {
        $isKept = $this->summaries->record(
            $found,
            $checkNumber,
            $this->loadedCode->ageMicroseconds(),
        );

        if ($isKept) {
            $this->registrations->replace($found->siteId, $registrations);
        }
    }
}
