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

namespace Polunich\Mihratsiia\Core\Job\Domain\Sites;

/**
 * where a site stands in a job.
 * a minor version may add a case, so code outside that matches on one keeps
 * a `default` arm
 *
 * @api
 */
enum JobSiteState: string
{
    /**
     * claimed and served, or told to be served again
     */
    case Running = 'running';

    case Completed = 'completed';

    /**
     * its work was not done as its last call ended, and the job does not call
     * it again, or that call never ended
     */
    case Incomplete = 'incomplete';

    /**
     * no process of the site served the call
     */
    case Unreached = 'unreached';

    /**
     * its call failed, otherwise than by a held lock or by no process serving
     * it, which stopped the job
     */
    case Failed = 'failed';
}
