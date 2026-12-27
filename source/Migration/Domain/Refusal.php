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

namespace Polunich\Mihratsiia\Core\Migration\Domain;

use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * something a run would not touch, and why, for the operator to act on:
 * the subject as the code names it, an extension by its id,
 * a migration by its label, a target by its label; the why in no language,
 * worded where it is shown (`Reason`). a refusal that keeps migrations
 * from being applied names the kinds of target it keeps them from
 *
 * @api
 */
final readonly class Refusal
{
    /**
     * @param string $subject the extension id,
     *                        the label of a migration or of a target,
     *                        empty where the refusal is of the run as a whole
     * @param list<TargetKind> $targetKinds the kinds of target the refusal
     *                                      holds migrations back on,
     *                                      among the targets of the status
     *                                      or the run that tells it;
     *                                      empty where it holds none back
     *
     * @internal
     */
    public function __construct(
        public string $subject,
        public Reason $reason,
        public array $targetKinds = [],
    ) {}

    /**
     * the refusal as several processes tell it, holding back the kinds
     * of target of each: every kind once, in the order of the cases
     *
     * @param list<TargetKind> $targetKinds
     *
     * @internal
     */
    public function holdingBackAlso(array $targetKinds): self
    {
        $held = [...$this->targetKinds, ...$targetKinds];

        return new self(
            $this->subject,
            $this->reason,
            array_values(
                array_filter(
                    TargetKind::cases(),
                    static fn(TargetKind $kind): bool
                        => in_array($kind, $held, true),
                ),
            ),
        );
    }
}
