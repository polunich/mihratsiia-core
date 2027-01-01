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

namespace Polunich\Mihratsiia\Core\Seed\Presentation\PublicApi;

use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Seed\Domain\Refusals\KeptRefusal;

/**
 * an extension whose seeds a job did not run on a site of it, and why,
 * read once, as the REST API and WP-CLI show it
 *
 * @api
 */
final readonly class SeedRefusalRecord
{
    /**
     * @param int $id grows in the order the refusals were kept
     * @param int $siteId the site whose process refused it
     */
    public function __construct(
        public int $id,
        public int $jobId,
        public int $siteId,
        public Refusal $refusal,
    ) {}

    /**
     * @internal
     */
    public static function fromKept(KeptRefusal $kept): self
    {
        return new self(
            $kept->id,
            $kept->jobId->value,
            $kept->siteId->value,
            $kept->refusal,
        );
    }
}
