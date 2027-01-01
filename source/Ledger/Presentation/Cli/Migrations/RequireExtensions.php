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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations;

use Closure;
use Polunich\Mihratsiia\Core\Job\Application\Perform\StartAndPerform;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Parameters;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\Step;
use Polunich\Mihratsiia\Core\Ledger\Application\Check\PrepareExtensionCheck;
use Polunich\Mihratsiia\Core\Ledger\Application\Registrations\RequireExtensionSites;
use Polunich\Mihratsiia\Core\Ledger\Domain\Check\CheckParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\SiteRequirement;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Site\Domain\SiteDirectory;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;

/**
 * ends a command that names an extension while none of its sites meets
 * what the command requires of one (`SiteRequirement`).
 * where the last checks tell of no such site, the sites are checked first,
 * in a job of its own (`PrepareExtensionCheck`)
 */
final readonly class RequireExtensions
{
    /**
     * @param Closure(): PrepareExtensionCheck $prepareExtensionCheck
     * @param Closure(): RequireExtensionSites $requireExtensionSites
     * @param Closure(): StartAndPerform $startAndPerform
     * @param Closure(): SiteDirectory $siteDirectory
     */
    public function __construct(
        private Closure $prepareExtensionCheck,
        private Closure $requireExtensionSites,
        private Closure $startAndPerform,
        private Closure $siteDirectory,
        private Console $console,
        private Printer $printer,
    ) {}

    /**
     * @param list<ExtensionId>|null $extensionIds null where the command
     *                                             names none
     * @param Filter|null $siteFilter the sites of the command,
     *                                null for every site of the network
     */
    public function __invoke(
        ?array $extensionIds,
        ?Filter $siteFilter,
        SiteRequirement $requirement,
    ): void {
        $requireSites = ($this->requireExtensionSites)();

        $this->completeOrFail(
            $extensionIds,
            $siteFilter,
            $requirement,
            static fn()
                => $requireSites($extensionIds, $siteFilter, $requirement),
        );
    }

    /**
     * the parameters of a job that names the extensions;
     * the command ends where no site meets the requirement for one of them,
     * or where the preparation fails otherwise
     *
     * @template P of Parameters<object>
     *
     * @param list<ExtensionId>|null $extensionIds as of `__invoke()`
     * @param Filter|null $siteFilter as of `__invoke()`
     * @param Closure(): P $prepare
     *
     * @return P
     */
    public function prepareJob(
        ?array $extensionIds,
        ?Filter $siteFilter,
        SiteRequirement $requirement,
        Closure $prepare,
    ): Parameters {
        return $this->completeOrFail(
            $extensionIds,
            $siteFilter,
            $requirement,
            $prepare,
        );
    }

    /**
     * what the work gives once the sites are checked where they are to be,
     * the command ended with the reason where either fails
     *
     * @template T
     *
     * @param list<ExtensionId>|null $extensionIds
     * @param Closure(): T $work
     *
     * @return T
     */
    private function completeOrFail(
        ?array $extensionIds,
        ?Filter $siteFilter,
        SiteRequirement $requirement,
        Closure $work,
    ): mixed {
        try {
            $check = ($this->prepareExtensionCheck)()(
                $extensionIds,
                $siteFilter,
                $requirement,
            );

            if (null !== $check) {
                $this->check($check);
            }

            return $work();
        } catch (
            LockUnavailableException
            |DatabaseException
            |ListenerFailedException
            |Explained $exception
        ) {
            $this->console->fail($this->printer->failure($exception));
        }
    }

    /**
     * a site whose process could not be asked is told,
     * and stays as its last check left it
     *
     * @throws Explained
     * @throws LockUnavailableException
     * @throws ListenerFailedException
     * @throws DatabaseException
     */
    private function check(CheckParameters $check): void
    {
        $this->console->log(sprintf(
            'checking %d other site(s) for a named extension that none of them is known to have',
            ($this->siteDirectory)()->count($check->siteFilter),
        ));

        ($this->startAndPerform)()(
            $check,
            Options::origin(),
            Limits::unbounded(),
            $this->warn(...),
        );
    }

    /**
     * @throws DatabaseException
     */
    private function warn(Step $step): void
    {
        if (null === $step->siteId || null === $step->reason) {
            return;
        }

        $this->console->warning(
            sprintf(
                'site %s was not checked: %s',
                $this->printer->address($step->siteId),
                $this->printer->reason($step->reason),
            ),
        );
    }
}
