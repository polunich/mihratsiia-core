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

use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;

/**
 * the kind of target a command creates a file for: `--target-kind`
 */
final readonly class TargetKindOption
{
    public function __construct(
        private Console $console,
    ) {}

    /**
     * the kind `--target-kind` names, null where it is not given;
     * the command fails where it names none
     */
    public function targetKind(Options $options): ?TargetKind
    {
        $value = $options->text('target-kind');

        if (null === $value) {
            return null;
        }

        $targetKind = TargetKind::tryFrom($value);

        if (null === $targetKind) {
            $this->console->fail(
                sprintf(
                    '--target-kind names one of %s, "%s" given',
                    implode(', ', array_column(TargetKind::cases(), 'value')),
                    $value,
                ),
            );
        }

        return $targetKind;
    }
}
