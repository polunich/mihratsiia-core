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

namespace Polunich\Mihratsiia\Core\Migration\Presentation\RestApi;

use Closure;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\EnumCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\ListCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\ObjectCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\StringCodec;

/**
 * @internal refusals as the REST API writes them,
 *           `[{"subject": ..., "reason": ..., "targetKinds": [...]}]`:
 *           the one form of them in the contract, each reason worded
 *           for whoever reads the response by the wording of the module
 *           that answers, which knows every reason below it
 */
final class Refusals
{
    private function __construct() {}

    /**
     * @return ListCodec<array<int|string, mixed>>
     */
    public static function codec(): ListCodec
    {
        return new ListCodec(
            new ObjectCodec(
                [
                    'subject'     => new StringCodec(),
                    'reason'      => new StringCodec(),
                    'targetKinds' => self::targetKindsCodec(),
                ],
                ['subject', 'reason', 'targetKinds'],
            ),
        );
    }

    /**
     * the kinds of target a refusal holds migrations back on
     *
     * @return ListCodec<TargetKind>
     */
    public static function targetKindsCodec(): ListCodec
    {
        return new ListCodec(new EnumCodec(TargetKind::class));
    }

    /**
     * @param list<Refusal> $refusals
     * @param Closure(Reason): string $wording
     *
     * @return list<array{
     *     subject: string,
     *     reason: string,
     *     targetKinds: list<TargetKind>,
     * }>
     */
    public static function worded(array $refusals, Closure $wording): array
    {
        return array_map(
            static fn(Refusal $refusal): array
                => self::wordedRefusal($refusal, $wording),
            $refusals,
        );
    }

    /**
     * @param Closure(Reason): string $wording
     *
     * @return array{
     *     subject: string,
     *     reason: string,
     *     targetKinds: list<TargetKind>,
     * }
     */
    private static function wordedRefusal(
        Refusal $refusal,
        Closure $wording,
    ): array {
        return [
            'subject'     => $refusal->subject,
            'reason'      => $wording($refusal->reason),
            'targetKinds' => $refusal->targetKinds,
        ];
    }
}
