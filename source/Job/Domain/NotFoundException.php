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

namespace Polunich\Mihratsiia\Core\Job\Domain;

use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use RuntimeException;

/**
 * no job has the id: none had it, or it was deleted
 *
 * @api
 */
final class NotFoundException extends RuntimeException implements Explained
{
    /**
     * no job has the id: `job`
     */
    public const string NOT_FOUND = QualifiedName::PLATFORM_NAMESPACE
        . '/job not found';

    private function __construct(public readonly Reason $reason)
    {
        parent::__construct($reason->summary());
    }

    /**
     * @internal
     */
    public static function withId(JobId $id): self
    {
        return new self(new Reason(self::NOT_FOUND, ['job' => $id->value]));
    }
}
