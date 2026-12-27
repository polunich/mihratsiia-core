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
use Polunich\Mihratsiia\Core\Ledger\Domain\Forget\ForgetReport;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations\ReportPrinter;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Owner;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;

/**
 * the lines of `wp mihratsiia migration forget`:
 * each migration the forget forgot and what it refused,
 * and how many it forgot with which owner
 *
 * @implements AnswerPrinter<ForgetReport>
 */
final class ForgetAnswerPrinter implements AnswerPrinter
{
    private ?ForgetReport $answer = null;

    public function __construct(
        private readonly ExtensionId $extensionId,
        private readonly Console $console,
        private readonly ReportPrinter $reports,
    ) {}

    #[Override]
    public function print(object $answer): void
    {
        $this->answer = $answer;

        foreach ($answer->forgottenMigrationIds as $migrationId) {
            $this->console->log('forgotten  ' . $migrationId->label());
        }

        $this->reports->refusals($answer->refusals());
    }

    #[Override]
    public function summary(Job $job): string
    {
        $answer = $this->answer;

        if (null === $answer || [] !== $answer->refusals()) {
            return sprintf(
                'extension "%s" not forgotten',
                $this->extensionId->value,
            );
        }

        if (0 === $answer->changedCount()) {
            return 'nothing to forget';
        }

        return sprintf(
            'extension "%s" forgotten: %d migration(s)%s',
            $this->extensionId->value,
            count($answer->forgottenMigrationIds),
            self::ownerClause($answer->forgottenOwner, ''),
        );
    }

    /**
     * the owner of the id as a line names it after the id
     *
     * @param string $noOwner the text the line has where there is no owner
     */
    public static function ownerClause(?Owner $owner, string $noOwner): string
    {
        if (null === $owner) {
            return $noOwner;
        }

        return sprintf(
            ' and its owner, the %s %s',
            $owner->kind->value,
            $owner->location,
        );
    }
}
