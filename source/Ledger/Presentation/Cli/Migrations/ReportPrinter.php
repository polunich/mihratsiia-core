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

use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollBackReport;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;

/**
 * the lines the commands of the migrations print of what a run did, in english,
 * as every other line of the commands and of WP-CLI itself
 */
final readonly class ReportPrinter
{
    public function __construct(
        private Console $console,
        private Printer $printer,
    ) {}

    /**
     * each outcome with the lines its migration logged and its error,
     * then the refusals
     */
    public function report(MigrateReport|RollBackReport $report): void
    {
        foreach ($report->outcomes() as $outcome) {
            $this->console->log(sprintf(
                '%-11s %s  %s  (%d ms)',
                $outcome->result->value,
                $outcome->migrationId->label(),
                $outcome->target->label(),
                $outcome->durationMilliseconds,
            ));

            foreach ($outcome->messages as $message) {
                $this->console->log('    ' . $message);
            }

            if (null !== $outcome->error) {
                $this->console->warning(
                    $this->printer->reason($outcome->error),
                );
            }
        }

        $this->refusals($report->refusals());
    }

    /**
     * @param list<Refusal> $refusals
     */
    public function refusals(array $refusals): void
    {
        foreach ($refusals as $refusal) {
            $this->console->warning(
                sprintf(
                    'refused %s: %s%s',
                    $refusal->subject,
                    $this->printer->reason($refusal->reason),
                    self::heldBack($refusal),
                ),
            );
        }
    }

    /**
     * what the refusal holds back, in brackets after its reason;
     * nothing where it holds no migration back
     */
    private static function heldBack(Refusal $refusal): string
    {
        if ([] === $refusal->targetKinds) {
            return '';
        }

        return sprintf(
            ' (holds back migrations of %s)',
            implode(' and of ', array_map(self::named(...), $refusal->targetKinds)),
        );
    }

    private static function named(TargetKind $kind): string
    {
        return match ($kind) {
            TargetKind::Installation => 'the installation',
            TargetKind::Network      => 'the network',
            TargetKind::Site         => 'sites',
        };
    }
}
