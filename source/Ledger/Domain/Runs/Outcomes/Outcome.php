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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes;

use Polunich\Mihratsiia\Core\Migration\Domain\Context;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * one migration on one target in a run: what happened, how long it took,
 * what it logged and, for a failure, why
 *
 * @api
 */
final readonly class Outcome
{
    /**
     * @param list<string> $messages
     */
    public function __construct(
        public MigrationId $migrationId,
        public Target $target,
        public Result $result,
        public int $durationMilliseconds,
        public ?Reason $error = null,
        public array $messages = [],
    ) {}

    /**
     * @internal a failure is built by `failed()`, the one outcome with an error
     */
    public static function fromContext(
        Context $context,
        Result $result,
        int $durationMilliseconds,
    ): self {
        return new self(
            $context->migrationId,
            $context->target,
            $result,
            $durationMilliseconds,
            null,
            $context->messages(),
        );
    }

    /**
     * @internal
     *
     * @param Reason $error why the migration failed,
     *                      as the ledger and the history keep it
     */
    public static function failed(
        Context $context,
        int $durationMilliseconds,
        Reason $error,
    ): self {
        return new self(
            $context->migrationId,
            $context->target,
            Result::Failed,
            $durationMilliseconds,
            $error,
            $context->messages(),
        );
    }
}
