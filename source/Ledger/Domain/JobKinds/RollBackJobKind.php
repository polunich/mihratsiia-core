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
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Kind;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\SiteAnswer;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\RollBackJobParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\RollBackNetworkParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollBackReport;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * a kind of job that undoes the runs of another one, a run a call.
 * a site whose rollback failed or was refused ends the job:
 * the sites after it stay as the job to undo left them,
 * and so do the targets above the sites
 *
 * @implements Kind<RollBackReport>
 */
final readonly class RollBackJobKind implements Kind
{
    /**
     * a site whose rollback failed or was refused,
     * for the reason that its own run keeps
     */
    public const string NOT_ROLLED_BACK = Area::NAMESPACE_NAME
        . '/site not rolled back';

    private function __construct(private string $name) {}

    public static function ofSites(): self
    {
        return new self(RollBackJobParameters::KIND);
    }

    public static function ofNetwork(): self
    {
        return new self(RollBackNetworkParameters::KIND);
    }

    #[Override]
    public function name(): string
    {
        return $this->name;
    }

    /**
     * one at a time: a rollback takes the lock of the network,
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
        return RollBackReport::class;
    }

    #[Override]
    public function answered(object $answer): SiteAnswer
    {
        $conclusion = $answer->conclusion();

        return new SiteAnswer(
            isComplete: $answer->isComplete(),
            hasProgressed: $answer->hasProgressed(),
            conclusion: $conclusion,
            stopReason: Conclusion::Success === $conclusion
                ? null
                : new Reason(self::NOT_ROLLED_BACK),
        );
    }
}
