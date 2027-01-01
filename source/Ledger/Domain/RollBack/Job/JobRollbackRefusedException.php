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

// the message of an exception is plain text, which escaping as HTML would alter
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

namespace Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job;

use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use RuntimeException;

/**
 * a rollback of a whole job refused before the next job of it started
 *
 * @api
 */
final class JobRollbackRefusedException extends RuntimeException implements
    Explained
{
    /**
     * the job did not end: performed on, it would apply again
     * what the rollback undid. `job`
     */
    public const string NOT_ENDED = Area::NAMESPACE_NAME
        . '/job to roll back not ended';

    /**
     * what is left of the job cannot be undone whole: `job`, `refusalCount`,
     * the refusals of its plan, and `unreachedSiteCount`, the sites whose part
     * of the plan could not be read
     */
    public const string HELD_BACK = Area::NAMESPACE_NAME
        . '/job to roll back held back';

    /**
     * @param JobRollbackPlan|null $plan what holds the rollback back;
     *                                   null where the job did not end
     */
    private function __construct(
        public readonly Reason $reason,
        public readonly ?JobRollbackPlan $plan = null,
    ) {
        parent::__construct($reason->summary());
    }

    /**
     * @internal
     */
    public static function notEnded(JobId $jobId): self
    {
        return new self(new Reason(self::NOT_ENDED, ['job' => $jobId->value]));
    }

    /**
     * @internal
     */
    public static function heldBack(JobId $jobId, JobRollbackPlan $plan): self
    {
        return new self(
            new Reason(self::HELD_BACK, [
                'job'                => $jobId->value,
                'refusalCount'       => count($plan->refusals()),
                'unreachedSiteCount' => count($plan->unreachedReasons),
            ]),
            $plan,
        );
    }
}
