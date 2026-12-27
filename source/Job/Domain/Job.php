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

namespace Polunich\Mihratsiia\Core\Job\Domain;

use DateTimeImmutable;
use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Parameters;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\Stoppage;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\NetworkId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * one recorded job:
 * what one person or the core asked for over one or more sites,
 * with who asked, what it covers, where it stands, and what its sites came to
 */
final readonly class Job
{
    /**
     * @param NetworkId $networkId the network whose sites it runs over
     * @param DateTimeImmutable $activityTime the latest moment the job
     *                                        or a site of it recorded
     * @param SiteId|null $claimedSiteId the last site a step claimed,
     *                                   null before the first
     * @param Stoppage|null $stoppage why it stopped,
     *                                which a stopped job alone keeps
     * @param Parameters<object> $parameters
     * @param Counts $totals what the rows of its sites came to
     */
    public function __construct(
        public JobId $id,
        public NetworkId $networkId,
        public Origin $origin,
        public Parameters $parameters,
        public int $siteCount,
        public State $state,
        public ?Stoppage $stoppage,
        public DateTimeImmutable $startTime,
        public DateTimeImmutable $activityTime,
        public ?DateTimeImmutable $finishTime,
        public ?SiteId $claimedSiteId,
        public Counts $totals,
    ) {
        if ((State::Stopped === $state) !== (null !== $stoppage)) {
            throw new InvalidArgumentException(
                sprintf(
                    'a job keeps why it stopped when stopped and only then, job %d is %s and keeps %s',
                    $id->value,
                    $state->value,
                    $stoppage?->cause->value ?? 'none',
                ),
            );
        }
    }

    /**
     * the name of the job's kind (`Kind::name()`)
     */
    public function kind(): string
    {
        return $this->parameters->kind();
    }

    /**
     * the job as it is told once no process performs it any longer
     */
    public function abandoned(): self
    {
        return new self(
            $this->id,
            $this->networkId,
            $this->origin,
            $this->parameters,
            $this->siteCount,
            State::Abandoned,
            $this->stoppage,
            $this->startTime,
            $this->activityTime,
            $this->finishTime,
            $this->claimedSiteId,
            $this->totals,
        );
    }
}
