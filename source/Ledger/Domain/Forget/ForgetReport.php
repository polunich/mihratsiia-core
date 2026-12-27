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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Forget;

use Override;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Reports\HasConclusion;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Reports\Report;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Owner;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;

/**
 * what a forget did with what the ledger keeps of an extension id: dropped
 * the rows of each of its migrations on the network and on its sites and,
 * where no other network has a row of it, those of the installation
 * and its owner, found nothing to drop, or refused, which changes nothing
 *
 * @api
 */
final readonly class ForgetReport implements Report
{
    use HasConclusion;

    /**
     * @param list<MigrationId> $forgottenMigrationIds the migrations
     *                                                 whose rows it dropped
     * @param Owner|null $forgottenOwner the owner it dropped,
     *                                   null where none was kept,
     *                                   another network has a row
     *                                   of the extension or it was refused
     * @param list<Refusal> $refusals why the forget was refused,
     *                                none where it was not
     */
    public function __construct(
        public ExtensionId $extensionId,
        public array $forgottenMigrationIds,
        public ?Owner $forgottenOwner,
        private array $refusals,
    ) {}

    /**
     * the report of a forget refused before it dropped anything
     *
     * @internal
     */
    public static function refused(
        ExtensionId $extensionId,
        Refusal $refusal,
    ): self {
        return new self($extensionId, [], null, [$refusal]);
    }

    /**
     * the migrations whose rows it dropped, and the owner, one or none
     */
    #[Override]
    public function changedCount(): int
    {
        return count($this->forgottenMigrationIds)
            + (null === $this->forgottenOwner ? 0 : 1);
    }

    /**
     * none: a forget runs no migration
     */
    #[Override]
    public function failedCount(): int
    {
        return 0;
    }

    /**
     * @return list<Refusal>
     */
    #[Override]
    public function refusals(): array
    {
        return $this->refusals;
    }

    /**
     * a forget runs to its end, with no time limit to cut it short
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
