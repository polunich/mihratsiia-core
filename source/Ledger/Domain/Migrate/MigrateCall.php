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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Migrate;

use Override;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\Selection;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Site\Domain\Call;

/**
 * applies what is outstanding on the targets of the selection
 *
 * @implements Call<MigrateReport>
 */
final readonly class MigrateCall implements Call
{
    public const string KIND = Area::NAMESPACE_NAME . '/migrate';

    /**
     * @param JobId $jobId the job the call is a step of
     * @param bool $leavesBatched whether an extension stops
     *                            before its first batched migration
     *                            (`RunScope`)
     */
    public function __construct(
        public Selection $selection,
        public Limits $limits,
        public Origin $origin,
        public JobId $jobId,
        public bool $leavesBatched = false,
    ) {}

    #[Override]
    public function kind(): string
    {
        return self::KIND;
    }

    #[Override]
    public function answerClass(): string
    {
        return MigrateReport::class;
    }

    #[Override]
    public function narrowedTo(Limits $bound): static
    {
        return new self(
            $this->selection,
            $this->limits->narrowedTo($bound),
            $this->origin,
            $this->jobId,
            leavesBatched: $this->leavesBatched,
        );
    }

    public function scope(): RunScope
    {
        return RunScope::of(
            $this->origin,
            leavesBatched: $this->leavesBatched,
        );
    }
}
