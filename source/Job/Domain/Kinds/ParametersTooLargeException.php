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

namespace Polunich\Mihratsiia\Core\Job\Domain\Kinds;

use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use RuntimeException;

/**
 * what a job was asked takes more than a job keeps of it: too many sites named,
 * or too much of what its kind takes
 *
 * @api
 */
final class ParametersTooLargeException extends RuntimeException implements
    Explained
{
    /**
     * the parameters take more than a job keeps: `sizeBytes`, `capacityBytes`
     */
    public const string TOO_LARGE = QualifiedName::PLATFORM_NAMESPACE
        . '/job parameters too large';

    private function __construct(public readonly Reason $reason)
    {
        parent::__construct($reason->summary());
    }

    /**
     * @internal
     *
     * @param int $sizeBytes what the parameters take as a job keeps them
     * @param int $capacityBytes what a job keeps of them at most
     */
    public static function ofSize(int $sizeBytes, int $capacityBytes): self
    {
        return new self(new Reason(
            self::TOO_LARGE,
            ['sizeBytes' => $sizeBytes, 'capacityBytes' => $capacityBytes],
        ));
    }
}
