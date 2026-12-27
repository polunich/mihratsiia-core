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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Entries;

use Polunich\Mihratsiia\Core\Migration\Domain\Baselines\BaselineEntry;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;

/**
 * what the baseline of an extension gave
 * while it stands in for the extension's ledger rows, read once:
 * its entries as the author's code declares them, or what that code threw
 *
 * @internal
 */
final readonly class PendingBaseline
{
    /**
     * @param list<BaselineEntry> $entries in the order declared
     * @param string|null $failure what the code of the baseline threw,
     *                             null where it could be read
     */
    private function __construct(
        public array $entries,
        public ?string $failure,
    ) {}

    /**
     * @param list<BaselineEntry> $entries
     */
    public static function declaring(array $entries): self
    {
        return new self($entries, null);
    }

    public static function unreadable(string $failure): self
    {
        return new self([], $failure);
    }

    /**
     * what a check keeps of the baseline, enough for any process to read
     * where the extension stands above the sites and whether what its baseline
     * declares still matches its files: the entries of the installation
     * and those of the network, one for each migration in the order
     * of the names, then, of the entries of the sites, one for each migration
     * and checksum they declare, that of the lowest site, without its time.
     * of two entries of one migration on one target
     * the one declared last counts, as the ledger takes it
     */
    public function kept(): self
    {
        $aboveSites = [];
        $ofSites    = [];

        foreach ($this->entries as $entry) {
            $name = $entry->migrationName->value;

            if ($entry->target->isSite()) {
                $ofSites[$entry->target->siteId->value][$name] = $entry;
            } else {
                $aboveSites[$entry->target->kind()->value][$name] = $entry;
            }
        }

        $kept = [];

        foreach (TargetKind::aboveSites() as $kind) {
            $ofKind = $aboveSites[$kind->value] ?? [];

            ksort($ofKind, SORT_STRING);

            $kept = [...$kept, ...array_values($ofKind)];
        }

        ksort($ofSites, SORT_NUMERIC);

        return new self(
            [...$kept, ...self::distinct($ofSites)],
            $this->failure,
        );
    }

    /**
     * whether it declares a migration as applied to the installation
     */
    public function declaresInstallation(): bool
    {
        return array_any(
            $this->entries,
            static fn(BaselineEntry $entry): bool
                => TargetKind::Installation === $entry->target->kind(),
        );
    }

    /**
     * the same without the entries of the installation
     */
    public function withoutInstallation(): self
    {
        return new self(
            array_values(
                array_filter(
                    $this->entries,
                    static fn(BaselineEntry $entry): bool
                        => TargetKind::Installation !== $entry->target->kind(),
                ),
            ),
            $this->failure,
        );
    }

    /**
     * @param array<int, array<string, BaselineEntry>> $ofSites by site id,
     *                                                          lowest first,
     *                                                          then by name
     *
     * @return list<BaselineEntry> in the order of the names,
     *                             then of the checksums
     */
    private static function distinct(array $ofSites): array
    {
        $distinct = [];

        foreach ($ofSites as $entries) {
            foreach ($entries as $name => $entry) {
                $checksum = $entry->checksum->value ?? '';
                $distinct[$name][$checksum] ??= new BaselineEntry(
                    $name,
                    $entry->target,
                    $entry->checksum?->value,
                );
            }
        }

        ksort($distinct, SORT_STRING);

        $kept = [];

        foreach ($distinct as $byChecksum) {
            ksort($byChecksum, SORT_STRING);

            $kept = [...$kept, ...array_values($byChecksum)];
        }

        return $kept;
    }
}
