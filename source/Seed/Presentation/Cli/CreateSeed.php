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

namespace Polunich\Mihratsiia\Core\Seed\Presentation\Cli;

use Closure;
use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Presentation\Cli\CreatedFilePrinter;
use Polunich\Mihratsiia\Core\Migration\Presentation\Cli\ExtensionArgument;
use Polunich\Mihratsiia\Core\Migration\Presentation\Cli\TargetKindOption;
use Polunich\Mihratsiia\Core\Seed\Application\CreateSeedFile;
use Polunich\Mihratsiia\Core\Seed\Domain\Files\InvalidSeedFileException;
use Polunich\Mihratsiia\Core\Seed\Domain\Identity\SeedName;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;

/**
 * `wp mihratsiia seed create`
 */
final readonly class CreateSeed
{
    /**
     * @param Closure(): CreateSeedFile $createSeedFile
     */
    public function __construct(
        private Closure $createSeedFile,
        private ExtensionArgument $argument,
        private TargetKindOption $targetKindOption,
        private Console $console,
        private Printer $printer,
        private CreatedFilePrinter $createdFilePrinter,
    ) {}

    /**
     * creates the file of a new seed of a plugin or theme
     *
     * writes it in the directory of seeds the extension registers for the kind
     * of target, making the directory where it is missing,
     * and runs nothing: write what the seed fills, then run it.
     *
     * the seeds of a target run in the order of their names, so a number
     * before the words, as in `10_customers`, gives a seed its place.
     * a run takes each seed from its start every time, so write one
     * that is safe to repeat
     *
     * ## OPTIONS
     *
     * <extension>
     * : the extension id of the plugin or theme, which this site loads
     *
     * <name>
     * : the file name without `.php`, in a-z, A-Z, 0-9, `_` and `-`
     *
     * [--target-kind=<kind>]
     * : what it fills: the installation, each network or each site
     * ---
     * options:
     *   - installation
     *   - network
     *   - site
     * ---
     *
     * ## EXIT STATUS
     *
     * * 0: the file was created
     * * 1: no plugin or theme this site loads registers the id,
     *   it registers no directory of seeds for the kind of target,
     *   or several where none is named, a directory of it is there
     *   and cannot be read, the name breaks its rule or is taken,
     *   the file could not be written, or the command could not start:
     *   the line above tells why
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia seed create shop 10_customers
     *     wp mihratsiia seed create shop 20_orders --target-kind=site
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $extensionId = $this->argument->id($args[0]);
        $targetKind  = $this->targetKindOption->targetKind(
            new Options($assocArgs, $this->console),
        );

        try {
            $created = ($this->createSeedFile)()(
                $extensionId,
                new SeedName($args[1]),
                $targetKind,
            );
        } catch (
            InvalidArgumentException
            |InvalidExtensionException
            |InvalidSeedFileException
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
