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

namespace Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Parameters;

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Parameters;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;

/**
 * the shape of the parameters of a kind of job a client of the REST API
 * may start, which reads them from the members as well
 *
 * @template P of Parameters<object>
 *
 * @extends JobParametersShape<P>
 */
interface StartableJobParametersShape extends JobParametersShape
{
    /**
     * whether a client names the sites of the job; a kind whose work chooses
     * them takes no filter
     */
    public function takesSiteFilter(): bool;

    /**
     * @param array<int|string, mixed> $members as `codec()` decoded them
     * @param Filter|null $siteFilter the sites the job covers,
     *                                every site that is not blocked
     *                                where it is null;
     *                                null for a kind that takes none
     *
     * @return P
     *
     * @throws InvalidArgumentException when an id among the members
     *                                  breaks its rule
     * @throws Explained what the choice of the sites explains
     * @throws DatabaseException
     * @throws ListenerFailedException when the code of an extension fails
     *                                 as the sites are chosen
     */
    public function parameters(array $members, ?Filter $siteFilter): Parameters;
}
