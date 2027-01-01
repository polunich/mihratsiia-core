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

namespace Polunich\Mihratsiia\Core\Seed\Domain\Refusals;

use Polunich\Mihratsiia\Core\Ledger\Domain\Status\UnmigratedExtensions;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * the rule of which extensions have no seed run on a target:
 * one whose tables, or those it builds on, are not as its code expects them,
 * one stopped, and one that runs after either
 *
 * @internal
 */
final readonly class UnseededExtensions
{
    /**
     * @param array<string, Extension> $registered every extension
     *                                             the code registers, by its id
     */
    private function __construct(
        private array $registered,
        private UnmigratedExtensions $unmigrated,
    ) {}

    /**
     * @param list<Extension> $registered every extension the code registers
     */
    public static function among(
        array $registered,
        UnmigratedExtensions $unmigrated,
    ): self {
        $byId = [];

        foreach ($registered as $extension) {
            $byId[$extension->id->value] = $extension;
        }

        return new self($byId, $unmigrated);
    }

    /**
     * @param array<array-key, Reason> $stopped why each extension was stopped
     *                                          on the target or above it,
     *                                          by its id
     *
     * @return Reason|null null where the seeds of the extension may run
     */
    public function reasonFor(
        ExtensionId $id,
        TargetKind $targetKind,
        array $stopped,
    ): ?Reason {
        if (isset($stopped[$id->value])) {
            return $stopped[$id->value];
        }

        $blocking = $this->unmigrated->blocking($id, $targetKind);

        if (null !== $blocking) {
            return UnseededReason::notMigrated($blocking);
        }

        $before = array_find(
            $this->registered[$id->value]->after ?? [],
            fn(ExtensionId $before): bool
                => null !== $this->reasonFor($before, $targetKind, $stopped),
        );

        return null === $before
            ? null
            : UnseededReason::runsAfterUnseeded($before);
    }
}
