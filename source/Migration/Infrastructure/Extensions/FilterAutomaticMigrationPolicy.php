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

// the message of an exception is plain text, which escaping as HTML would alter
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

namespace Polunich\Mihratsiia\Core\Migration\Infrastructure\Extensions;

use Override;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\AutomaticMigrationPolicy;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Throwable;

/**
 * the operator decides by a filter, which is asked at the site of the process,
 * wherever the code that reads the registry first switched to:
 * the registry keeps the answer for the rest of the process,
 * and the options a listener reads are those of that site
 */
final readonly class FilterAutomaticMigrationPolicy implements AutomaticMigrationPolicy
{
    public const string FILTER
        = 'mihratsiia_migration_migrates_site_automatically';

    public function __construct(
        private Sites $sites,
    ) {}

    #[Override]
    public function allows(ExtensionId $id): bool
    {
        try {
            return $this->sites->switchBack(static fn() => self::ask($id));
        } catch (Throwable $exception) {
            throw ListenerFailedException::inFilter(self::FILTER, $exception);
        }
    }

    private static function ask(ExtensionId $id): bool
    {
        /**
         * filters whether the site applies the migrations of an extension
         * with no operator asking for it. it runs for each extension
         * whose code switched that on (`Extension::withAutomaticMigration()`)
         * and for no other, so it can only switch it off,
         * for one extension or for every one
         *
         * @param bool $migratesAutomatically false leaves the migrations
         *                                    of the extension to an operator
         * @param string $extensionId the id of the extension
         */
        // the name is `FILTER`, which starts with `mihratsiia_`
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
        return (bool) apply_filters(self::FILTER, true, $id->value);
    }
}
