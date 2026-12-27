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

namespace Polunich\Mihratsiia\Core\Job\Domain\Sites;

use Polunich\Mihratsiia\Core\Job\Domain\Job;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\ExplainedStoppage;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\NetworkGoneStoppage;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\OperatorStoppage;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Site\Domain\UnreachedException;
use RuntimeException;

/**
 * a job of one site ended without serving it: no process of the site served it,
 * the job stopped first, or the site is gone. the reason is the one of the site
 * or of the job, one of those below where neither has one,
 * or `UnreachedException::SITE_NOT_FOUND` for a site the network has not
 *
 * @api
 */
final class SiteNotServedException extends RuntimeException implements Explained
{
    /**
     * the operator of the job stopped it before it served the site: `job`
     */
    public const string STOPPED = QualifiedName::PLATFORM_NAMESPACE
        . '/job stopped by its operator';

    /**
     * the installation no longer has the network: `network`, its id
     */
    public const string NETWORK_GONE = QualifiedName::PLATFORM_NAMESPACE
        . '/network gone';

    private function __construct(
        public readonly Reason $reason,
        string $message,
    ) {
        parent::__construct($message);
    }

    /**
     * @internal
     *
     * @param Reason|null $siteReason why the site the job reached
     *                                was not served, null where it reached none
     */
    public static function inJob(
        Job $job,
        SiteId $siteId,
        ?Reason $siteReason,
    ): self {
        $reason = $siteReason ?? self::jobReason($job, $siteId);

        return new self(
            $reason,
            sprintf(
                'job %d ended without serving site %d: %s',
                $job->id->value,
                $siteId->value,
                $reason->summary(),
            ),
        );
    }

    /**
     * why the job did not serve the site where the site tells nothing:
     * why the job stopped, or the site was gone where it did not stop
     */
    private static function jobReason(Job $job, SiteId $siteId): Reason
    {
        $stoppage = $job->stoppage;

        if ($stoppage instanceof ExplainedStoppage) {
            return $stoppage->reason;
        }

        if ($stoppage instanceof OperatorStoppage) {
            return new Reason(self::STOPPED, ['job' => $job->id->value]);
        }

        if ($stoppage instanceof NetworkGoneStoppage) {
            return new Reason(
                self::NETWORK_GONE,
                ['network' => $job->networkId->value],
            );
        }

        return new Reason(
            UnreachedException::SITE_NOT_FOUND,
            ['site' => $siteId->value],
        );
    }
}
