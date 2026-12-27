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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\HandOver;

use Override;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Reports\HasConclusion;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Reports\Report;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Owner;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;

/**
 * what a hand-over did with the owner the ledger keeps for an extension id:
 * recorded the code that registers it where none was kept, handed the id
 * over from an owner that is gone, found the id already that code's,
 * or refused, which changes nothing
 *
 * @api
 */
final readonly class HandOverReport implements Report
{
    use HasConclusion;

    /**
     * @param Owner|null $previousOwner the owner kept before, null where none
     *                                  was or the hand-over was refused
     * @param Owner|null $owner the owner kept after,
     *                          null where the hand-over was refused
     * @param list<Refusal> $refusals why the hand-over was refused,
     *                                none where it was not
     */
    public function __construct(
        public ExtensionId $extensionId,
        public ?Owner $previousOwner,
        public ?Owner $owner,
        private array $refusals,
    ) {}

    /**
     * the report of a hand-over refused before it changed anything
     *
     * @internal
     */
    public static function refused(
        ExtensionId $extensionId,
        Refusal $refusal,
    ): self {
        return new self($extensionId, null, null, [$refusal]);
    }

    /**
     * whether it recorded or handed over an owner: false where the id
     * already belonged to the code that registers it, or it was refused
     */
    public function hasChangedOwner(): bool
    {
        return null !== $this->owner
            && ! ($this->previousOwner?->equals($this->owner) ?? false);
    }

    /**
     * the owners it recorded or handed over, one or none
     */
    #[Override]
    public function changedCount(): int
    {
        return $this->hasChangedOwner() ? 1 : 0;
    }

    /**
     * none: a hand-over runs no migration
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
     * a hand-over is one write, never cut short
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
