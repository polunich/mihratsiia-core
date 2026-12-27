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

namespace Polunich\Mihratsiia\Core\Migration\Presentation;

use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\OwnerKind;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\InvalidMigrationFileException;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Presentation\Wordings;

/**
 * a reason in the words of whoever reads it:
 * the extensions and migration files refused (`own()`),
 * and through `of()` every other reason as the shared kernel words it
 *
 * @internal
 */
final class Wording
{
    private function __construct() {}

    public static function of(Reason $reason): string
    {
        return new Wordings([Area::NAMESPACE_NAME => [self::own(...)]])
            ->of($reason);
    }

    /**
     * the words of a reason this module tells, null for any other
     */
    public static function own(Reason $reason): ?string
    {
        $extension = $reason->text('extension');
        $path      = $reason->text('path');

        return match ($reason->code) {
            InvalidExtensionException::INVALID_ID => sprintf(
                /* translators: 1: the id an extension was registered under,
                 * 2: how many characters an id has at most */
                __(
                    'extension id "%1$s" is not 1 to %2$d characters of a-z, 0-9, "_" and "-", starting with a letter or digit',
                    'mihratsiia-core',
                ),
                $extension,
                ExtensionId::MAXIMUM_LENGTH,
            ),
            InvalidExtensionException::NO_DIRECTORY => sprintf(
                /* translators: %s: the id of an extension */
                __(
                    'extension "%s" names no migration directory',
                    'mihratsiia-core',
                ),
                $extension,
            ),
            InvalidExtensionException::EMPTY_DIRECTORY => sprintf(
                /* translators: %s: the id of an extension */
                __(
                    'extension "%s" names a migration directory by an empty path',
                    'mihratsiia-core',
                ),
                $extension,
            ),
            InvalidExtensionException::UNREADABLE_DIRECTORY => sprintf(
                /* translators: 1: the path of a directory,
                 * 2: the id of an extension */
                __(
                    'migration directory %1$s of extension "%2$s" does not exist or cannot be read',
                    'mihratsiia-core',
                ),
                $reason->text('directory'),
                $extension,
            ),
            InvalidExtensionException::NOT_INSTALLED => sprintf(
                /* translators: 1: the id of an extension, 2: a kind of code,
                 * a plugin, a must-use plugin or a theme, 3: the path of its
                 * file or the name of its directory */
                __(
                    'extension "%1$s" names the %2$s %3$s, which is not installed',
                    'mihratsiia-core',
                ),
                $extension,
                self::kind($reason->text('kind')),
                $path,
            ),
            InvalidExtensionException::OWNED_BY_ANOTHER => sprintf(
                /* translators: 1: the id of an extension, 2: the kind of code
                 * that registers it, a plugin, a must-use plugin or a theme,
                 * 3: where that code lies, 4: the kind of code the extension
                 * belongs to, 5: where that code lies, 6: the address
                 * of a site */
                __(
                    'extension "%1$s" of the %2$s %3$s on %6$s belongs to the %4$s %5$s, which is installed: an id has one owner on the installation',
                    'mihratsiia-core',
                ),
                $extension,
                self::kind($reason->text('kind')),
                $reason->text('location'),
                self::kind($reason->text('ownerKind')),
                $reason->text('ownerLocation'),
                $reason->text('address'),
            ),
            InvalidExtensionException::OWNER_GONE => sprintf(
                /* translators: 1: the id of an extension, 2: the kind of code
                 * that registers it, a plugin, a must-use plugin or a theme,
                 * 3: where that code lies, 4: the kind of code the extension
                 * belongs to, 5: where that code lay, 6: the address
                 * of a site */
                __(
                    'extension "%1$s" of the %2$s %3$s on %6$s belongs to the %4$s %5$s, which is no longer installed',
                    'mihratsiia-core',
                ),
                $extension,
                self::kind($reason->text('kind')),
                $reason->text('location'),
                self::kind($reason->text('ownerKind')),
                $reason->text('ownerLocation'),
                $reason->text('address'),
            ),
            InvalidExtensionException::UNREADABLE_BASELINE => sprintf(
                /* translators: 1: the id of an extension,
                 * 2: what its code threw, in english */
                __(
                    'the baseline of extension "%1$s" cannot be read: %2$s',
                    'mihratsiia-core',
                ),
                $extension,
                $reason->text('detail'),
            ),
            InvalidExtensionException::RUNS_AFTER_ITSELF => sprintf(
                /* translators: %s: the id of an extension */
                __(
                    'extension "%s" declares that it runs after itself',
                    'mihratsiia-core',
                ),
                $extension,
            ),
            InvalidExtensionException::REGISTERED_TWICE => sprintf(
                /* translators: %s: the id of an extension */
                __('extension "%s" is registered twice', 'mihratsiia-core'),
                $extension,
            ),
            InvalidExtensionException::UNKNOWN => sprintf(
                /* translators: %s: the id of an extension */
                __(
                    'no extension "%s" is registered in this process',
                    'mihratsiia-core',
                ),
                $extension,
            ),
            InvalidExtensionException::CYCLE => sprintf(
                /* translators: %s: the ids of extensions, joined by commas */
                __(
                    'extensions %s declare that each runs after another, in a cycle',
                    'mihratsiia-core',
                ),
                $reason->text('extensions'),
            ),
            InvalidMigrationFileException::INVALID_NAME => sprintf(
                /* translators: 1: the path of a migration file,
                 * 2: the extension of the file name,
                 * 3: the prefix of a repeatable migration,
                 * 4: how many characters a name has at most */
                __(
                    'migration file %1$s is misnamed: the name before %2$s is <yyyy>_<mm>_<dd>_<name>, or %3$s<name> for a repeatable one, in a-z, A-Z, 0-9 and "_", %4$d characters at most',
                    'mihratsiia-core',
                ),
                $path,
                MigrationFile::EXTENSION,
                MigrationName::REPEATABLE_PREFIX,
                MigrationName::MAXIMUM_LENGTH,
            ),
            InvalidMigrationFileException::NAMED_TWICE => sprintf(
                /* translators: 1: the name of a migration,
                 * 2: the id of an extension */
                __(
                    'migration %1$s of extension "%2$s" exists in two of its directories',
                    'mihratsiia-core',
                ),
                $reason->text('migration'),
                $extension,
            ),
            InvalidMigrationFileException::UNREADABLE => sprintf(
                /* translators: %s: the path of a migration file */
                __('migration file %s cannot be read', 'mihratsiia-core'),
                $path,
            ),
            InvalidMigrationFileException::UNKNOWN_FORMAT => sprintf(
                /* translators: 1: the path of a migration file,
                 * 2: the PHP type it returns */
                __(
                    'migration file %1$s returns %2$s, neither a Migration nor a Batched nor anything a registered adapter knows',
                    'mihratsiia-core',
                ),
                $path,
                $reason->text('type'),
            ),
            InvalidMigrationFileException::BATCHED_REPEATABLE => sprintf(
                /* translators: %s: the path of a migration file */
                __(
                    'migration file %s is repeatable and returns a Batched migration; a repeatable one is applied whole, through up()',
                    'mihratsiia-core',
                ),
                $path,
            ),
            InvalidMigrationFileException::AMBIGUOUS => sprintf(
                /* translators: %s: the path of a migration file */
                __(
                    'migration file %s returns an object that is both a Migration and Batched',
                    'mihratsiia-core',
                ),
                $path,
            ),
            default => null,
        };
    }

    /**
     * the words of a kind of code (`OwnerKind`), the value itself
     * for one this version does not know
     */
    public static function kind(string $value): string
    {
        return match (OwnerKind::tryFrom($value)) {
            OwnerKind::MustUsePlugin => __(
                'must-use plugin',
                'mihratsiia-core',
            ),
            OwnerKind::Plugin => __('plugin', 'mihratsiia-core'),
            OwnerKind::Theme  => __('theme', 'mihratsiia-core'),
            null              => $value,
        };
    }
}
