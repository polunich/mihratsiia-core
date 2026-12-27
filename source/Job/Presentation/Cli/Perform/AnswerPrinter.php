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

namespace Polunich\Mihratsiia\Core\Job\Presentation\Cli\Perform;

use Polunich\Mihratsiia\Core\Job\Domain\Job;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;

/**
 * what a command prints of the job it performs:
 * each answer of a site's process as it comes,
 * and what the job came to once it ended.
 * a command makes one for each job,
 * so it may keep what the answers held for the line the job ends with
 *
 * @template A of object
 */
interface AnswerPrinter
{
    /**
     * @param A $answer
     *
     * @throws DatabaseException
     */
    public function print(object $answer): void;

    /**
     * what the job came to, in one line, as the module of its kind tells it
     */
    public function summary(Job $job): string;
}
