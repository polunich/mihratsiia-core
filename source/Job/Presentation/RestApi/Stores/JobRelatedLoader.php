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

// the message of an exception is plain text, which escaping as HTML would alter
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

namespace Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Stores;

use Closure;
use LogicException;
use Override;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\RelatedLoader;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\RelatedLoadRequest;

/**
 * loads what a relationship of a job, or of a site of a job,
 * points at by the loader of the module that contributed it:
 * the library asks the type of the parents for every relationship of it
 *
 * @internal
 *
 * @implements RelatedLoader<object>
 */
final readonly class JobRelatedLoader implements RelatedLoader
{
    /**
     * @param array<
     *     string,
     *     Closure(): RelatedLoader<covariant object>,
     * > $loaders by the name of the relationship
     */
    public function __construct(
        private array $loaders,
    ) {}

    /**
     * @throws LogicException when no module contributed a loader
     *                        of the relationship
     */
    #[Override]
    public function loadRelated(RelatedLoadRequest $request): array
    {
        $loader = $this->loaders[$request->relationship] ?? null;

        if (null === $loader) {
            throw new LogicException(
                sprintf(
                    'no loader of the relationship %s of the type %s is contributed',
                    $request->relationship,
                    $request->type,
                ),
            );
        }

        return $loader()->loadRelated($request);
    }
}
