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

namespace Polunich\Mihratsiia\Core\Site\Presentation;

use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Shared\Presentation\Wordings;
use Polunich\Mihratsiia\Core\Site\Domain\UnreachedException;

/**
 * a reason in the words of whoever reads it:
 * why no process of a site served a call (`ofModule()`),
 * and through `of()` every other reason as the shared kernel words it
 *
 * @internal
 */
final class Wording
{
    private function __construct() {}

    public static function of(Reason $reason): string
    {
        return new Wordings(
            [QualifiedName::PLATFORM_NAMESPACE => [self::ofModule(...)]],
        )->of(
            $reason,
        );
    }

    /**
     * the words of a reason this module tells, null for any other
     */
    public static function ofModule(Reason $reason): ?string
    {
        $address = $reason->text('address');

        return match ($reason->code) {
            UnreachedException::UNREACHABLE => sprintf(
                /* translators: 1: the address of a site,
                 * 2: why the request failed, as the transport told it */
                __('the server could not reach %1$s: %2$s', 'mihratsiia-core'),
                $address,
                $reason->text('detail'),
            ),
            UnreachedException::PROCESSES_DISABLED => sprintf(
                /* translators: %s: the address of a site */
                __(
                    'the server could not reach %s: PHP may not start a process, as proc_open() is disabled',
                    'mihratsiia-core',
                ),
                $address,
            ),
            UnreachedException::PROCESS_NOT_STARTED => sprintf(
                /* translators: %s: the address of a site */
                __(
                    'the server could not reach %s: PHP could not start a WP-CLI process',
                    'mihratsiia-core',
                ),
                $address,
            ),
            UnreachedException::PROGRAM_UNKNOWN => sprintf(
                /* translators: %s: the address of a site */
                __(
                    'the server could not reach %s: the WP-CLI script is unknown, as $argv[0] is not set',
                    'mihratsiia-core',
                ),
                $address,
            ),
            UnreachedException::NO_ANSWER => sprintf(
                /* translators: 1: the address of a site,
                 * 2: the exit code of a process */
                __(
                    'the server got no result from %1$s: the WP-CLI process of the site ended with exit code %2$d and no answer',
                    'mihratsiia-core',
                ),
                $address,
                $reason->number('exitCode'),
            ),
            UnreachedException::SITE_NOT_FOUND => sprintf(
                /* translators: %d: the id of a site */
                __('the network has no site %d', 'mihratsiia-core'),
                $reason->number('site'),
            ),
            UnreachedException::OTHER_NETWORK => sprintf(
                /* translators: %d: the id of a site */
                __(
                    'the server could not reach site %d: it belongs to another network',
                    'mihratsiia-core',
                ),
                $reason->number('site'),
            ),
            UnreachedException::OTHER_SITE => sprintf(
                /* translators: 1: the id of the site a call is for,
                 * 2: the id of the site whose process its address reached */
                __(
                    'the server could not reach site %1$d: its address leads to a process of site %2$d',
                    'mihratsiia-core',
                ),
                $reason->number('site'),
                $reason->number('reachedSite'),
            ),
            UnreachedException::ANSWERED => self::answered(
                $address,
                $reason->number('status'),
                $reason->text('detail'),
            ),
            UnreachedException::REDIRECTED => sprintf(
                /* translators: 1: the address of a site,
                 * 2: an HTTP status code, 3: the address it redirects to */
                __(
                    'the server got no result from %1$s: it answered %2$d, a redirect to %3$s, which a loopback does not follow',
                    'mihratsiia-core',
                ),
                $address,
                $reason->number('status'),
                $reason->text('location'),
            ),
            UnreachedException::MALFORMED => sprintf(
                /* translators: 1: the address of a site,
                 * 2: what was wrong with its answer, in english */
                __(
                    'the server got no result from %1$s that the Mihratsiia core reads: %2$s',
                    'mihratsiia-core',
                ),
                $address,
                $reason->text('detail'),
            ),
            default => null,
        };
    }

    /**
     * @param string $detail what the site said, empty for nothing
     */
    private static function answered(
        string $address,
        int $status,
        string $detail,
    ): string {
        if ('' === $detail) {
            return sprintf(
                /* translators: 1: the address of a site,
                 * 2: an HTTP status code */
                __(
                    'the server got no result from %1$s: it answered %2$d',
                    'mihratsiia-core',
                ),
                $address,
                $status,
            );
        }

        return sprintf(
            /* translators: 1: the address of a site,
             * 2: an HTTP status code, 3: what the site said */
            __(
                'the server got no result from %1$s: it answered %2$d: %3$s',
                'mihratsiia-core',
            ),
            $address,
            $status,
            $detail,
        );
    }
}
