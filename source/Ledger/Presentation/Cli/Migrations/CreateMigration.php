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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations;

use Closure;
use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Migration\Application\CreateMigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Creation\NameWords;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\InvalidMigrationFileException;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationCategory;
use Polunich\Mihratsiia\Core\Migration\Presentation\Cli\CreatedFilePrinter;
use Polunich\Mihratsiia\Core\Migration\Presentation\Cli\ExtensionArgument;
use Polunich\Mihratsiia\Core\Migration\Presentation\Cli\TargetKindOption;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;

/**
 * `wp mihratsiia migration create`
 */
final readonly class CreateMigration
{
    /**
     * @param Closure(): CreateMigrationFile $createMigrationFile
     */
    public function __construct(
        private Closure $createMigrationFile,
        private ExtensionArgument $argument,
        private TargetKindOption $targetKindOption,
        private Console $console,
        private Printer $printer,
        private CreatedFilePrinter $createdFilePrinter,
    ) {}

    /**
     * creates the file of a new migration of a plugin or theme
     *
     * writes it in the directory the extension registers for the kind
     * of target, making the directory where it is missing,
     * and runs nothing: write what the migration does, then migrate.
     * the file is of the core's own format, or of the one the adapter
     * of the extension writes.
     *
     * the name of a migration is its place in the order they apply in,
     * so the core puts the day in UTC and a number before the words:
     * `2026_01_31_000001_create_orders`, after every migration
     * the extension has or declares removed. a repeatable migration,
     * which applies again whenever its file changes, is `R__` and the words.
     *
     * where the extension registers a directory for one kind of target alone,
     * the migration applies to that kind; where it does for several,
     * `--target-kind` names one.
     * `--reversible` gives the migration a `down()`, which a rollback runs;
     * a rollback leaves a repeatable one applied, so that one has none
     *
     * ## OPTIONS
     *
     * <extension>
     * : the extension id of the plugin or theme, which this site loads
     *
     * <name>
     * : what the migration does, in a-z, A-Z, 0-9 and `_`, as `create_orders`
     *
     * [--target-kind=<kind>]
     * : what it applies once for: the installation, each network or each site
     * ---
     * options:
     *   - installation
     *   - network
     *   - site
     * ---
     *
     * [--repeatable]
     * : create one that applies again whenever its file changes
     *
     * [--reversible]
     * : give the migration a `down()`
     *
     * ## EXIT STATUS
     *
     * * 0: the file was created
     * * 1: no plugin or theme this site loads registers the id,
     *   it registers no directory for the kind of target,
     *   or several where none is named, a directory of it is there
     *   and cannot be read, the name breaks its rule or is taken,
     *   `--repeatable` comes with `--reversible`, the file could not
     *   be written, or the command could not start:
     *   the line above tells why
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia migration create shop create_orders
     *     wp mihratsiia migration create shop add_totals --target-kind=site
     *     wp mihratsiia migration create shop add_notes --reversible
     *     wp mihratsiia migration create shop roles --repeatable
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $options     = new Options($assocArgs, $this->console);
        $extensionId = $this->argument->id($args[0]);
        $targetKind  = $this->targetKindOption->targetKind($options);

        try {
            $created = ($this->createMigrationFile)()(
                $extensionId,
                new NameWords($args[1]),
                $targetKind,
                $options->hasFlag('repeatable')
                    ? MigrationCategory::Repeatable
                    : MigrationCategory::Versioned,
                $options->hasFlag('reversible'),
            );
        } catch (
            InvalidArgumentException
            |InvalidExtensionException
            |InvalidMigrationFileException
            |ListenerFailedException $exception
        ) {
            $this->console->fail($this->printer->failure($exception));
        }

        $this->createdFilePrinter->print(
            $created->file->path,
            isDirectoryCreated: $created->isDirectoryCreated,
        );
    }
}
