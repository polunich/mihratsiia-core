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

namespace Polunich\Mihratsiia\Core\Migration\Application\Calls;

use Polunich\Mihratsiia\Core\Migration\Domain\Queries\QueryFailedException;
use Polunich\Mihratsiia\Core\Migration\Domain\Queries\QueryGuard;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;

/**
 * runs a call into the code of an extension at the site of its target,
 * the one the process serves where the target is above the sites.
 * code that visits other sites may leave the process at one of them,
 * as where it throws in between: the switch ends with the call,
 * so the call after it does not write to the tables of that site.
 * it is kept apart from the request (`CallIsolation`) at that site,
 * as each site has a language of its own
 *
 * @internal
 */
final readonly class CallAtTarget
{
    public function __construct(
        private QueryGuard $queryGuard,
        private Sites $sites,
        private CallIsolation $isolation,
    ) {}

    /**
     * @template T
     *
     * @param callable(): T $call
     *
     * @param-immediately-invoked-callable $call
     *
     * @return T
     *
     * @throws QueryFailedException when a query of the call failed
     */
    public function __invoke(Target $target, callable $call): mixed
    {
        $guarded = fn(): mixed => $this->queryGuard->run($call);
        $apart   = fn(): mixed => $this->isolation->run($guarded);

        return $target->isSite()
            ? $this->sites->switchTo($target->siteId, $apart)
            : $this->sites->switchBack($apart);
    }
}
