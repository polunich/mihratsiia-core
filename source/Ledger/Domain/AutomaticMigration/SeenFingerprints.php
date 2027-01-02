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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\AutomaticMigration;

use DateTimeImmutable;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Fingerprint;

/**
 * the code a site has seen to, each by its fingerprint, and when
 *
 * @internal
 */
final readonly class SeenFingerprints
{
    /**
     * how long code stays seen. a migration may become ready to apply
     * with no change of the code: its condition came to hold,
     * one above the site that it waits for was applied,
     * or the run that was to apply it died. it comes up to this much later.
     * a shorter time would cost more: seeing to the code has a request wait,
     * and may keep a job whose run applied nothing.
     * an hour makes that at most 24 a day for one code
     */
    private const int VALID_SECONDS = 3600;

    /**
     * how many are kept, the latest: a request of a page, one of a script
     * in the admin and a page of an administrator may each see a site
     * with other code, and while a release spreads over the servers
     * of the site, two releases serve it side by side
     */
    private const int MAXIMUM_COUNT = 6;

    /**
     * @param array<string, int> $times by fingerprint, the unix time
     *                                  of when its code was seen,
     *                                  the one seen last first
     */
    public function __construct(
        public array $times = [],
    ) {}

    /**
     * whether the code is still seen. servers of one site
     * may tell slightly different times, so one a little ahead counts
     */
    public function has(Fingerprint $code, DateTimeImmutable $now): bool
    {
        $time = $this->times[$code->value] ?? null;

        return null !== $time
            && abs($now->getTimestamp() - $time) < self::VALID_SECONDS;
    }

    public function with(Fingerprint $code, DateTimeImmutable $now): self
    {
        // the union keeps the first of two times of one code
        $times = [$code->value => $now->getTimestamp()] + $this->times;

        return new self(array_slice($times, 0, self::MAXIMUM_COUNT));
    }
}
