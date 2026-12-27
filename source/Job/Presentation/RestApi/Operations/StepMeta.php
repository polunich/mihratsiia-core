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

namespace Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Operations;

use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\JobSiteState;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\Policy;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\Step;
use Polunich\Mihratsiia\Core\Job\Domain\State;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\DescribedCodec;
use Polunich\Mihratsiia\Core\Shared\Presentation\Wordings;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\BooleanCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\EnumCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\IntegerCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\NullableCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\ObjectCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\StringCodec;

/**
 * @internal the meta a step of a job answers:
 *           each codec beside the function that fills it,
 *           so the contract and the response come from one place.
 *           the step tells where the site and the job stand; what the work
 *           did on the site is read below the job and the site of it,
 *           through the relationships of the modules
 */
final class StepMeta
{
    private const array ANSWER = [
        'siteId',
        'siteState',
        'siteConclusion',
        'callsAgain',
        'hasSitesLeft',
        'reason',
        'state',
        'conclusion',
        'siteCount',
        'completedCount',
        'unreachedCount',
        'incompleteCount',
        'finishedCount',
    ];

    private function __construct() {}

    public static function response(): ObjectCodec
    {
        $count = new IntegerCodec(0);

        return new ObjectCodec(
            [
                'siteId' => new DescribedCodec(
                    new NullableCodec(new IntegerCodec(SiteId::MINIMUM)),
                    'the site the step served,'
                        . ' null where none was free to serve',
                ),
                'siteState' => new NullableCodec(
                    new EnumCodec(JobSiteState::class),
                ),
                'siteConclusion' => new NullableCodec(
                    new EnumCodec(Conclusion::class),
                ),
                'callsAgain' => new DescribedCodec(
                    new BooleanCodec(),
                    'true where the work on the site was not done:'
                        . ' a later step calls the site again',
                ),
                'hasSitesLeft' => new DescribedCodec(
                    new BooleanCodec(),
                    'true while a site of the job is'
                        . ' still to be served or called again',
                ),
                'reason' => new DescribedCodec(
                    new NullableCodec(new StringCodec()),
                    'why no process of the site served the call, why the'
                        . ' site was left incomplete, or why the job stopped,'
                        . ' in the locale of the request',
                ),
                'state'           => new EnumCodec(State::class),
                'conclusion'      => new EnumCodec(Conclusion::class),
                'siteCount'       => $count,
                'completedCount'  => $count,
                'unreachedCount'  => $count,
                'incompleteCount' => $count,
                'finishedCount'   => new DescribedCodec(
                    $count,
                    'the sites whose last call ended them: completed,'
                        . ' not reached, left incomplete or failed;'
                        . ' a site to be called again is not',
                ),
            ],
            self::ANSWER,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function of(Step $step, Wordings $wordings): array
    {
        $job = $step->job;

        return [
            'siteId'         => $step->siteId?->value,
            'siteState'      => $step->siteState,
            'siteConclusion' => $step->siteConclusion,
            'callsAgain'     => $step->callsAgain(),
            'hasSitesLeft'   => $step->hasSitesLeft,
            'reason'         => null === $step->reason
                ? null
                : $wordings->of($step->reason),
            'state'           => $job->state,
            'conclusion'      => Policy::jobConclusion($job),
            'siteCount'       => $job->siteCount,
            'completedCount'  => $job->totals->completedCount,
            'unreachedCount'  => $job->totals->unreachedCount,
            'incompleteCount' => $job->totals->incompleteCount,
            'finishedCount'   => $job->totals->finishedCount,
        ];
    }
}
