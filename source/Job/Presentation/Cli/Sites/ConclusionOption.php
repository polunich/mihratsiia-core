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

namespace Polunich\Mihratsiia\Core\Job\Presentation\Cli\Sites;

use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;

/**
 * the conclusions a command keeps the listed records of: `--conclusion`,
 * the words of them comma-separated
 */
final readonly class ConclusionOption
{
    private const string NAME = 'conclusion';

    /**
     * the word for a record that came to nothing yet
     */
    private const string NONE = 'none';

    public function __construct(
        private Console $console,
    ) {}

    /**
     * the conclusions the option names, null among them for `none`;
     * the command fails where a word is none of them
     *
     * @return list<Conclusion|null>|null null for every record,
     *                                    where the option is not given
     */
    public function conclusions(Options $options): ?array
    {
        $value = $options->text(self::NAME);

        if (null === $value) {
            return null;
        }

        $conclusions = [];

        foreach (explode(',', $value) as $word) {
            $conclusion = Conclusion::tryFrom($word);

            if (null === $conclusion && self::NONE !== $word) {
                $this->console->fail(
                    sprintf(
                        '--conclusion names "success", "warning", "error" or "none", "%s" given',
                        $word,
                    ),
                );
            }

            $conclusions[] = $conclusion;
        }

        return $conclusions;
    }
}
