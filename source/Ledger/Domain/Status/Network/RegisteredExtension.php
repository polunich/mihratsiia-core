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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Status\Network;

use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntry;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * an extension as the code of one site registers it,
 * with where its migrations of the installation
 * and of the network stand read that way: the files and the rows differ
 * between two sites that register one extension in two forms
 *
 * @internal
 */
final readonly class RegisteredExtension
{
    /**
     * @var array<string, true> by the key of the entry (`EntryId::key()`)
     */
    private array $takenKeys;

    /**
     * @param list<StatusEntry> $entries those of the extension
     *                                   on the installation
     *                                   and on the network
     */
    public function __construct(
        public ExtensionId $extensionId,
        /**
         * the site whose code registers it so
         */
        public SiteId $siteId,
        /**
         * whether a migrate run of that site refuses the extension
         */
        public bool $isRefused,
        public array $entries,
        /**
         * the refusal, where it holds a migration of the installation
         * or of the network back
         */
        public ?Refusal $refusal = null,
        /**
         * @var list<ExtensionId> the extensions a run of that site takes
         *                        before it: those it runs after there,
         *                        directly or through another
         */
        public array $precedingIds = [],
        /**
         * whether a process of the site is expected to answer:
         * false where none did when the site was last asked
         * and nothing checked it since, and where wordpress blocks the site
         */
        public bool $isReached = true,
        /**
         * @var list<StatusEntry> what a migrate run of that site takes
         *                        on the installation and on the network,
         *                        in its order, of other extensions as well
         */
        public array $taken = [],
        /**
         * @var list<Refusal> why migrations of the extension wait
         *                    where a run does not refuse it,
         *                    with those of the extensions waited for
         */
        public array $waits = [],
    ) {
        $takenKeys = [];

        foreach ($taken as $entry) {
            $takenKeys[$entry->id->key()] = true;
        }

        $this->takenKeys = $takenKeys;
    }

    /**
     * whether a migrate run of the site leaves the migration out,
     * though it is one to consider
     */
    public function holdsBack(StatusEntry $entry): bool
    {
        return $entry->isConsidered()
            && ! isset($this->takenKeys[$entry->id->key()]);
    }
}
