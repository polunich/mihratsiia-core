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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Status;

use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Dependencies\DependencyGraph;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;

/**
 * the extensions whose tables are not as their code expects them
 * on a site or above it: a migrate run refuses them there,
 * or has migrations of theirs to apply
 *
 * @internal
 */
final readonly class UnmigratedExtensions
{
    /**
     * @param array<array-key, TargetKind> $widestKinds by extension id,
     *                                                  the widest kind
     *                                                  of target
     *                                                  each is not migrated on
     * @param array<string, Extension> $registered every extension
     *                                             the code registers,
     *                                             by its id, in run order
     */
    public function __construct(
        private array $widestKinds,
        private array $registered,
        private DependencyGraph $dependencies,
    ) {}

    /**
     * the extension that keeps the tables of the given one from being ready
     * on a target of the kind: itself, one it runs after,
     * directly or through another, or one its migrations need.
     * each counts that is not migrated on the kind or on a wider one,
     * and the one the others build on is told first
     *
     * @return ExtensionId|null null where the tables are ready
     */
    public function blocking(
        ExtensionId $extensionId,
        TargetKind $targetKind,
    ): ?ExtensionId {
        return array_find(
            [
                ...$this->dependencies->neededBy([$extensionId]),
                ...$this->withThoseBefore($extensionId),
            ],
            fn(ExtensionId $id): bool => $this->has($id, $targetKind),
        );
    }

    private function has(ExtensionId $id, TargetKind $targetKind): bool
    {
        $widestKind = $this->widestKinds[$id->value] ?? null;

        return null !== $widestKind
            && $widestKind->depth() <= $targetKind->depth();
    }

    /**
     * the extension and those it runs after, directly or through another.
     * the run order puts each after those, so one pass from its end
     * finds them all
     *
     * @return list<ExtensionId> the given one last
     */
    private function withThoseBefore(ExtensionId $extensionId): array
    {
        $found = [$extensionId->value => $extensionId];

        foreach (
            array_reverse($this->registered, preserve_keys: true) as $id => $extension
        ) {
            if (! isset($found[$id])) {
                continue;
            }

            foreach ($extension->after as $before) {
                $found[$before->value] = $before;
            }
        }

        return array_reverse(array_values($found));
    }
}
