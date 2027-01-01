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

namespace Polunich\Mihratsiia\Core\Job\Presentation\PublicApi;

use Polunich\Mihratsiia\Core\Job\Domain\Job;

/**
 * a job performed on the site of this process, as its last step left it,
 * and what the process answered in that step
 *
 * @internal
 *
 * @template-covariant A of object
 */
final readonly class AnsweredJob
{
    /**
     * @param A $answer
     */
    public function __construct(
        public Job $job,
        public object $answer,
    ) {}
}
