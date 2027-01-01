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

namespace Polunich\Mihratsiia\Core\Site\Presentation\Cli;

use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\EntryPoint;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Window;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Output;
use Polunich\Mihratsiia\Core\Shared\Presentation\WholeNumber;
use Polunich\Mihratsiia\Core\Site\Domain\SiteFields;

/**
 * the options of one command as WP-CLI parsed them by its synopsis,
 * read by the rules of the core: a value that breaks one ends the command
 * with what is wrong
 */
final readonly class Options
{
    /**
     * @param array<string, mixed> $values
     */
    public function __construct(
        private array $values,
        private Console $console,
    ) {}

    /**
     * WP-CLI, as the user its global `--user` names, none without it
     */
    public static function origin(): Origin
    {
        return new Origin(EntryPoint::Cli, get_current_user_id());
    }

    public function coversAllSites(): bool
    {
        return true === ($this->values['all-sites'] ?? false);
    }

    public function isConfirmed(): bool
    {
        return true === ($this->values['yes'] ?? false);
    }

    /**
     * how the rows print: `--format`, a table where it is not given,
     * and the fields `--fields` or `--field` narrow them to
     */
    public function output(): Output
    {
        return new Output(
            $this->text('format') ?? 'table',
            $this->fieldNames(),
            $this->text('field'),
        );
    }

    /**
     * the sites of a job: every site that is not blocked with `--all-sites`,
     * null, this process's own otherwise
     */
    public function sites(SiteId $servedSiteId): ?Filter
    {
        return $this->coversAllSites()
            ? null
            : SiteFields::withId($servedSiteId);
    }

    /**
     * the wait for another process to let go of the lock, `--wait`,
     * and the time limit of the work a command asks for, `--time-limit`
     */
    public function limits(): Limits
    {
        $timeLimit = $this->text('time-limit');

        // a number past what a float holds, as `1e400`, is infinite
        if (
            null !== $timeLimit
            && (! is_numeric($timeLimit)
                || (float) $timeLimit <= 0
                || ! is_finite((float) $timeLimit))
        ) {
            $this->console->fail(
                sprintf(
                    '--time-limit is a positive number of seconds, "%s" given',
                    $timeLimit,
                ),
            );
        }

        return new Limits(
            $this->lockWaitSeconds(),
            null === $timeLimit ? null : (float) $timeLimit,
        );
    }

    /**
     * the wait for another process to let go of the lock, `--wait`
     */
    public function lockWaitSeconds(): int
    {
        $wait    = $this->text('wait') ?? '0';
        $seconds = WholeNumber::nonNegative($wait);

        if (null === $seconds) {
            $this->console->fail(
                sprintf(
                    '--wait is a whole number of seconds up to %d, "%s" given',
                    PHP_INT_MAX,
                    $wait,
                ),
            );
        }

        return $seconds;
    }

    /**
     * the window of a list, as WP-CLI's own lists take it: `--offset`,
     * how many items to skip, and `--number`, how many to list at most,
     * every item from the offset on where it is not given
     */
    public function window(): Window
    {
        $offset = $this->text('offset') ?? '0';
        $number = $this->text('number');
        $skip   = WholeNumber::nonNegative($offset);
        $limit  = null === $number ? null : WholeNumber::positive($number);

        if (null === $skip) {
            $this->console->fail(
                sprintf(
                    '--offset is a whole number up to %d, "%s" given',
                    PHP_INT_MAX,
                    $offset,
                ),
            );
        }

        if (null !== $number && null === $limit) {
            $this->console->fail(
                sprintf(
                    '--number is a whole number from 1 to %d, "%s" given',
                    PHP_INT_MAX,
                    $number,
                ),
            );
        }

        return new Window($skip, $limit);
    }

    /**
     * whether the flag of the name was given, as `--dry-run` is
     */
    public function hasFlag(string $name): bool
    {
        return true === ($this->values[$name] ?? false);
    }

    public function text(string $name): ?string
    {
        $value = $this->values[$name] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * @return list<string>|null the comma-separated names of `--fields`,
     *                           null where it is not given
     */
    private function fieldNames(): ?array
    {
        $fields = $this->text('fields');

        if (null === $fields) {
            return null;
        }

        return array_values(
            array_filter(
                array_map(trim(...), explode(',', $fields)),
                static fn(string $name): bool => '' !== $name,
            ),
        );
    }
}
