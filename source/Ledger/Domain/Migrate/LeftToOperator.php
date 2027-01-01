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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Migrate;

use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\State;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Trigger;

/**
 * what a migrate run that nobody asked for leaves to an operator,
 * by what made it start; a run an operator started leaves nothing
 *
 * @internal
 */
final readonly class LeftToOperator
{
    /**
     * an extension that runs after one a run left to the operator:
     * `extension`, that one
     */
    public const string RUNS_AFTER_LEFT = Area::NAMESPACE_NAME
        . '/extension runs after one left to the operator';

    /**
     * the states an operator looks into first: the migration threw,
     * broke off, or was undone on purpose
     */
    private const array HELD = [
        State::Failed,
        State::Running,
        State::RollingBack,
        State::RolledBack,
    ];

    private function __construct(
        private ?Trigger $trigger,
    ) {}

    /**
     * @param Trigger|null $trigger null for a run an operator started
     */
    public static function byRunOf(?Trigger $trigger): self
    {
        return new self($trigger);
    }

    /**
     * whether a migration in the state leaves its extension to the operator
     * on the target
     */
    public function holdsAt(State $state): bool
    {
        return null !== $this->trigger && in_array($state, self::HELD, true);
    }

    /**
     * whether the run passes over the migration and goes on with those after
     * it: one declared manual, unless it is of a site that is being created,
     * which has no data yet
     */
    public function passesOver(Extension $extension, MigrationFile $file): bool
    {
        $isTaken = match ($this->trigger) {
            null             => true,
            Trigger::NewSite => TargetKind::Site === $file->targetKind,
            Trigger::Check   => false,
        };

        return ! $isTaken
            && $extension->declarations->manual->has($file->name);
    }

    /**
     * whether the extension is left to the operator whole:
     * a run that a check started takes those alone that migrate automatically,
     * one on a site that is being created takes every extension
     */
    public function includes(Extension $extension): bool
    {
        return Trigger::Check === $this->trigger
            && ! $extension->declarations->isAutomatic;
    }

    /**
     * why an extension is held back that runs after one left to the operator
     */
    public static function runsAfterLeft(ExtensionId $left): Reason
    {
        return new Reason(
            self::RUNS_AFTER_LEFT,
            ['extension' => $left->value],
        );
    }
}
