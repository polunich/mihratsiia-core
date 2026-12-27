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

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\SiteFilterOption;

/**
 * the options the commands of the migrations add
 * to those of every command (`Options`), read by the rules of the core:
 * a value that breaks one ends the command with what is wrong
 */
final readonly class MigrationOptions
{
    public function __construct(
        private Options $options,
        private Console $console,
    ) {}

    /**
     * a migrate run that lists what it would apply,
     * applying nothing, `--dry-run`
     */
    public function isDryRun(): bool
    {
        return $this->options->hasFlag('dry-run');
    }

    /**
     * the migrations of the installation and of the network alone,
     * whichever site registers them,
     * `--network-only`: the core chooses the sites, so an option that names
     * them ends the command
     */
    public function isNetworkOnly(): bool
    {
        if (! $this->options->hasFlag('network-only')) {
            return false;
        }

        if (
            $this->options->coversAllSites()
            || null !== $this->options->text(SiteFilterOption::NAME)
        ) {
            $this->console->fail(
                sprintf(
                    '--network-only chooses the sites itself, so it goes without --all-sites and --%s',
                    SiteFilterOption::NAME,
                ),
            );
        }

        return true;
    }

    /**
     * @return list<ExtensionId>|null the extensions `--extension` names,
     *                                null for every extension
     */
    public function extensionIds(): ?array
    {
        $ids = $this->options->text('extension');

        if (null === $ids) {
            return null;
        }

        try {
            return array_map(
                static fn(string $id): ExtensionId => new ExtensionId($id),
                array_values(
                    array_filter(
                        array_map(trim(...), explode(',', $ids)),
                        static fn(string $id): bool => '' !== $id,
                    ),
                ),
            );
        } catch (InvalidArgumentException $exception) {
            $this->console->fail($exception->getMessage());
        }
    }
}
