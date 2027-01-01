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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Runs;

use Closure;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\NumberIdCodec;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\PairIdCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\IntegerCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\SegmentCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Attribute;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ResourceType;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Operation\OperationKind;

/**
 * @internal what the runs of a job came to, on every site of it or on one
 */
final class JobCountsTypes
{
    /**
     * the descriptions of the counts, of one run and of the runs of a job
     */
    public const string CHANGED
        = 'what was changed: the migrations applied by a migrate run,'
        . ' realigned, marked deleted or forgotten by a repair,'
        . ' undone by a rollback'
        . ' or forgotten by a forget, and the owner a hand-over recorded or'
        . ' handed over, or a forget dropped';

    public const string FAILED
        = 'the migrations that failed, or whose undoing did';

    public const string REFUSED
        = 'the extensions and migrations refused';

    private function __construct() {}

    /**
     * what the runs of each job came to, summed over its sites,
     * read through the relationship `migrationCounts` of the job alone
     */
    public static function jobCounts(): ResourceType
    {
        return self::countsType(
            'migrationJobCounts',
            new NumberIdCodec(),
            static fn(JobCountsResource $resource): string
                => (string) $resource->jobId->value,
        )
            ->description(
                'what the runs of one job came to,'
                    . ' summed over its sites; read below the job,'
                    . ' through its relationship `migrationCounts`',
            );
    }

    /**
     * what the runs of a job came to on each site of it, read
     * through the relationship `migrationCounts` of the site of the job alone
     */
    public static function jobSiteCounts(): ResourceType
    {
        return self::countsType(
            'migrationJobSiteCounts',
            new PairIdCodec(),
            self::jobSiteCountsId(...),
        )
            ->description(
                'what the runs of one job came to'
                    . ' on one site of it; read below the site of the job,'
                    . ' through its relationship `migrationCounts`',
            );
    }

    /**
     * the job and the site of the counts (`PairIdCodec`)
     */
    private static function jobSiteCountsId(JobCountsResource $resource): string
    {
        return PairIdCodec::of(
            $resource->jobId->value,
            $resource->siteId->value ?? 0,
        );
    }

    /**
     * @param Closure(JobCountsResource): string $id
     */
    private static function countsType(
        string $name,
        SegmentCodec $idCodec,
        Closure $id,
    ): ResourceType {
        $count = new IntegerCodec(0);

        return ResourceType::make($name)
            ->id($idCodec, $id)
            ->except(
                OperationKind::FetchCollection,
                OperationKind::FetchResource,
            )
            ->attribute(Attribute::make('changedCount', $count)
                ->accessor(
                    static fn(JobCountsResource $resource): int
                        => $resource->counts->changedCount,
                )
                ->description(self::CHANGED))
            ->attribute(Attribute::make('failedCount', $count)
                ->accessor(
                    static fn(JobCountsResource $resource): int
                        => $resource->counts->failedCount,
                )
                ->description(self::FAILED))
            ->attribute(Attribute::make('refusalCount', $count)
                ->accessor(
                    static fn(JobCountsResource $resource): int
                        => $resource->counts->refusalCount,
                )
                ->description(self::REFUSED));
    }
}
