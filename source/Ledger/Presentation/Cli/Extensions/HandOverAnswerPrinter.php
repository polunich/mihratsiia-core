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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Extensions;

use Override;
use Polunich\Mihratsiia\Core\Job\Domain\Job;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Perform\AnswerPrinter;
use Polunich\Mihratsiia\Core\Ledger\Domain\HandOver\HandOverReport;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations\ReportPrinter;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Owner;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;

/**
 * the lines of `wp mihratsiia migration hand-over`:
 * what the hand-over refused, whether the id belonged to the code already,
 * and from which owner to which it was handed over
 *
 * @implements AnswerPrinter<HandOverReport>
 */
final class HandOverAnswerPrinter implements AnswerPrinter
{
    private ?HandOverReport $answer = null;

    public function __construct(
        private readonly ExtensionId $extensionId,
        private readonly Console $console,
        private readonly ReportPrinter $reports,
    ) {}

    #[Override]
    public function print(object $answer): void
    {
        $this->answer = $answer;

        $this->reports->refusals($answer->refusals());

        if (
            null !== $answer->owner
            && ! $answer->hasChangedOwner()
        ) {
            $this->console->warning(
                sprintf(
                    'extension "%s" already belongs to the %s',
                    $answer->extensionId->value,
                    self::owner($answer->owner),
                ),
            );
        }
    }

    #[Override]
    public function summary(Job $job): string
    {
        $answer = $this->answer;

        if (null === $answer?->owner) {
            return sprintf(
                'extension "%s" not handed over',
                $this->extensionId->value,
            );
        }

        if (! $answer->hasChangedOwner()) {
            return 'nothing to hand over';
        }

        if (null === $answer->previousOwner) {
            return sprintf(
                'extension "%s" recorded as belonging to the %s',
                $this->extensionId->value,
                self::owner($answer->owner),
            );
        }

        return sprintf(
            'extension "%s" handed over from the %s to the %s',
            $this->extensionId->value,
            self::owner($answer->previousOwner),
            self::owner($answer->owner),
        );
    }

    private static function owner(Owner $owner): string
    {
        return $owner->kind->value . ' ' . $owner->location;
    }
}
