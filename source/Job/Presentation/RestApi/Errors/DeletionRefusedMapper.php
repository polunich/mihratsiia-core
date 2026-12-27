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

namespace Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Errors;

use LogicException;
use Override;
use Polunich\Mihratsiia\Core\Job\Domain\Deletion\DeletionRefusedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Shared\Presentation\Wordings;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\ConflictException;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\ErrorDescription;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\ExceptionMapper;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\JsonApiException;
use Throwable;

/**
 * @internal a deletion of jobs refused: 409, one error for each reason
 *           a job stays, in words, with the job in `meta.job` and the code
 *           of the reason in `meta.reason`, so a client tells them apart
 *
 * @implements ExceptionMapper<DeletionRefusedException>
 */
final readonly class DeletionRefusedMapper implements ExceptionMapper
{
    public const string CODE = QualifiedName::PLATFORM_NAMESPACE
        . '_job_deletion_refused';

    /**
     * @param Wordings $wordings the reasons of every module in words
     */
    public function __construct(
        private Wordings $wordings,
    ) {}

    #[Override]
    public function exceptionClass(): string
    {
        return DeletionRefusedException::class;
    }

    #[Override]
    public function map(Throwable $exception): JsonApiException
    {
        if (! $exception instanceof DeletionRefusedException) {
            throw new LogicException('the mapper maps a refused deletion');
        }

        return new ConflictException(
            array_map($this->description(...), $exception->reasons),
            $exception,
        );
    }

    private function description(Reason $reason): ErrorDescription
    {
        return new ErrorDescription(
            self::CODE,
            meta: ['job' => $reason->number('job'), 'reason' => $reason->code],
            detail: $this->wordings->of($reason),
        );
    }
}
