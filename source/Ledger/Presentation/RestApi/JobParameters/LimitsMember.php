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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\JobParameters;

use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\DescribedCodec;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\PositiveNumberCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\IntegerCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\NullableCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\ObjectCodec;

/**
 * the limits of each call of a job, a member of the parameters of every kind
 * of job of the ledger that records a run
 *
 * @internal
 */
final readonly class LimitsMember
{
    public const string NAME = 'limits';

    private function __construct() {}

    /**
     * @return DescribedCodec<array<int|string, mixed>>
     */
    public static function codec(): DescribedCodec
    {
        return new DescribedCodec(
            new ObjectCodec([
                'lockWaitSeconds' => new DescribedCodec(
                    new IntegerCodec(0),
                    'how long a call waits for another process to let go'
                        . ' of the lock, 0, the default, for not at all',
                ),
                'timeLimitSeconds' => new DescribedCodec(
                    new NullableCodec(new PositiveNumberCodec()),
                    'how long a call goes on before it starts nothing'
                        . ' further, more than 0; null, the default,'
                        . ' for no limit',
                ),
            ]),
            'the limits of each call of a site, held within those of the'
                . ' process that performs the job: a step a client asks for'
                . ' waits for no lock and lasts no longer than its request',
        );
    }

    /**
     * the member as `codec()` writes it
     *
     * @return array{lockWaitSeconds: int, timeLimitSeconds: float|null}
     */
    public static function write(Limits $limits): array
    {
        return [
            'lockWaitSeconds'  => $limits->lockWaitSeconds,
            'timeLimitSeconds' => $limits->timeLimitSeconds,
        ];
    }

    /**
     * the limits among the members as `codec()` decoded them,
     * those of a call by default where a client names none
     *
     * @param array<int|string, mixed> $members
     */
    public static function read(array $members): Limits
    {
        $limits    = $members[self::NAME] ?? null;
        $limits    = is_array($limits) ? $limits : [];
        $lockWait  = $limits['lockWaitSeconds'] ?? null;
        $timeLimit = $limits['timeLimitSeconds'] ?? null;

        return new Limits(
            is_int($lockWait) ? $lockWait : 0,
            is_float($timeLimit) ? $timeLimit : null,
        );
    }
}
