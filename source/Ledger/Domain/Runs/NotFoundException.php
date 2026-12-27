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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Runs;

use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use RuntimeException;

/**
 * no run has the id: none had it, or it went with its job
 *
 * @api
 */
final class NotFoundException extends RuntimeException implements Explained
{
    /**
     * no run has the id: `run`
     */
    public const string NOT_FOUND = Area::NAMESPACE_NAME . '/run not found';

    private function __construct(public readonly Reason $reason)
    {
        parent::__construct($reason->summary());
    }

    /**
     * @internal
     */
    public static function withId(RunId $id): self
    {
        return new self(new Reason(self::NOT_FOUND, ['run' => $id->value]));
    }
}
