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

namespace Polunich\Mihratsiia\Core\Job\Presentation;

use Polunich\Mihratsiia\Core\Job\Domain\Deletion\DeletionRefusedException;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\ParametersTooLargeException;
use Polunich\Mihratsiia\Core\Job\Domain\NotFoundException;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\JobSite;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\PerformedElsewhereException;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\SiteNotServedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Shared\Presentation\Wordings;

/**
 * a reason in the words of whoever reads it: why a job stopped,
 * why a site of it ended as it did,
 * and what a request of a job was refused for (`ofModule()`);
 * a reason of another module, which a job keeps
 * as its sites and its work tell it, is worded by the wordings of every module
 *
 * @internal
 */
final class Wording
{
    private function __construct() {}

    /**
     * a reason of this module in words, any other by its code and fields
     */
    public static function of(Reason $reason): string
    {
        return new Wordings(
            [QualifiedName::PLATFORM_NAMESPACE => [self::ofModule(...)]],
        )->of(
            $reason,
        );
    }

    /**
     * the words of a reason this module tells, null for any other
     */
    public static function ofModule(Reason $reason): ?string
    {
        return match ($reason->code) {
            NotFoundException::NOT_FOUND => sprintf(
                /* translators: %d: the id of a job */
                __('job %d was not found', 'mihratsiia-core'),
                $reason->number('job'),
            ),
            ParametersTooLargeException::TOO_LARGE => sprintf(
                /* translators: 1: how many bytes the parameters take,
                 * 2: how many bytes a job keeps of them */
                __(
                    'the parameters of the job take %1$d bytes as a job keeps them, past the %2$d a job keeps; narrow what the job is asked',
                    'mihratsiia-core',
                ),
                $reason->number('sizeBytes'),
                $reason->number('capacityBytes'),
            ),
            DeletionRefusedException::UNDER_WAY => sprintf(
                /* translators: 1: the id of a job, 2: a number of seconds */
                __(
                    'a step of job %1$d may still be under way: a process performs the job, or a step of it was under way in the last %2$d seconds; stop it if it runs, and retry once no step touched it for %2$d seconds',
                    'mihratsiia-core',
                ),
                $reason->number('job'),
                $reason->number('seconds'),
            ),
            PerformedElsewhereException::PERFORMED => sprintf(
                /* translators: %d: the id of a job */
                __(
                    'another process performs job %d; retry once it lets go',
                    'mihratsiia-core',
                ),
                $reason->number('job'),
            ),
            PerformedElsewhereException::STEP_UNDER_WAY => sprintf(
                /* translators: 1: the id of a job, 2: a number of seconds */
                __(
                    'a step of job %1$d is under way in another process; retry once it ended, after %2$d seconds at the latest',
                    'mihratsiia-core',
                ),
                $reason->number('job'),
                $reason->number('seconds'),
            ),
            JobSite::NEVER_ENDED => __(
                'its last call never ended',
                'mihratsiia-core',
            ),
            JobSite::NO_PROGRESS => __(
                'its last call reached the time limit without moving the work on; start the job again, with a longer time limit if that repeats',
                'mihratsiia-core',
            ),
            JobSite::CALLED_ONCE => __(
                'its call reached the time limit before the work was done; start the job again to go on',
                'mihratsiia-core',
            ),
            SiteNotServedException::STOPPED => sprintf(
                /* translators: %d: the id of a job */
                __(
                    'the operator stopped job %d before it served the site',
                    'mihratsiia-core',
                ),
                $reason->number('job'),
            ),
            SiteNotServedException::NETWORK_GONE => sprintf(
                /* translators: %d: the id of a network of sites */
                __('the installation no longer has network %d', 'mihratsiia-core'),
                $reason->number('network'),
            ),
            default => null,
        };
    }
}
