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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Refusals;

use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\SelectedExtensions;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Presences;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;

/**
 * gathers, while a status or a run goes from target to target,
 * the kinds of target each refused extension holds migrations back on
 * (`RefusedExtension::holdsBackOn()`), and builds the refusals once it ends
 *
 * @internal
 */
final class HeldBackKinds
{
    /**
     * @var array<
     *     array-key,
     *     array<value-of<TargetKind>, true>,
     * > by extension id, which PHP keeps as an integer where it is of digits
     */
    private array $kinds = [];

    public function __construct(
        private readonly SelectedExtensions $extensions,
        private readonly Presences $presences,
    ) {}

    /**
     * the refused extensions whose rows on the target `visit()` reads:
     * their migrations known, active there, and not found yet to hold
     * the target's kind back
     *
     * @return list<ExtensionId>
     */
    public function unsettled(Target $target): array
    {
        $extensionIds = [];

        foreach ($this->extensions->refused as $id => $refused) {
            if (
                null !== $refused->migrations
                && ! isset($this->kinds[$id][$target->kind()->value])
                && $refused->extension->isActiveOn($target, $this->presences)
            ) {
                $extensionIds[] = $refused->extension->id;
            }
        }

        return $extensionIds;
    }

    /**
     * @param array<string, array<string, Entry>> $rows the rows on the target
     *                                                  of the extensions
     *                                                  `unsettled()` names,
     *                                                  by extension id,
     *                                                  then by migration name
     */
    public function visit(Target $target, array $rows): void
    {
        foreach ($this->extensions->refused as $id => $refused) {
            $holdsBack = $refused->holdsBackOn(
                $target,
                $this->presences,
                $rows[$id] ?? [],
            );

            if ($holdsBack) {
                $this->kinds[$id][$target->kind()->value] = true;
            }
        }
    }

    /**
     * every refused extension, as a run tells them:
     * it refused each, whatever each holds back
     *
     * @return list<Refusal> in the order refused
     */
    public function refusals(): array
    {
        $refusals = [];

        foreach ($this->extensions->refused as $refused) {
            $refusals[] = $refused->refusal(
                $this->kindsOf($refused->extension->id),
            );
        }

        return $refusals;
    }

    /**
     * the refused extensions that hold a migration back on a target visited,
     * as a status tells them: one that holds none back keeps nothing
     * of the status from being applied
     *
     * @return list<Refusal> in the order refused
     */
    public function toldRefusals(): array
    {
        return array_values(
            array_filter(
                $this->refusals(),
                static fn(Refusal $refusal): bool
                    => [] !== $refusal->targetKinds,
            ),
        );
    }

    /**
     * @return list<TargetKind> in the order of the cases
     */
    private function kindsOf(ExtensionId $extensionId): array
    {
        $kinds = $this->kinds[$extensionId->value] ?? [];

        return array_values(
            array_filter(
                TargetKind::cases(),
                static fn(TargetKind $kind): bool
                    => isset($kinds[$kind->value]),
            ),
        );
    }
}
