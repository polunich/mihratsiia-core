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

namespace Polunich\Mihratsiia\Core\Job\Domain\Sites;

use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use RuntimeException;
use Throwable;

/**
 * another process performs the job, or a step of it is under way in one,
 * so this process neither steps the job nor performs it meanwhile
 *
 * @api
 */
final class PerformedElsewhereException extends RuntimeException implements
    Explained
{
    /**
     * another process performs the job: `job`
     */
    public const string PERFORMED = QualifiedName::PLATFORM_NAMESPACE
        . '/job performed elsewhere';

    /**
     * a step of the job began in another process and did not end yet: `job`,
     * and `seconds`, after which one that never ends is taken for gone
     */
    public const string STEP_UNDER_WAY = QualifiedName::PLATFORM_NAMESPACE
        . '/job step under way';

    private function __construct(
        public readonly Reason $reason,
        ?Throwable $previous = null,
    ) {
        parent::__construct($reason->summary(), previous: $previous);
    }

    /**
     * @internal
     */
    public static function forJob(JobId $id, ?Throwable $previous = null): self
    {
        return new self(
            new Reason(self::PERFORMED, ['job' => $id->value]),
            $previous,
        );
    }

    /**
     * @internal
     */
    public static function forStepUnderWay(JobId $id): self
    {
        return new self(new Reason(
            self::STEP_UNDER_WAY,
            ['job' => $id->value, 'seconds' => Policy::SILENCE_SECONDS],
        ));
    }
}
