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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\Status;

use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusPage;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;

/**
 * where the migrations of a window stand, read once,
 * and, whatever the filter and the window, every refusal and what a migrate run
 * would apply. an extension that cannot be read is missing
 * from the migrations, and a refusal tells why
 *
 * @api
 */
final readonly class StatusRecord
{
    /**
     * @param Page<MigrationRecord> $migrations
     * @param list<Refusal> $refusals the extensions a migrate run would refuse,
     *                                which hold back a migration of the status
     *                                (`Refusal::$targetKinds`), the migrations
     *                                whose needed one is not applied,
     *                                and the sites named
     *                                that the process does not serve
     * @param list<
     *     MigrationRecord,
     * > $plannedMigrations what a migrate run of the extensions would apply,
     *   in its order, with each migration of another extension
     *   that one of them needs (`Extension::withDependencies()`);
     *   an outstanding migration missing here is held back by a refusal
     */
    public function __construct(
        public Page $migrations,
        public array $refusals,
        public array $plannedMigrations,
    ) {}

    /**
     * @internal
     */
    public static function fromPage(StatusPage $page): self
    {
        return new self(
            $page->migrations->map(MigrationRecord::fromMigration(...)),
            $page->refusals,
            array_map(MigrationRecord::fromMigration(...), $page->planned),
        );
    }
}
