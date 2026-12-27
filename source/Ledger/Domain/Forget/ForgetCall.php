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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Forget;

use Override;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Owner;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Site\Domain\Call;

/**
 * forgets the rows the network of the site keeps of an extension id,
 * once no code of the process of the site registers it, and with the last
 * of them those of the installation and the owner
 *
 * @implements Call<ForgetReport>
 */
final readonly class ForgetCall implements Call
{
    public const string KIND = Area::NAMESPACE_NAME . '/forget';

    /**
     * @param Owner|null $leavingOwner the plugin that leaves the site
     *                                 as its rows are forgotten;
     *                                 null where none leaves
     * @param JobId $jobId the job the call is a step of
     */
    public function __construct(
        public ExtensionId $extensionId,
        public ?Owner $leavingOwner,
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
        return ForgetReport::class;
    }

    #[Override]
    public function narrowedTo(Limits $bound): static
    {
        return new self(
            $this->extensionId,
            $this->leavingOwner,
            $this->limits->narrowedTo($bound),
            $this->origin,
            $this->jobId,
        );
    }
}
