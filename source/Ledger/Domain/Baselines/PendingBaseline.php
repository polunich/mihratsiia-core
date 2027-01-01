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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Baselines;

use Polunich\Mihratsiia\Core\Migration\Domain\Baselines\BaselineEntry;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * what the baseline of an extension gave
 * while it stands in for the extension's ledger rows, read once:
 * its entries, or why it could not be read. the code of an author
 * declares every entry; a history table each site has is read for one site,
 * so its entries of sites are those of that site alone
 *
 * @internal
 */
final readonly class PendingBaseline
{
    /**
     * @param list<BaselineEntry> $entries in the order declared
     * @param string|null $failure what the code of the baseline threw
     *                             or why its table could not be read,
     *                             null where it could be read
     * @param SiteId|null $siteId the one site its entries of sites are of,
     *                            null where they are of every site
     */
    private function __construct(
        public array $entries,
        public ?string $failure,
        public ?SiteId $siteId,
    ) {}

    /**
     * @param list<BaselineEntry> $entries
     * @param SiteId|null $siteId as the constructor takes it
     */
    public static function declaring(
        array $entries,
        ?SiteId $siteId = null,
    ): self {
        return new self($entries, null, $siteId);
    }

    public static function unreadable(string $failure): self
    {
        return new self([], $failure, null);
    }

    /**
     * what a check keeps of the baseline, enough for any process to read
     * where the extension stands above the sites and whether what its baseline
     * declares still matches its files: the entries of the installation
     * and those of the network, one for each migration in the order
     * of the names, then, of the entries of the sites, one for each migration
     * and checksum they declare, that of the lowest site, without its time.
     * of two entries of one migration on one target
     * the one declared last counts, as the ledger takes it.
     * what is kept tells which migrations the sites declare
     * and with which checksums, not what one site declares:
     * it names no site it was read for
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
            null,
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
            $this->siteId,
        );
    }

    /**
     * the baseline as lines, the same for two that declare the same:
     * of one that could not be read that alone, not what was thrown,
     * which may differ from site to site; of an entry of a site
     * the migration and the checksum, not the site kept with it
     *
     * @return list<string>
     */
    public function facts(): array
    {
        return [
            null === $this->failure ? 'baseline' : 'baseline unreadable',
            ...array_map(self::fact(...), $this->entries),
        ];
    }

    private static function fact(BaselineEntry $entry): string
    {
        $kind = $entry->target->kind();
        $fact = implode(' ', [
            'baseline',
            $kind->value,
            'entry',
            $entry->migrationName->value,
            $entry->checksum->value ?? '-',
        ]);

        return TargetKind::Site === $kind
            ? $fact
            : $fact . ' ' . ($entry->applicationTime?->getTimestamp() ?? '-');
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
