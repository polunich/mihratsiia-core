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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\JobKinds;

use Override;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Kind;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\SiteAnswer;
use Polunich\Mihratsiia\Core\Ledger\Domain\Check\CheckParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummary;

/**
 * a check of every site the job covers: its process reads every migration
 * of the site and keeps the counts in the site's status summary
 *
 * @implements Kind<StatusSummary>
 */
final readonly class CheckJobKind implements Kind
{
    #[Override]
    public function name(): string
    {
        return CheckParameters::KIND;
    }

    /**
     * several at a time: a check reads and takes no lock,
     * so its sites do not wait for each other. two of them:
     * a site holds two processes of the web server, its own
     * and that of the request that waits for it, so two sites hold four
     * of the five that php-fpm runs at most where nobody set another number
     * (`pm.max_children`), and one is left to every other request
     */
    #[Override]
    public function concurrency(): int
    {
        return 2;
    }

    #[Override]
    public function answerClass(): string
    {
        return StatusSummary::class;
    }

    /**
     * a check is done once its site answered, and changes,
     * fails and refuses nothing the job counts
     */
    #[Override]
    public function answered(object $answer): SiteAnswer
    {
        return new SiteAnswer(
            isComplete: true,
            hasProgressed: true,
            conclusion: Conclusion::Success,
        );
    }
}
