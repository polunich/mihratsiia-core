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

namespace Polunich\Mihratsiia\Core\Shared\Presentation;

use Closure;
use LogicException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;

/**
 * the words of the reasons a reader may meet, from the modules that tell them:
 * a reason goes to the modules of the namespace of its code (`QualifiedName`),
 * and no other, so two owners may each have a code of one local name.
 * each module words its own codes and no other (`ofModule()` of its wording),
 * the first of the namespace that words a code gives its words, and a code none
 * of them words is worded as the shared kernel words it (`Wording`)
 *
 * @internal
 */
final readonly class Wordings
{
    /**
     * @param array<
     *     string,
     *     list<Closure(Reason): ?string>,
     * > $namespaces the wordings of the modules by the namespace of their
     *               owner, each null for a code not its own
     *
     * @throws LogicException when a key is no namespace
     */
    public function __construct(
        private array $namespaces,
    ) {
        foreach (array_keys($namespaces) as $namespace) {
            QualifiedName::checkNamespace((string) $namespace);
        }
    }

    public function of(Reason $reason): string
    {
        $namespace = QualifiedName::namespaceOf($reason->code);

        foreach ($this->namespaces[$namespace] ?? [] as $ofModule) {
            $words = $ofModule($reason);

            if (null !== $words) {
                return $words;
            }
        }

        return Wording::of($reason);
    }
}
