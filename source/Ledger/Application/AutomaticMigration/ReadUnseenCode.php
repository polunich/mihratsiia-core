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

namespace Polunich\Mihratsiia\Core\Ledger\Application\AutomaticMigration;

use Polunich\Mihratsiia\Core\Ledger\Domain\AutomaticMigration\SeenCode;
use Polunich\Mihratsiia\Core\Ledger\Domain\AutomaticMigration\TakenExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Fingerprint;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\LoadedCode;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Registry;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Checksum;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Files;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Vendor\Psr\Clock\ClockInterface;

/**
 * the code of this process, as one fingerprint,
 * where its site has not seen to the automatic migrations of it.
 * every request asks for it, so it reads no row of the ledger.
 *
 * the fingerprint covers what decides which migrations a run applies:
 * the version of the core and, of each extension the run takes
 * (`TakenExtensions`), what it declares, what it runs after
 * and the names of its files, with the contents of a repeatable one,
 * which is applied again once edited.
 * it leaves out the path and the time of a file,
 * in which the servers of one site differ
 *
 * @internal
 */
final readonly class ReadUnseenCode
{
    public function __construct(
        private LoadedCode $loadedCode,
        private Registry $registry,
        private Files $files,
        private SeenCode $seenCode,
        private ClockInterface $clock,
        private string $coreVersion,
    ) {}

    /**
     * @param bool $leavesBatched whether the run of this request leaves
     *                            the batched migrations. code seen so
     *                            is unseen to a request that takes them
     *
     * @return Fingerprint|null null where the site has seen to the code,
     *                          no extension of it migrates automatically,
     *                          or the process loaded a part of it:
     *                          what it lacks may be what an extension waits for
     */
    public function __invoke(bool $leavesBatched): ?Fingerprint
    {
        if (! $this->loadedCode->isWhole()) {
            return null;
        }

        $facts = $this->facts();

        if ([] === $facts) {
            return null;
        }

        $code = Fingerprint::of([
            'core ' . $this->coreVersion,
            $leavesBatched ? 'batched left' : 'batched taken',
            ...$facts,
        ]);

        return $this->seenCode->fingerprints()->has($code, $this->clock->now())
            ? null
            : $code;
    }

    /**
     * code that fails to register counts too:
     * the run that sees to it meets the failure again and reports it
     *
     * @return list<string>
     */
    private function facts(): array
    {
        try {
            $extensions = $this->registry->extensions();
        } catch (InvalidExtensionException|ListenerFailedException $exception) {
            // not its message, which may be another one each time
            return ['failure ' . $exception::class];
        }

        $facts = [];

        foreach (TakenExtensions::of($extensions) as $extension) {
            array_push($facts, ...$this->extensionFacts($extension));
        }

        return $facts;
    }

    /**
     * @return list<string>
     */
    private function extensionFacts(Extension $extension): array
    {
        $facts = [
            'extension ' . $extension->id->value,
            ...$extension->declarations->facts(),
        ];

        foreach ($extension->after as $before) {
            $facts[] = 'after ' . $before->value;
        }

        foreach (TargetKind::cases() as $kind) {
            $directory = $extension->directory($kind);

            if (null !== $directory) {
                $facts[] = 'directory ' . $kind->value;
                array_push($facts, ...$this->fileFacts($directory));
            }
        }

        return $facts;
    }

    /**
     * @return list<string> in the order of the names, as each server
     *                      lists a directory in an order of its own;
     *                      none where the directory cannot be read
     */
    private function fileFacts(string $directory): array
    {
        $paths = $this->files->entriesOfDirectory($directory) ?? [];
        $facts = [];

        foreach (array_filter($paths, MigrationFile::isAt(...)) as $path) {
            $name    = basename($path);
            $facts[] = str_starts_with($name, MigrationName::REPEATABLE_PREFIX)
                ? 'file ' . $name . ' ' . $this->contentsFact($path)
                : 'file ' . $name;
        }

        sort($facts);

        return $facts;
    }

    private function contentsFact(string $path): string
    {
        $contents = $this->files->contents($path);

        return null === $contents
            ? 'unreadable'
            : Checksum::of($contents)->value;
    }
}
