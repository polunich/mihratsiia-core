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

use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Parameters;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\ObjectCodec;

/**
 * the parameters of one kind of job as the REST API writes them
 * in the attribute `parameters` of a job, told apart from the other kinds'
 * by their member `kind`; written by the module that adds the kind. the site
 * filter is the attribute `siteFilter` of every job, not a member of these.
 * a client starts a job of the kind only where the shape reads the parameters
 * from the members too (`StartableJobParametersShape`)
 *
 * @template P of Parameters<object>
 */
interface JobParametersShape
{
    /**
     * the kind of job (`Kind::name()`), the value of the member `kind`
     */
    public function kind(): string;

    /**
     * @return class-string<P>
     */
    public function parametersClass(): string;

    /**
     * the members of the kind, `kind` among them pinned to its value
     */
    public function codec(): ObjectCodec;

    /**
     * @param P $parameters
     *
     * @return array<string, mixed> the members as `codec()` encodes them,
     *                              `kind` among them
     */
    public function members(Parameters $parameters): array;
}
