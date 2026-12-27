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

namespace Polunich\Mihratsiia\Core\Site\Domain;

use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\NetworkId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * a call as one process sends it to the process of another site,
 * with the network the sender acts for and the site it is for:
 * the process that takes it serves its own network and its own site alone
 * (`ServeSentCall`), since the address that reached it may lead to the process
 * of another site
 *
 * @template-covariant A of object
 */
final readonly class SentCall
{
    /**
     * @param SiteId $siteId the site the call is for,
     *                       whose process alone serves it
     * @param Call<A> $call
     */
    public function __construct(
        public NetworkId $networkId,
        public SiteId $siteId,
        public Call $call,
    ) {}

    /**
     * the same with the limits of the call narrowed to the bound
     * (`Call::narrowedTo()`)
     *
     * @return self<A>
     */
    public function narrowedTo(Limits $bound): self
    {
        return new self(
            $this->networkId,
            $this->siteId,
            $this->call->narrowedTo($bound),
        );
    }
}
