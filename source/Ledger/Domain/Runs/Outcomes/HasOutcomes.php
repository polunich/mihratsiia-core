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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes;

use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;

/**
 * the outcome of each migration a run ran on a target, and what it refused
 */
trait HasOutcomes
{
    /**
     * @var list<Outcome>
     */
    private readonly array $outcomes;

    /**
     * @var list<Refusal>
     */
    private readonly array $refusals;

    /**
     * what each migration came to on each target the run reached,
     * in the order it recorded them
     *
     * @return list<Outcome>
     */
    public function outcomes(): array
    {
        return $this->outcomes;
    }

    /**
     * the outcomes that came to one result
     *
     * @return list<Outcome>
     */
    public function outcomesWith(Result $result): array
    {
        return array_values(
            array_filter(
                $this->outcomes,
                static fn(Outcome $outcome): bool
                    => $result === $outcome->result,
            ),
        );
    }

    /**
     * the migrations that failed
     */
    public function failedCount(): int
    {
        return count($this->outcomesWith(Result::Failed));
    }

    /**
     * what the run would not touch, and why
     *
     * @return list<Refusal>
     */
    public function refusals(): array
    {
        return $this->refusals;
    }
}
