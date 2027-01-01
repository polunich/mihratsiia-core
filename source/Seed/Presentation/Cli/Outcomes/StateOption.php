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

namespace Polunich\Mihratsiia\Core\Seed\Presentation\Cli\Outcomes;

use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\State;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;

/**
 * `--state`, comma-separated: the states a command lists the outcomes of
 */
final readonly class StateOption
{
    public function __construct(
        private Console $console,
    ) {}

    /**
     * the states the option names;
     * the command fails where a word is none of them
     *
     * @return list<State>|null null for every outcome,
     *                          where the option is not given
     */
    public function states(Options $options): ?array
    {
        $value = $options->text('state');

        if (null === $value) {
            return null;
        }

        return array_map($this->state(...), explode(',', $value));
    }

    private function state(string $word): State
    {
        $state = State::tryFrom($word);

        if (null === $state) {
            $this->console->fail(
                sprintf(
                    '--state names one or more of %s, "%s" given',
                    implode(', ', array_column(State::cases(), 'value')),
                    $word,
                ),
            );
        }

        return $state;
    }
}
