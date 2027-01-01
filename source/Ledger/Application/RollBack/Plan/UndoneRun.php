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

namespace Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan;

use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\Selection;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;

/**
 * the migrate run a rollback undoes, whole or on a part of its targets,
 * with the extensions the process registers, as they were read
 * when it was found
 *
 * @internal
 */
final readonly class UndoneRun
{
    /**
     * @param list<Extension> $extensions
     * @param Selection $selection the targets it is undone on
     * @param RunId|JobId $undone the run, or the whole job it is of,
     *                            whose every row counts as undone
     *                            when what depends on the run is looked for
     */
    private function __construct(
        public RunId $id,
        public array $extensions,
        public Selection $selection,
        public RunId|JobId $undone,
    ) {}

    /**
     * @param list<Extension> $extensions
     */
    public static function whole(RunId $id, array $extensions): self
    {
        return new self($id, $extensions, Selection::everything(), $id);
    }

    /**
     * the run undone on the targets of the selection alone
     */
    public function withSelection(Selection $selection): self
    {
        return new self(
            $this->id,
            $this->extensions,
            $selection,
            $this->undone,
        );
    }

    /**
     * the run as it is undone after the later ones of its job,
     * and before the rest of it
     */
    public function withJob(JobId $jobId): self
    {
        return new self(
            $this->id,
            $this->extensions,
            $this->selection,
            $jobId,
        );
    }
}
