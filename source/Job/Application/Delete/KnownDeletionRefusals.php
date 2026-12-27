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

namespace Polunich\Mihratsiia\Core\Job\Application\Delete;

use Override;
use Polunich\Mihratsiia\Core\Job\Domain\Deletion\DeletionRefusals;

/**
 * why jobs must stay, as every module that keeps rows naming them knows,
 * the reasons of each in the order the modules were added
 *
 * @internal
 */
final class KnownDeletionRefusals implements DeletionRefusals
{
    /**
     * @var list<DeletionRefusals>
     */
    private array $refusals = [];

    public function add(DeletionRefusals $refusals): void
    {
        $this->refusals[] = $refusals;
    }

    #[Override]
    public function of(array $jobIds): array
    {
        $reasons = [];

        foreach ($this->refusals as $refusals) {
            $reasons = [...$reasons, ...$refusals->of($jobIds)];
        }

        return $reasons;
    }
}
