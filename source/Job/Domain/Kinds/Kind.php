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

namespace Polunich\Mihratsiia\Core\Job\Domain\Kinds;

/**
 * a kind of job a module adds: the work its calls ask of each site,
 * and what an answer of that work means to the job; the platform steps the job,
 * and keeps where each site stands and what it came to
 *
 * @template A of object the answer a site's process gives the call of a job
 *                       of the kind
 */
interface Kind
{
    /**
     * the word a job of the kind is kept and told by, each kind's own
     */
    public function name(): string;

    /**
     * how many sites a job of the kind serves at a time:
     * one where its work takes the lock of the network
     */
    public function concurrency(): int;

    /**
     * @return class-string<A> what a site's process answers
     *                         the call of a job of the kind,
     *                         as the call tells it (`Call::answerClass()`)
     */
    public function answerClass(): string;

    /**
     * what the answer of a site's process means to the job:
     * whether the work on the site is done, and what the answer comes to
     *
     * @param A $answer
     */
    public function answered(object $answer): SiteAnswer;
}
