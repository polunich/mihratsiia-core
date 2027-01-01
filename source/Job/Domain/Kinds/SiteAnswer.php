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

use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * what one answer of a site's process means to its job,
 * as the kind of the job reads it
 */
final readonly class SiteAnswer
{
    /**
     * @param bool $isComplete whether the work on the site is done
     * @param bool $hasProgressed whether the call moved the work on:
     *                            the job calls a site again only
     *                            after a call that did
     * @param Conclusion $conclusion what the answer comes to:
     *                               an error where the work failed,
     *                               a warning where it refused part of it
     * @param Reason|null $stopReason why the job ends with this answer,
     *                                its other sites left as they are,
     *                                null where it goes on
     */
    public function __construct(
        public bool $isComplete,
        public bool $hasProgressed,
        public Conclusion $conclusion,
        public ?Reason $stopReason = null,
    ) {}
}
