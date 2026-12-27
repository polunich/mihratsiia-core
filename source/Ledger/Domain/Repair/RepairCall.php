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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Repair;

use Override;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Site\Domain\Call;

/**
 * makes the ledger agree with the files of the extensions
 *
 * @implements Call<RepairReport>
 */
final readonly class RepairCall implements Call
{
    public const string KIND = Area::NAMESPACE_NAME . '/repair';

    /**
     * @param list<ExtensionId>|null $extensions null for every extension
     * @param MigrationName|null $migrationName one migration, null
     *                                          for every one
     * @param JobId $jobId the job the call is a step of
     * @param non-empty-list<TargetKind>|null $targetKinds the migrations
     *                                                     of these kinds alone,
     *                                                     null for every one
     */
    public function __construct(
        public ?array $extensions,
        public ?MigrationName $migrationName,
        public Limits $limits,
        public Origin $origin,
        public JobId $jobId,
        public ?array $targetKinds = null,
    ) {}

    #[Override]
    public function kind(): string
    {
        return self::KIND;
    }

    #[Override]
    public function answerClass(): string
    {
        return RepairReport::class;
    }

    #[Override]
    public function narrowedTo(Limits $bound): static
    {
        return new self(
            $this->extensions,
            $this->migrationName,
            $this->limits->narrowedTo($bound),
            $this->origin,
            $this->jobId,
            $this->targetKinds,
        );
    }
}
