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

namespace Polunich\Mihratsiia\Core\Job\Domain\Deletion;

use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use RuntimeException;

/**
 * a deletion of jobs refused,
 * so none of them went, with every reason that keeps one of them:
 * no job of an id, a job a step of which may still be under way,
 * or what a module keeps of a job; each reason names its job by `job`
 *
 * @api
 */
final class DeletionRefusedException extends RuntimeException
{
    /**
     * a step of the job may still write rows naming it once it is gone:
     * a process performs it, or it recorded activity within the silence
     * of the policy. `job`, and `seconds`, that silence
     */
    public const string UNDER_WAY = QualifiedName::PLATFORM_NAMESPACE
        . '/job under way';

    /**
     * @param non-empty-list<Reason> $reasons
     */
    private function __construct(public readonly array $reasons)
    {
        parent::__construct(sprintf(
            'none of the jobs was deleted: %s',
            implode(
                '; ',
                array_map(
                    static fn(Reason $reason): string => $reason->summary(),
                    $reasons,
                ),
            ),
        ));
    }

    /**
     * @internal
     *
     * @param non-empty-list<Reason> $reasons
     */
    public static function withReasons(array $reasons): self
    {
        return new self($reasons);
    }
}
