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

use Override;
use Polunich\Mihratsiia\Core\Job\Domain\Job;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Perform\AnswerPrinter;
use Polunich\Mihratsiia\Core\Ledger\Domain\Repair\RepairReport;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;

/**
 * the lines of `wp mihratsiia migration repair`:
 * each migration a site realigned or marked deleted, each site and network
 * that no longer exists it forgot and what it refused,
 * and how many of each the sites changed together
 *
 * @implements AnswerPrinter<RepairReport>
 */
final class RepairAnswerPrinter implements AnswerPrinter
{
    private int $realignedCount = 0;

    private int $deletedCount = 0;

    private int $forgottenCount = 0;

    public function __construct(
        private readonly Console $console,
        private readonly ReportPrinter $reports,
    ) {}

    #[Override]
    public function print(object $answer): void
    {
        foreach ($answer->realignedMigrationIds as $migrationId) {
            $this->console->log('realigned  ' . $migrationId->label());
        }

        foreach ($answer->deletedMigrationIds as $migrationId) {
            $this->console->log('deleted  ' . $migrationId->label());
        }

        foreach ($answer->forgottenTargets as $forgotten) {
            $this->console->log(sprintf(
                'forgotten  %s, %d migration(s)',
                $forgotten->target->label(),
                $forgotten->migrationCount,
            ));
        }

        $this->reports->refusals($answer->refusals());

        $this->realignedCount += count($answer->realignedMigrationIds);
        $this->deletedCount += count($answer->deletedMigrationIds);
        $this->forgottenCount += count($answer->forgottenTargets);
    }

    #[Override]
    public function summary(Job $job): string
    {
        return sprintf(
            '%d checksum(s) realigned, %d migration(s) marked deleted, %d gone site(s) and network(s) forgotten',
            $this->realignedCount,
            $this->deletedCount,
            $this->forgottenCount,
        );
    }
}
