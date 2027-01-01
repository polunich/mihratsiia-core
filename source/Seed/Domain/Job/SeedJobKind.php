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

namespace Polunich\Mihratsiia\Core\Seed\Domain\Job;

use Override;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Kind;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\SiteAnswer;

/**
 * the kind of job that runs seeds
 *
 * @implements Kind<SeedReport>
 */
final readonly class SeedJobKind implements Kind
{
    #[Override]
    public function name(): string
    {
        return SeedParameters::KIND;
    }

    /**
     * one at a time: a call takes the lock of the network,
     * which a second site would wait for
     */
    #[Override]
    public function concurrency(): int
    {
        return 1;
    }

    #[Override]
    public function answerClass(): string
    {
        return SeedReport::class;
    }

    #[Override]
    public function answered(object $answer): SiteAnswer
    {
        return new SiteAnswer(
            isComplete: $answer->isComplete,
            hasProgressed: $answer->hasProgressed(),
            conclusion: $answer->conclusion(),
        );
    }
}
