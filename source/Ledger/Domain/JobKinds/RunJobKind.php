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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\JobKinds;

use Override;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Kind;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\SiteAnswer;
use Polunich\Mihratsiia\Core\Ledger\Domain\Forget\ForgetParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Forget\ForgetReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\HandOver\HandOverParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\HandOver\HandOverReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateNetworkParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Repair\RepairNetworkParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Repair\RepairParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Repair\RepairReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollBackParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollBackReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Reports\Report;

/**
 * a kind of job whose call is a run on each site, a migrate run, a repair,
 * a rollback, a hand-over or a forget,
 * which reports what it changed, failed and refused
 *
 * @template A of Report
 *
 * @implements Kind<A>
 */
final readonly class RunJobKind implements Kind
{
    /**
     * @param class-string<A> $answerClass
     */
    private function __construct(
        private string $name,
        private string $answerClass,
    ) {}

    /**
     * @return self<MigrateReport>
     */
    public static function migrate(): self
    {
        return new self(MigrateParameters::KIND, MigrateReport::class);
    }

    /**
     * @return self<MigrateReport>
     */
    public static function migrateNetwork(): self
    {
        return new self(MigrateNetworkParameters::KIND, MigrateReport::class);
    }

    /**
     * @return self<RepairReport>
     */
    public static function repair(): self
    {
        return new self(RepairParameters::KIND, RepairReport::class);
    }

    /**
     * @return self<RepairReport>
     */
    public static function repairNetwork(): self
    {
        return new self(RepairNetworkParameters::KIND, RepairReport::class);
    }

    /**
     * @return self<RollBackReport>
     */
    public static function rollBack(): self
    {
        return new self(RollBackParameters::KIND, RollBackReport::class);
    }

    /**
     * @return self<HandOverReport>
     */
    public static function handOver(): self
    {
        return new self(HandOverParameters::KIND, HandOverReport::class);
    }

    /**
     * @return self<ForgetReport>
     */
    public static function forget(): self
    {
        return new self(ForgetParameters::KIND, ForgetReport::class);
    }

    #[Override]
    public function name(): string
    {
        return $this->name;
    }

    /**
     * one at a time: a run takes the lock of the network,
     * which a second site would wait for
     */
    #[Override]
    public function concurrency(): int
    {
        return 1;
    }

    #[Override]
    public function answerClass(): string
    {
        return $this->answerClass;
    }

    /**
     * a run is done once it went through everything it had to,
     * a migrate run or a rollback stopped at its time limit being called again
     * where it moved its work on;
     * the site comes to what the run did (`Report::conclusion()`)
     */
    #[Override]
    public function answered(object $answer): SiteAnswer
    {
        return new SiteAnswer(
            isComplete: $answer->isComplete(),
            hasProgressed: $answer->hasProgressed(),
            conclusion: $answer->conclusion(),
        );
    }
}
