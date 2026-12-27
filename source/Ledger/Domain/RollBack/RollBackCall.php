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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\RollBack;

use Override;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Site\Domain\Call;

/**
 * undoes one migrate run
 *
 * @implements Call<RollBackReport>
 */
final readonly class RollBackCall implements Call
{
    public const string KIND = Area::NAMESPACE_NAME . '/rollback';

    /**
     * @param RunId|null $runId the migrate run to undo, null for the latest
     * @param JobId $jobId the job the call is a step of
     */
    public function __construct(
        public ?RunId $runId,
        public Limits $limits,
        public Origin $origin,
        public JobId $jobId,
    ) {}

    #[Override]
    public function kind(): string
    {
        return self::KIND;
    }

    #[Override]
    public function answerClass(): string
    {
        return RollBackReport::class;
    }

    #[Override]
    public function narrowedTo(Limits $bound): static
    {
        return new self(
            $this->runId,
            $this->limits->narrowedTo($bound),
            $this->origin,
            $this->jobId,
        );
    }
}
