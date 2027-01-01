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

namespace Polunich\Mihratsiia\Core\Seed\Domain\Outcomes;

/**
 * where one seed stands on one target in a job. it is how far the job went,
 * not whether the target holds what the seed writes:
 * another job runs the seed again. a minor version may add a case,
 * so code outside that matches on one keeps a `default` arm
 *
 * @api
 */
enum State: string
{
    /**
     * running; found so under the lock, its call died,
     * and the next call of the job goes on with the seed
     */
    case Running = 'running';
    /**
     * a `Batched` seed stopped by the time limit;
     * the next call of the job goes on at its cursor
     */
    case Paused    = 'paused';
    case Completed = 'completed';
    /**
     * the seed threw, or a query it sent failed;
     * the job does not try it again
     */
    case Failed = 'failed';

    /**
     * whether a call of the job has the seed left to run
     *
     * @internal
     */
    public function isLeft(): bool
    {
        return self::Running === $this || self::Paused === $this;
    }
}
