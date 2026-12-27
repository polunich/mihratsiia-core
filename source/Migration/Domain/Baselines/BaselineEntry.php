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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Baselines;

use DateTimeImmutable;
use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Checksum;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;

/**
 * one migration an extension applied on one target before it moved here
 *
 * @api
 */
final readonly class BaselineEntry
{
    public MigrationName $migrationName;

    public ?Checksum $checksum;

    /**
     * @param string $migration the file name without `.php`
     * @param string|null $checksum null to take the file as it is now;
     *                              the checksum the old record holds,
     *                              when the file has changed since,
     *                              so the migration shows as invalid
     *                              instead of being accepted silently
     * @param DateTimeImmutable|null $applicationTime when the old
     *                                                runner applied it;
     *                                                null when the old record
     *                                                has none
     *
     * @throws InvalidArgumentException when the name or the checksum
     *                                  breaks its rule
     *
     * @api
     */
    public function __construct(
        string $migration,
        public Target $target,
        ?string $checksum = null,
        public ?DateTimeImmutable $applicationTime = null,
    ) {
        $this->migrationName = new MigrationName($migration);
        $this->checksum      = null === $checksum
            ? null
            : new Checksum($checksum);
    }
}
