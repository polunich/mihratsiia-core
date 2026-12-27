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

namespace Polunich\Mihratsiia\Core\Job\Infrastructure;

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Parameters;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use UnexpectedValueException;

/**
 * the members of the parameters of one kind of job as its row keeps them
 * beside its kind, and back, written by the module that adds the kind;
 * the site filter is the platform's to keep (`StoredParameters`)
 *
 * @template P of Parameters<object>
 */
interface ParametersCodec
{
    /**
     * the kind of job whose parameters it keeps (`Kind::name()`)
     */
    public function kind(): string;

    /**
     * @return class-string<P>
     */
    public function parametersClass(): string;

    /**
     * @param P $parameters
     *
     * @return array<string, mixed> the members of the kind,
     *                              without the site filter
     */
    public function encode(Parameters $parameters): array;

    /**
     * @param array<array-key, mixed> $stored the members the row keeps
     * @param Filter|null $siteFilter the sites of the job, read by the platform
     *
     * @return P
     *
     * @throws UnexpectedValueException when the members
     *                                  are not those `encode()` writes
     * @throws InvalidArgumentException when an id or a count among them
     *                                  breaks its rule
     */
    public function decode(array $stored, ?Filter $siteFilter): Parameters;
}
