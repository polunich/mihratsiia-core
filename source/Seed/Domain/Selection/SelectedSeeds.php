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

namespace Polunich\Mihratsiia\Core\Seed\Domain\Selection;

use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Presences;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Files;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Seed\Domain\Files\AvailableSeeds;
use Polunich\Mihratsiia\Core\Seed\Domain\Files\InvalidSeedFileException;
use Polunich\Mihratsiia\Core\Seed\Domain\Files\SeedFile;
use Polunich\Mihratsiia\Core\Seed\Domain\Identity\SeedId;
use Polunich\Mihratsiia\Core\Seed\Domain\Refusals\UnseededReason;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * the seeds a selection takes of the extensions of a process.
 * an extension named that the process does not register is passed over:
 * another site of the job registers it
 *
 * @internal
 */
final readonly class SelectedSeeds
{
    /**
     * @param array<array-key, AvailableSeeds> $available by extension id,
     *                                                    in run order
     * @param array<array-key, Reason> $invalid by extension id,
     *                                          why its files
     *                                          cannot take part
     * @param list<Refusal> $refusals the extensions of which the selection
     *                                takes no seed on any target, and why,
     *                                those of invalid files among them
     */
    private function __construct(
        public array $available,
        public array $invalid,
        public array $refusals,
    ) {}

    /**
     * @param list<Extension> $extensions in run order
     */
    public static function of(
        SeedSelection $selection,
        array $extensions,
        Files $files,
    ): self {
        $available = [];
        $invalid   = [];
        $refusals  = [];

        foreach ($extensions as $extension) {
            if (! $selection->includes($extension->id)) {
                continue;
            }

            $id          = $extension->id->value;
            $targetKinds = $extension->declarations->seeds->targetKinds();

            if ([] === $targetKinds) {
                if ($selection->namesExtensions()) {
                    $refusals[] = Refusal::ofExtension(
                        $extension->id,
                        UnseededReason::noSeeds($extension->id),
                    );
                }

                continue;
            }

            try {
                $seeds = AvailableSeeds::of($extension, $files);
            } catch (InvalidSeedFileException $exception) {
                $invalid[$id] = $exception->reason;
                $refusals[]   = Refusal::ofExtension(
                    $extension->id,
                    $exception->reason,
                    $targetKinds,
                );

                continue;
            }

            $name = $selection->seedName;

            if (null === $name) {
                $available[$id] = $seeds;

                continue;
            }

            $seed = $seeds->only($name);

            if (null === $seed) {
                $refusals[] = Refusal::ofExtension(
                    $extension->id,
                    UnseededReason::seedNotFound(
                        new SeedId($extension->id, $name),
                    ),
                );
            } else {
                $available[$id] = $seed;
            }
        }

        return new self($available, $invalid, $refusals);
    }

    /**
     * the seeds for the target of the extensions active there
     *
     * @return array<array-key, non-empty-list<SeedFile>> by extension id,
     *                                                    in run order,
     *                                                    those of each by name
     */
    public function activeOn(Target $target, Presences $presences): array
    {
        $active = [];

        foreach ($this->available as $id => $seeds) {
            $files = $seeds->files($target->kind());

            if (
                [] !== $files
                && $seeds->extension->isActiveOn($target, $presences)
            ) {
                $active[$id] = $files;
            }
        }

        return $active;
    }
}
