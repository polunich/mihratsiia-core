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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Repair;

use Override;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Reports\HasConclusion;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Reports\Report;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;

/**
 * what a repair changed, and what it refused
 *
 * @api
 */
final readonly class RepairReport implements Report
{
    use HasConclusion;

    /**
     * @param list<MigrationId> $realignedMigrationIds migrations
     *                                                 whose checksum now
     *                                                 matches the edited file
     * @param list<MigrationId> $deletedMigrationIds migrations whose file
     *                                               is gone, now marked deleted
     * @param list<ForgottenTarget> $forgottenTargets the sites and networks
     *                                                that no longer exist,
     *                                                whose rows it dropped
     * @param list<Refusal> $refusals the extensions refused,
     *                                as the status tells them,
     *                                and invalid migrations
     *                                whose files are unreadable
     */
    public function __construct(
        public array $realignedMigrationIds,
        public array $deletedMigrationIds,
        public array $forgottenTargets,
        private array $refusals,
    ) {}

    /**
     * the migrations it realigned or marked deleted, and those it forgot,
     * each once for every site or network that no longer exists
     */
    #[Override]
    public function changedCount(): int
    {
        $forgottenCounts = array_map(
            static fn(ForgottenTarget $forgotten): int
                => $forgotten->migrationCount,
            $this->forgottenTargets,
        );

        return count($this->realignedMigrationIds)
            + count($this->deletedMigrationIds)
            + array_sum($forgottenCounts);
    }

    /**
     * none: a repair runs no migration
     */
    #[Override]
    public function failedCount(): int
    {
        return 0;
    }

    /**
     * the extensions it refused, and the invalid migrations whose files
     * it could not read
     *
     * @return list<Refusal>
     */
    #[Override]
    public function refusals(): array
    {
        return $this->refusals;
    }

    /**
     * a repair ignores the time limit, so it is never cut short
     */
    #[Override]
    public function isComplete(): bool
    {
        return true;
    }

    #[Override]
    public function hasProgressed(): bool
    {
        return $this->changedCount() > 0;
    }
}
