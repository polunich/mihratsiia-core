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

namespace Polunich\Mihratsiia\Core\Shared\Domain\Paging;

use Closure;

/**
 * a window of a list: its items, whether it is the last of the list,
 * and the size of the whole list where it was counted
 *
 * @template T
 *
 * @api
 */
final readonly class Page
{
    /**
     * @param list<T> $items
     * @param int|null $totalCount the size of the whole list,
     *                             null where it was not counted
     */
    public function __construct(
        public array $items,
        public ?int $totalCount,
        public bool $isLast,
    ) {}

    /**
     * the page of a list that holds nothing, whatever its window
     *
     * @internal
     *
     * @return self<never>
     */
    public static function ofNone(bool $isTotalCountRequested): self
    {
        return new self([], $isTotalCountRequested ? 0 : null, isLast: true);
    }

    /**
     * @internal
     *
     * @template R
     *
     * @param Closure(T): R $mapping
     *
     * @param-immediately-invoked-callable $mapping
     *
     * @return self<R>
     */
    public function map(Closure $mapping): self
    {
        return new self(
            array_map($mapping, $this->items),
            $this->totalCount,
            isLast: $this->isLast,
        );
    }
}
