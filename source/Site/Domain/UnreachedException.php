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

use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use RuntimeException;
use Throwable;

/**
 * no process of a site served a call: none could be reached,
 * the one reached serves another network, or it answered with nothing
 * the core reads.
 * a process that was reached and failed is told by what it threw (`Processes`)
 *
 * @api
 */
final class UnreachedException extends RuntimeException implements Explained
{
    /**
     * the request to the site failed: `address`, `detail`,
     * as the transport told it
     */
    public const string UNREACHABLE = QualifiedName::PLATFORM_NAMESPACE
        . '/site unreachable';

    /**
     * this process may start no other: `address`
     */
    public const string PROCESSES_DISABLED = QualifiedName::PLATFORM_NAMESPACE
        . '/processes disabled';

    /**
     * this process could not start one of the site: `address`
     */
    public const string PROCESS_NOT_STARTED = QualifiedName::PLATFORM_NAMESPACE
        . '/process not started';

    /**
     * the program to start a process of the site with is unknown: `address`
     */
    public const string PROGRAM_UNKNOWN = QualifiedName::PLATFORM_NAMESPACE
        . '/program unknown';

    /**
     * the process of the site ended without an answer:
     * `address`, `exitCode`
     */
    public const string NO_ANSWER = QualifiedName::PLATFORM_NAMESPACE
        . '/process ended without an answer';

    /**
     * the network has no site of the id: `site`
     */
    public const string SITE_NOT_FOUND = QualifiedName::PLATFORM_NAMESPACE
        . '/site not found';

    /**
     * the site belongs to another network than the one the call is made for:
     * `site`, its id
     */
    public const string OTHER_NETWORK = QualifiedName::PLATFORM_NAMESPACE
        . '/site of another network';

    /**
     * the address of the site led to a process of another site, as its `home`
     * option or a filter of its address does: `site`, the id of the site
     * the call is for, `reachedSite`, the id of the site whose process
     * the address reached
     */
    public const string OTHER_SITE = QualifiedName::PLATFORM_NAMESPACE
        . '/process of another site';

    /**
     * the site answered with a status and no result: `address`, `status`,
     * `detail`, what it said, empty for nothing
     */
    public const string ANSWERED = QualifiedName::PLATFORM_NAMESPACE
        . '/site answered without a result';

    /**
     * the site answered with the address of another place,
     * which is not followed: `address`, `status`, `location`
     */
    public const string REDIRECTED = QualifiedName::PLATFORM_NAMESPACE
        . '/site redirected';

    /**
     * the site answered with nothing the core reads: `address`, `detail`,
     * what was wrong with it
     */
    public const string MALFORMED = QualifiedName::PLATFORM_NAMESPACE
        . '/site answered malformed';

    private function __construct(
        public readonly Reason $reason,
        ?Throwable $previous = null,
    ) {
        parent::__construct($reason->summary(), previous: $previous);
    }

    /**
     * @internal
     *
     * @param string $detail why, as the transport told it
     */
    public static function unreachable(string $address, string $detail): self
    {
        return new self(new Reason(
            self::UNREACHABLE,
            ['address' => $address, 'detail' => $detail],
        ));
    }

    /**
     * @internal
     */
    public static function processesDisabled(string $address): self
    {
        return new self(new Reason(
            self::PROCESSES_DISABLED,
            ['address' => $address],
        ));
    }

    /**
     * @internal
     */
    public static function processNotStarted(string $address): self
    {
        return new self(new Reason(
            self::PROCESS_NOT_STARTED,
            ['address' => $address],
        ));
    }

    /**
     * @internal
     */
    public static function programUnknown(string $address): self
    {
        return new self(new Reason(
            self::PROGRAM_UNKNOWN,
            ['address' => $address],
        ));
    }

    /**
     * @internal
     */
    public static function noAnswer(string $address, int $exitCode): self
    {
        return new self(new Reason(
            self::NO_ANSWER,
            ['address' => $address, 'exitCode' => $exitCode],
        ));
    }

    /**
     * @internal
     */
    public static function siteNotFound(SiteId $siteId): self
    {
        return new self(new Reason(
            self::SITE_NOT_FOUND,
            ['site' => $siteId->value],
        ));
    }

    /**
     * @internal
     */
    public static function otherNetwork(SiteId $siteId): self
    {
        return new self(new Reason(
            self::OTHER_NETWORK,
            ['site' => $siteId->value],
        ));
    }

    /**
     * @internal
     *
     * @param SiteId $reachedSiteId the site whose process the address reached
     */
    public static function otherSite(
        SiteId $siteId,
        SiteId $reachedSiteId,
    ): self {
        return new self(new Reason(
            self::OTHER_SITE,
            [
                'site'        => $siteId->value,
                'reachedSite' => $reachedSiteId->value,
            ],
        ));
    }

    /**
     * the refusal of a process of the site, as that process told it
     *
     * @internal
     */
    public static function refused(Reason $reason): self
    {
        return new self($reason);
    }

    /**
     * @internal
     *
     * @param string $detail what the site said, empty for nothing
     */
    public static function answered(
        string $address,
        int $status,
        string $detail,
    ): self {
        return new self(new Reason(
            self::ANSWERED,
            [
                'address' => $address,
                'status'  => $status,
                'detail'  => $detail,
            ],
        ));
    }

    /**
     * @internal
     */
    public static function redirected(
        string $address,
        int $status,
        string $location,
    ): self {
        return new self(new Reason(
            self::REDIRECTED,
            [
                'address'  => $address,
                'status'   => $status,
                'location' => $location,
            ],
        ));
    }

    /**
     * @internal
     *
     * @param string $detail what was wrong with the answer
     */
    public static function malformed(
        string $address,
        string $detail,
        ?Throwable $previous = null,
    ): self {
        return new self(
            new Reason(
                self::MALFORMED,
                ['address' => $address, 'detail' => $detail],
            ),
            $previous,
        );
    }
}
