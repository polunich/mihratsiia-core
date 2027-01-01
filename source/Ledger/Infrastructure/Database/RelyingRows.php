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

namespace Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database;

use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Scope;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\State;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;

/**
 * the rows of the ledger whose migrations rely on those they need
 * (`Entry::reliesOnOthers()`), on a target and on those below it,
 * as a condition on the columns of a statement
 */
final readonly class RelyingRows
{
    public function __construct(
        private Connection $connection,
        private TargetScope $targetScope,
    ) {}

    /**
     * @param RunId|JobId|null $except the run, or the job of the runs,
     *                                 that applied the rows left out,
     *                                 null for none
     */
    public function from(
        Target $target,
        RunId|JobId|null $except,
    ): Fragment {
        $conditions = [
            Fragment::joined(
                '',
                '(',
                self::inStates(State::relying(hasRemains: false)),
                ' OR ((`applying_run_id` IS NOT NULL'
                    . ' OR `progress` IS NOT NULL) AND ',
                self::inStates(State::relying(hasRemains: true)),
                '))',
            ),
            $this->scope($target),
        ];

        if (null !== $except) {
            $conditions[] = $this->notAppliedBy($except);
        }

        return Fragment::joined(' AND ', ...$conditions);
    }

    /**
     * @param list<State> $states
     */
    private static function inStates(array $states): Fragment
    {
        $values = array_map(
            static fn(State $state): string => $state->value,
            $states,
        );

        return new Fragment(
            '`state` IN (' . Connection::placeholders($values) . ')',
            $values,
        );
    }

    private function notAppliedBy(RunId|JobId $applying): Fragment
    {
        if ($applying instanceof RunId) {
            return new Fragment(
                'NOT (`applying_run_id` <=> %d)',
                [$applying->value],
            );
        }

        return new Fragment(
            '(`applying_run_id` IS NULL OR `applying_run_id` NOT IN ('
                . 'SELECT `run`.`id` FROM %i AS `run`'
                . ' WHERE `run`.`job_id` = %d))',
            [
                $this->connection->tableName(WpdbRuns::NAME),
                $applying->value,
            ],
        );
    }

    /**
     * the target and those below it: below a network lie its sites
     */
    private function scope(Target $target): Fragment
    {
        return match ($target->kind()) {
            TargetKind::Installation => $this->targetScope->anyOf(Scope::cases()),
            TargetKind::Network      => $this->targetScope->of(Scope::Network),
            TargetKind::Site         => new Fragment(
                '(`target_kind` = %s AND `target_id` = %d)',
                [$target->kind()->value, $target->id()],
            ),
        };
    }
}
