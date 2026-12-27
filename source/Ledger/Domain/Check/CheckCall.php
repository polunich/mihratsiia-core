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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Check;

use Override;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummary;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Site\Domain\Call;

/**
 * reads every extension on the site of the process that serves it
 * and keeps the counts the network lists;
 * it records no run and waits for no lock, so it carries nothing
 *
 * @implements Call<StatusSummary>
 */
final readonly class CheckCall implements Call
{
    public const string KIND = Area::NAMESPACE_NAME . '/check';

    #[Override]
    public function kind(): string
    {
        return self::KIND;
    }

    #[Override]
    public function answerClass(): string
    {
        return StatusSummary::class;
    }

    #[Override]
    public function narrowedTo(Limits $bound): static
    {
        return $this;
    }
}
