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

namespace Polunich\Mihratsiia\Core\Seed\Application;

use Polunich\Mihratsiia\Core\Ledger\Application\Status\FindUnmigratedExtensions;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Presences;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Registry;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Files;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Seed\Domain\Files\SeedList;
use Polunich\Mihratsiia\Core\Seed\Domain\Refusals\UnseededExtensions;
use Polunich\Mihratsiia\Core\Seed\Domain\Selection\SeedSelection;
use Polunich\Mihratsiia\Core\Seed\Domain\Selection\SelectedSeeds;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;

/**
 * the seeds a run would take on the site this process serves and above it,
 * in the order it would run them, and what it would refuse there
 *
 * @internal
 */
final readonly class ReadSeeds
{
    public function __construct(
        private Registry $registry,
        private Files $files,
        private Presences $presences,
        private FindUnmigratedExtensions $findUnmigratedExtensions,
        private Sites $sites,
        private Networks $networks,
    ) {}

    /**
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws DatabaseException
     */
    public function __invoke(SeedSelection $selection): SeedList
    {
        $extensions = $this->registry->extensions();
        $selected   = SelectedSeeds::of($selection, $extensions, $this->files);

        if ([] === $selected->available) {
            return new SeedList([], $selected->refusals);
        }

        $siteId   = $this->sites->servedId();
        $unseeded = UnseededExtensions::among(
            $extensions,
            ($this->findUnmigratedExtensions)($siteId),
        );
        $targets = [
            ...Target::aboveSites($this->networks->servedId()),
            Target::site($siteId),
        ];
        $seeds    = [];
        $refusals = [];

        foreach ($targets as $target) {
            foreach ($selected->activeOn($target, $this->presences) as $id => $files) {
                array_push($seeds, ...$files);

                $reason = $unseeded->reasonFor(
                    $files[0]->extensionId,
                    $target->kind(),
                    $selected->invalid,
                );

                if (null !== $reason) {
                    $refusal = $refusals[$id]
                        ?? Refusal::ofExtension($files[0]->extensionId, $reason);
                    $refusals[$id] = $refusal->holdingBackAlso([$target->kind()]);
                }
            }
        }

        return new SeedList(
            $seeds,
            [...$selected->refusals, ...array_values($refusals)],
        );
    }
}
