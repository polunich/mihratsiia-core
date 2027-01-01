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

namespace Polunich\Mihratsiia\Core\Seed\Presentation;

use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Seed\Domain\Files\InvalidSeedFileException;
use Polunich\Mihratsiia\Core\Seed\Domain\Identity\SeedName;
use Polunich\Mihratsiia\Core\Seed\Domain\Job\ProductionNotConfirmedException;
use Polunich\Mihratsiia\Core\Seed\Domain\Refusals\UnseededReason;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * a reason in the words of whoever reads it:
 * the seed files refused and the seeds held back
 *
 * @internal
 */
final class Wording
{
    private function __construct() {}

    /**
     * the words of a reason this module tells, null for any other
     */
    public static function ofModule(Reason $reason): ?string
    {
        $extension = $reason->text('extension');
        $path      = $reason->text('path');
        $seed      = $reason->text('seed');

        return match ($reason->code) {
            UnseededReason::NOT_MIGRATED => sprintf(
                /* translators: %s: the id of an extension */
                __(
                    'extension "%s" has migrations to apply or is refused, and seeds run on a schema that is up to date: migrate it first',
                    'mihratsiia-core',
                ),
                $extension,
            ),
            UnseededReason::RUNS_AFTER_UNSEEDED => sprintf(
                /* translators: %s: the id of an extension */
                __(
                    'it runs after extension "%s", whose seeds were not all run',
                    'mihratsiia-core',
                ),
                $extension,
            ),
            UnseededReason::SEED_FAILED => sprintf(
                /* translators: 1: the id of an extension and the name
                 * of a seed, 2: a target, as "installation", "network 1"
                 * or "site 3" */
                __(
                    'its seed %1$s failed on %2$s, and the later ones may build on it: correct the seed, and run the seeds again',
                    'mihratsiia-core',
                ),
                $seed,
                $reason->text('target'),
            ),
            UnseededReason::NO_SEEDS => sprintf(
                /* translators: %s: the id of an extension */
                __(
                    'extension "%s" registers no directory of seeds',
                    'mihratsiia-core',
                ),
                $extension,
            ),
            UnseededReason::SEED_NOT_FOUND => sprintf(
                /* translators: %s: the id of an extension
                 * and the name of a seed */
                __('there is no seed %s', 'mihratsiia-core'),
                $seed,
            ),
            InvalidSeedFileException::INVALID_NAME => sprintf(
                /* translators: 1: the path of a seed file,
                 * 2: the extension of the file name,
                 * 3: how many characters a name has at most */
                __(
                    'seed file %1$s is misnamed: the name before %2$s is 1 to %3$d characters of a-z, A-Z, 0-9, "_" and "-", starting with a letter or digit',
                    'mihratsiia-core',
                ),
                $path,
                MigrationFile::EXTENSION,
                SeedName::MAXIMUM_LENGTH,
            ),
            InvalidSeedFileException::NAMED_TWICE => sprintf(
                /* translators: 1: the name of a seed,
                 * 2: the id of an extension */
                __(
                    'seed %1$s of extension "%2$s" exists in two of its directories',
                    'mihratsiia-core',
                ),
                $seed,
                $extension,
            ),
            InvalidSeedFileException::UNREADABLE_DIRECTORY => sprintf(
                /* translators: 1: the path of a directory,
                 * 2: the id of an extension */
                __(
                    'seed directory %1$s of extension "%2$s" does not exist or cannot be read',
                    'mihratsiia-core',
                ),
                $reason->text('directory'),
                $extension,
            ),
            InvalidSeedFileException::UNKNOWN_FORMAT => sprintf(
                /* translators: 1: the path of a seed file,
                 * 2: the PHP type it returns */
                __(
                    'seed file %1$s returns %2$s, neither a Seed nor a Batched',
                    'mihratsiia-core',
                ),
                $path,
                $reason->text('type'),
            ),
            InvalidSeedFileException::AMBIGUOUS => sprintf(
                /* translators: %s: the path of a seed file */
                __(
                    'seed file %s returns an object that is both a Seed and Batched',
                    'mihratsiia-core',
                ),
                $path,
            ),
            InvalidSeedFileException::NO_DIRECTORY_FOR_TARGET_KIND => sprintf(
                /* translators: 1: the id of an extension,
                 * 2: a kind of target, installation, network or site,
                 * as code and commands name it */
                __(
                    'extension "%1$s" registers no seed directory for the target kind "%2$s"',
                    'mihratsiia-core',
                ),
                $extension,
                $reason->text('targetKind'),
            ),
            InvalidSeedFileException::SEVERAL_DIRECTORIES => sprintf(
                /* translators: 1: the id of an extension,
                 * 2: kinds of target, installation, network or site,
                 * as code and commands name them, joined by commas */
                __(
                    'extension "%1$s" registers seed directories for several target kinds, %2$s: name the one the new seed fills',
                    'mihratsiia-core',
                ),
                $extension,
                $reason->text('targetKinds'),
            ),
            InvalidSeedFileException::EXISTS => sprintf(
                /* translators: %s: the path of a seed file */
                __(
                    'seed file %s exists already: choose another name',
                    'mihratsiia-core',
                ),
                $path,
            ),
            InvalidSeedFileException::UNWRITABLE => sprintf(
                // translators: %s: the path of a file or of its directory
                __(
                    '%s cannot be written: check who may write to the directory it lies in',
                    'mihratsiia-core',
                ),
                $path,
            ),
            ProductionNotConfirmedException::NOT_CONFIRMED => __(
                'seeds write test data, and the environment of WordPress is production, the default where WP_ENVIRONMENT_TYPE is not set: confirm the run, or set WP_ENVIRONMENT_TYPE to the environment of the site',
                'mihratsiia-core',
            ),
            default => null,
        };
    }
}
