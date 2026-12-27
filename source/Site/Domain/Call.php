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

/**
 * what a process of a site is asked to do,
 * as one value whichever process serves it: a call of a kind (`kind()`)
 * is served in this process by the handler of its kind (`CallHandler`),
 * and carried to the process of another site by the codec of its kind.
 * a call holds only what serving it reads:
 * the site is the serving process's own, never a part of the call
 *
 * @template-covariant A of object
 */
interface Call
{
    /**
     * the kind the handler and the codec of the call are registered by
     */
    public function kind(): string;

    /**
     * @return class-string<A> what a process answers the call with
     */
    public function answerClass(): string;

    /**
     * the same call within its limits narrowed to the bound
     * (`Limits::narrowedTo()`); a call that carries no limits is itself
     */
    public function narrowedTo(Limits $bound): static;
}
