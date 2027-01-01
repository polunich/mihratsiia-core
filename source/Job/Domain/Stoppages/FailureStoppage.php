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

namespace Polunich\Mihratsiia\Core\Job\Domain\Stoppages;

use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * the stoppage of a job whose call of a site failed,
 * or whose answer gave a reason to stop (`StopCause::Failure`)
 */
final readonly class FailureStoppage implements ExplainedStoppage
{
    public StopCause $cause;

    /**
     * @param Reason $reason what failed, or the reason the answer gave
     */
    public function __construct(public Reason $reason)
    {
        $this->cause = StopCause::Failure;
    }
}
