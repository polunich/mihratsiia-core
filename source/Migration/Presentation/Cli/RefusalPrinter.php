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

namespace Polunich\Mihratsiia\Core\Migration\Presentation\Cli;

use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;

/**
 * the lines a command prints of the extensions a run refused, in english,
 * as every other line of the commands and of WP-CLI itself
 */
final readonly class RefusalPrinter
{
    /**
     * @param string $recordsName what a refusal holds back, in the plural
     */
    public function __construct(
        private Console $console,
        private Printer $printer,
        private string $recordsName,
    ) {}

    /**
     * @param list<Refusal> $refusals
     */
    public function print(array $refusals): void
    {
        foreach ($refusals as $refusal) {
            $this->console->warning(
                sprintf(
                    'refused %s: %s%s',
                    $refusal->subject,
                    $this->printer->reason($refusal->reason),
                    $this->heldBack($refusal),
                ),
            );
        }
    }

    /**
     * what the refusal holds back, in brackets after its reason;
     * nothing where it holds nothing back
     */
    private function heldBack(Refusal $refusal): string
    {
        if ([] === $refusal->targetKinds) {
            return '';
        }

        return sprintf(
            ' (holds back %s of %s)',
            $this->recordsName,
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
