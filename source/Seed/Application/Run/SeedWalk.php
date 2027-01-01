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

namespace Polunich\Mihratsiia\Core\Seed\Application\Run;

use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Presences;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Seed\Domain\Files\SeedFile;
use Polunich\Mihratsiia\Core\Seed\Domain\Job\SeedReport;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\Outcome;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\Outcomes;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\State;
use Polunich\Mihratsiia\Core\Seed\Domain\Refusals\UnseededExtensions;
use Polunich\Mihratsiia\Core\Seed\Domain\Refusals\UnseededReason;
use Polunich\Mihratsiia\Core\Seed\Domain\Selection\SelectedSeeds;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Time\Deadline;

/**
 * one call of a job of seeds as it goes from target to target,
 * the widest first: a seed that fails stops its extension,
 * and those that run after it, on its target and on every one below.
 * the outcomes tell a later call of the job which seeds failed,
 * and it stops the same extensions
 *
 * @internal
 */
final class SeedWalk
{
    /**
     * @var array<array-key, Reason> why each extension was stopped
     *                               on the target at hand or above it,
     *                               by its id
     */
    private array $stopped;

    /**
     * @var list<Outcome>
     */
    private array $outcomes = [];

    /**
     * @var array<array-key, Refusal> by extension id
     */
    private array $refusals = [];

    private bool $isComplete = true;

    public function __construct(
        private readonly SelectedSeeds $seeds,
        private readonly UnseededExtensions $unseeded,
        private readonly Presences $presences,
        private readonly Outcomes $keptOutcomes,
        private readonly RunSeed $runSeed,
        private readonly JobId $jobId,
        private readonly Deadline $deadline,
    ) {
        $this->stopped = $seeds->invalid;
    }

    /**
     * reads what the job has left on the target, and stops the extensions
     * a seed of which failed there
     *
     * @throws DatabaseException
     */
    public function visit(Target $target): SeedsLeft
    {
        $outcomes = $this->keptOutcomes->at($this->jobId, $target);

        foreach ($outcomes as $outcome) {
            if (State::Failed === $outcome->state) {
                $this->stop($outcome);
            }
        }

        $files = [];

        foreach (
            $this->seeds->activeOn($target, $this->presences) as $id => $active
        ) {
            $left = array_values(
                array_filter(
                    $active,
                    static fn(SeedFile $file): bool
                        => self::isLeft($file, $outcomes),
                ),
            );

            if ([] !== $left) {
                $files[$id] = $left;
            }
        }

        return new SeedsLeft($target, $files, $outcomes);
    }

    /**
     * whether a seed of those left may run
     */
    public function hasSeedToRun(SeedsLeft $left): bool
    {
        $targetKind = $left->target->kind();

        foreach ($left->files as $files) {
            if (null === $this->reasonFor($files[0]->extensionId, $targetKind)) {
                return true;
            }
        }

        return false;
    }

    /**
     * runs the seeds left on the target. none begins past the deadline,
     * and an extension that is refused is told all the same
     *
     * @throws DatabaseException
     */
    public function run(SeedsLeft $left): void
    {
        $targetKind = $left->target->kind();

        foreach ($left->files as $files) {
            $extensionId = $files[0]->extensionId;

            if (null === $this->reasonFor($extensionId, $targetKind)) {
                $files = $this->runInOrder($files, $left);
            }

            $reason = $this->reasonFor($extensionId, $targetKind);

            if (null !== $reason && [] !== $files) {
                $this->refuse($extensionId, $reason, $targetKind);
            }
        }
    }

    /**
     * @param list<Refusal> $others what else the call refused
     */
    public function report(array $others): SeedReport
    {
        return new SeedReport(
            $this->outcomes,
            [
                ...$this->seeds->refusals,
                ...array_values($this->refusals),
                ...$others,
            ],
            isComplete: $this->isComplete,
        );
    }

    /**
     * runs the seeds of one extension on the target
     *
     * @param non-empty-list<SeedFile> $files
     *
     * @return list<SeedFile> those after one that failed
     *
     * @throws DatabaseException
     */
    private function runInOrder(array $files, SeedsLeft $left): array
    {
        foreach ($files as $index => $file) {
            if ($this->deadline->hasPassed()) {
                $this->isComplete = false;

                return [];
            }

            $outcome = ($this->runSeed)(
                $file,
                $left->target,
                $left->outcome($file),
                $this->jobId,
                $this->deadline,
            );

            $this->outcomes[] = $outcome;

            if (State::Paused === $outcome->state) {
                $this->isComplete = false;

                return [];
            }

            if (State::Failed === $outcome->state) {
                $this->stop($outcome);

                return array_slice($files, $index + 1);
            }
        }

        return [];
    }

    /**
     * @param array<string, Outcome> $outcomes by the label of the seed
     */
    private static function isLeft(SeedFile $file, array $outcomes): bool
    {
        $outcome = $outcomes[$file->id()->label()] ?? null;

        return null === $outcome || $outcome->state->isLeft();
    }

    private function stop(Outcome $failed): void
    {
        $this->stopped[$failed->seedId->extensionId->value]
            = UnseededReason::seedFailed($failed->seedId, $failed->target);
    }

    private function reasonFor(
        ExtensionId $extensionId,
        TargetKind $targetKind,
    ): ?Reason {
        return $this->unseeded->reasonFor(
            $extensionId,
            $targetKind,
            $this->stopped,
        );
    }

    private function refuse(
        ExtensionId $extensionId,
        Reason $reason,
        TargetKind $targetKind,
    ): void {
        $refusal = $this->refusals[$extensionId->value]
            ?? Refusal::ofExtension($extensionId, $reason);

        $this->refusals[$extensionId->value] = $refusal->holdingBackAlso(
            [$targetKind],
        );
    }
}
