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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Migrate\Job;

use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadStatus;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateParameters;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\LoadedCode;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Registry;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Trigger;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Site\Domain\SiteFields;

/**
 * prepares the migrate run by which this process's own site applies
 * what its extensions ask for (`Extension::withAutomaticMigration()`),
 * with no operator asking for it. it writes nothing,
 * and prepares none that would apply nothing, so no empty job is kept
 *
 * @internal
 */
final readonly class PrepareAutomaticRun
{
    public function __construct(
        private Registry $registry,
        private LoadedCode $loadedCode,
        private ReadStatus $readStatus,
        private Sites $sites,
    ) {}

    /**
     * the run of the extensions that migrate automatically,
     * with those they run after: one of these with a migration to apply
     * holds them back. a process that does not carry the whole code
     * of the site prepares none,
     * as an extension it lacks may be the one another waits for
     *
     * @return MigrateParameters|null null where it would apply nothing
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws DatabaseException
     */
    public function __invoke(Limits $limits): ?MigrateParameters
    {
        if (! $this->loadedCode->isWhole()) {
            return null;
        }

        $siteId     = $this->sites->servedId();
        $parameters = new MigrateParameters(
            SiteFields::withId($siteId),
            self::selected($this->registry->extensions()),
            $limits,
            callsSitesAgain: false,
        );
        $status = ($this->readStatus)(
            $parameters->selection($siteId),
            Trigger::Check,
        );

        return [] === $status->plannedEntries() ? null : $parameters;
    }

    /**
     * the extensions that migrate automatically and every one they run after,
     * directly or through others
     *
     * @param list<Extension> $extensions each after those it runs after
     *
     * @return list<ExtensionId> in the order given
     */
    private static function selected(array $extensions): array
    {
        $needed   = [];
        $selected = [];

        foreach (array_reverse($extensions) as $extension) {
            $id = $extension->id->value;

            if (! $extension->declarations->isAutomatic && ! isset($needed[$id])) {
                continue;
            }

            $selected[] = $extension->id;

            foreach ($extension->after as $before) {
                $needed[$before->value] = true;
            }
        }

        return array_reverse($selected);
    }
}
