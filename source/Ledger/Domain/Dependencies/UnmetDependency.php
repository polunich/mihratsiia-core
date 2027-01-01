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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Dependencies;

use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Dependencies\Dependency;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * why a migration waits for another one on a target.
 * every reason names the migration it waits for, `dependency`,
 * and the extension that declares the dependency, `extension`
 *
 * @internal
 */
final readonly class UnmetDependency
{
    /**
     * no code active on the target registers the extension of the needed one
     */
    public const string NOT_REGISTERED = Area::NAMESPACE_NAME
        . '/extension of needed migration not registered';

    /**
     * the needed one has no file, was not applied,
     * and nothing tells that it was removed
     */
    public const string WITHOUT_FILE = Area::NAMESPACE_NAME
        . '/needed migration without file';

    /**
     * the condition of the needed one does not hold
     */
    public const string SKIPPED = Area::NAMESPACE_NAME
        . '/needed migration skipped';

    /**
     * the needed one, or what stands in for a removed one, is outstanding
     */
    public const string NOT_APPLIED = Area::NAMESPACE_NAME
        . '/needed migration not applied';

    /**
     * the needed one waits in its turn for the one that needs it
     */
    public const string IN_CYCLE = Area::NAMESPACE_NAME
        . '/needed migration in a cycle';

    /**
     * the needed one belongs to a narrower kind of target,
     * as one of each site to one of the network
     */
    public const string ON_NARROWER_TARGET = Area::NAMESPACE_NAME
        . '/needed migration on a narrower target';

    /**
     * @param string $code one of the constants
     * @param bool $mayBeMet whether a migrate run that goes over the target
     *                       may still take there what the migration waits for
     */
    public function __construct(
        public Dependency $dependency,
        public string $code,
        public bool $mayBeMet = false,
    ) {}

    public function inCycle(): self
    {
        return new self($this->dependency, self::IN_CYCLE);
    }

    /**
     * the refusal of the migration that waits, as a status or a run tells it
     *
     * @param list<TargetKind> $targetKinds the kinds of target it holds
     *                                      migrations back on
     */
    public function refusal(array $targetKinds): Refusal
    {
        $teller = $this->dependency->isRequired
            ? $this->dependency->dependent
            : $this->dependency->needed;

        return Refusal::ofMigration(
            $this->dependency->dependent,
            new Reason(
                $this->code,
                [
                    'dependency' => $this->dependency->needed->label(),
                    'extension'  => $teller->extensionId->value,
                ],
            ),
            $targetKinds,
        );
    }
}
