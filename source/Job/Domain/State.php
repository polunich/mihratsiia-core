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

namespace Polunich\Mihratsiia\Core\Job\Domain;

/**
 * where a job stands; a row records it running, completed or stopped,
 * and abandoned is never recorded but read as the job is read.
 * a minor version may add a case, so code outside that matches on one keeps
 * a `default` arm
 *
 * @api
 */
enum State: string
{
    case Running = 'running';

    /**
     * every site of the job was served
     */
    case Completed = 'completed';

    /**
     * it stopped before the end, for the cause it keeps (`Stoppage`)
     */
    case Stopped = 'stopped';

    /**
     * left running, but no process holds its lock and no step of it recorded
     * anything for a while: whoever performed it is gone or fell silent.
     * a process that performs it again takes it up where it was left
     */
    case Abandoned = 'abandoned';
}
