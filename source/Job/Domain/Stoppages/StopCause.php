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

/**
 * why a job stopped before the end.
 * a minor version may add a case, so code outside that matches on one keeps
 * a `default` arm
 *
 * @api
 */
enum StopCause: string
{
    case Operator = 'operator';

    /**
     * another process held the lock, which every other site would meet too
     */
    case LockHeld = 'lock held';

    /**
     * the call of a site failed (`JobSiteState::Failed`),
     * or what its work came to stopped the job
     */
    case Failure = 'failure';

    /**
     * the network of the job is gone, and no process serves a site of it
     */
    case NetworkGone = 'network gone';
}
