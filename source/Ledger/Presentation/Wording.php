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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation;

use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan\CheckDependents;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan\CheckRollback;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\UndoRun;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunDeletionRefusals;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunLockHolders;
use Polunich\Mihratsiia\Core\Ledger\Domain\Dependencies\UnmetDependency;
use Polunich\Mihratsiia\Core\Ledger\Domain\JobKinds\RollBackJobKind;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\RunScope;
use Polunich\Mihratsiia\Core\Ledger\Domain\Owners\Ownership;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\RefusedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\AutomaticExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Removals\UnappliedRemovals;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\JobRollbackRefusedException;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\NotFoundException;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Runs;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\ServedSites;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntry;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Presentation\Wording as MigrationWording;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Shared\Presentation\Wording as SharedWording;
use Polunich\Mihratsiia\Core\Shared\Presentation\Wordings;
use Polunich\Mihratsiia\Core\Site\Presentation\Wording as SiteWording;

/**
 * a reason in the words of whoever reads it: what a run of any kind
 * refused (`ofModule()`), and through `of()` the reasons of the migrations
 * and of the sites too
 *
 * @internal
 */
final class Wording
{
    private function __construct() {}

    public static function of(Reason $reason): string
    {
        return new Wordings([
            Area::NAMESPACE_NAME => [
                self::ofModule(...),
                MigrationWording::ofModule(...),
            ],
            QualifiedName::PLATFORM_NAMESPACE => [SiteWording::ofModule(...)],
        ])->of(
            $reason,
        );
    }

    /**
     * the words of a reason this module tells, null for any other
     */
    public static function ofModule(Reason $reason): ?string
    {
        return match ($reason->code) {
            StatusEntry::MISSING => sprintf(
                /* translators: %s: the name of a migration */
                __(
                    'applied migration %s is missing on disk; repair marks it deleted',
                    'mihratsiia-core',
                ),
                $reason->text('migration'),
            ),
            StatusEntry::ALTERED => sprintf(
                /* translators: %s: the name of a migration */
                __(
                    'applied migration %s was altered after it was applied; repair accepts the edit',
                    'mihratsiia-core',
                ),
                $reason->text('migration'),
            ),
            UnappliedRemovals::NOT_APPLIED => sprintf(
                /* translators: 1: the name of a migration,
                 * 2: the version of a plugin or theme */
                __(
                    'version %2$s removed migration %1$s before it was applied: install the last version before %2$s, migrate, and update again',
                    'mihratsiia-core',
                ),
                $reason->text('migration'),
                $reason->text('version'),
            ),
            InvalidExtensionException::OWNER_GONE => self::ownerGone($reason),
            RunLockHolders::HELD_BY_RUN           => self::heldByRun($reason),
            RunDeletionRefusals::NAMED            => sprintf(
                /* translators: 1: the id of a job,
                 * 2: how many runs of it the ledger names */
                _n(
                    'the ledger names %2$d run of job %1$d as the last to write a migration; the job stays until later runs write those migrations',
                    'the ledger names %2$d runs of job %1$d as the last to write a migration; the job stays until later runs write those migrations',
                    $reason->number('runCount'),
                    'mihratsiia-core',
                ),
                $reason->number('job'),
                $reason->number('runCount'),
            ),
            RunDeletionRefusals::UNDONE => sprintf(
                /* translators: 1: the id of a job, 2: the id of the job
                 * that rolled runs of it back, 3: how many runs */
                _n(
                    'job %2$d rolled back %3$d run of job %1$d; delete the two jobs together',
                    'job %2$d rolled back %3$d runs of job %1$d; delete the two jobs together',
                    $reason->number('runCount'),
                    'mihratsiia-core',
                ),
                $reason->number('job'),
                $reason->number('undoingJob'),
                $reason->number('runCount'),
            ),
            NotFoundException::NOT_FOUND => sprintf(
                /* translators: %d: the id of a run */
                __('run %d was not found', 'mihratsiia-core'),
                $reason->number('run'),
            ),
            RunDeletionRefusals::LATEST => sprintf(
                /* translators: 1: the id of a job, 2: the id of a run */
                __(
                    'run %2$d of job %1$d is the latest run, whose id the next run follows; the job stays until another run follows it',
                    'mihratsiia-core',
                ),
                $reason->number('job'),
                $reason->number('run'),
            ),
            ServedSites::OTHER_SITE => __(
                'it is another site than the one this process serves; a process of that site serves it',
                'mihratsiia-core',
            ),
            RefusedExtensions::RUNS_AFTER_REFUSED => sprintf(
                /* translators: %s: the id of an extension */
                __(
                    'runs after extension "%s", which is refused',
                    'mihratsiia-core',
                ),
                $reason->text('extension'),
            ),
            RunScope::RUNS_AFTER_LEFT => sprintf(
                /* translators: %s: the id of an extension */
                __(
                    'runs after extension "%s", whose migrations wait for an operator to apply them',
                    'mihratsiia-core',
                ),
                $reason->text('extension'),
            ),
            RunScope::RUNS_AFTER_LEFT_BATCHED => sprintf(
                /* translators: %s: the id of an extension */
                __(
                    'runs after extension "%s", whose batched migration waits for an administrator to open a page of the admin, or for an operator to apply it',
                    'mihratsiia-core',
                ),
                $reason->text('extension'),
            ),
            UnmetDependency::NOT_REGISTERED => sprintf(
                /* translators: 1: a migration of another extension,
                 * as its extension and its name, 2: the id of the extension
                 * that declares the dependency */
                __(
                    'waits for migration %1$s by a dependency that extension "%2$s" declares, but no active code registers the extension of that migration: activate its plugin or theme',
                    'mihratsiia-core',
                ),
                $reason->text('dependency'),
                $reason->text('extension'),
            ),
            UnmetDependency::WITHOUT_FILE => sprintf(
                /* translators: 1: a migration of another extension,
                 * as its extension and its name, 2: the id of the extension
                 * that declares the dependency */
                __(
                    'waits for migration %1$s by a dependency that extension "%2$s" declares, but that migration was never applied and has no file: install a version of its plugin or theme that ships it',
                    'mihratsiia-core',
                ),
                $reason->text('dependency'),
                $reason->text('extension'),
            ),
            UnmetDependency::SKIPPED => sprintf(
                /* translators: 1: a migration of another extension,
                 * as its extension and its name, 2: the id of the extension
                 * that declares the dependency */
                __(
                    'waits for migration %1$s by a dependency that extension "%2$s" declares, but that migration is skipped while its condition does not hold: migrate again once it holds',
                    'mihratsiia-core',
                ),
                $reason->text('dependency'),
                $reason->text('extension'),
            ),
            UnmetDependency::NOT_APPLIED => sprintf(
                /* translators: 1: a migration of another extension,
                 * as its extension and its name, 2: the id of the extension
                 * that declares the dependency */
                __(
                    'waits for migration %1$s by a dependency that extension "%2$s" declares, but that migration is not applied: apply it first',
                    'mihratsiia-core',
                ),
                $reason->text('dependency'),
                $reason->text('extension'),
            ),
            UnmetDependency::IN_CYCLE => sprintf(
                /* translators: 1: a migration of another extension,
                 * as its extension and its name, 2: the id of the extension
                 * that declares the dependency */
                __(
                    'waits for migration %1$s by a dependency that extension "%2$s" declares, but that migration waits for this one in turn: take one of the two dependencies out of the code',
                    'mihratsiia-core',
                ),
                $reason->text('dependency'),
                $reason->text('extension'),
            ),
            UnmetDependency::ON_NARROWER_TARGET => sprintf(
                /* translators: 1: a migration of another extension,
                 * as its extension and its name, 2: the id of the extension
                 * that declares the dependency */
                __(
                    'waits for migration %1$s by a dependency that extension "%2$s" declares, but that migration applies to a narrower kind of target and runs after this one: take the dependency out of the code',
                    'mihratsiia-core',
                ),
                $reason->text('dependency'),
                $reason->text('extension'),
            ),
            Ownership::REGISTERED => sprintf(
                /* translators: 1: the id of an extension,
                 * 2: the address of a site */
                __(
                    'extension "%1$s" is registered by code active on %2$s, which would apply its migrations again: deactivate that code on %2$s first',
                    'mihratsiia-core',
                ),
                $reason->text('extension'),
                $reason->text('address'),
            ),
            Ownership::OWNER_INSTALLED => sprintf(
                /* translators: 1: the id of an extension, 2: the kind of code
                 * it belongs to, a plugin, a must-use plugin or a theme,
                 * 3: where that code lies */
                __(
                    'extension "%1$s" belongs to the %2$s %3$s, which is installed and would apply its migrations again: delete it first',
                    'mihratsiia-core',
                ),
                $reason->text('extension'),
                MigrationWording::kind($reason->text('ownerKind')),
                $reason->text('ownerLocation'),
            ),
            AutomaticExtensions::MIGRATES_AUTOMATICALLY => sprintf(
                /* translators: %s: the id of an extension */
                __(
                    'extension "%s" migrates automatically, so a visit to a site would apply its migrations again: delete its plugin or theme first',
                    'mihratsiia-core',
                ),
                $reason->text('extension'),
            ),
            UndoRun::FAILED => sprintf(
                /* translators: %s: what the code threw,
                 * as PHP or the database wrote it, in english */
                __('rollback failed: %s', 'mihratsiia-core'),
                $reason->text('detail'),
            ),
            JobRollbackRefusedException::NOT_ENDED => sprintf(
                /* translators: %d: the id of a job */
                __(
                    'job %d has not ended and could apply again what a rollback undoes: perform it to its end or stop it first',
                    'mihratsiia-core',
                ),
                $reason->number('job'),
            ),
            JobRollbackRefusedException::HELD_BACK => sprintf(
                /* translators: 1: the id of a job,
                 * 2: how many migrations refuse to be undone,
                 * 3: how many sites gave no answer */
                __(
                    'job %1$d is not rolled back, as what is left of it cannot be undone whole (refusals: %2$d, sites not reached: %3$d)',
                    'mihratsiia-core',
                ),
                $reason->number('job'),
                $reason->number('refusalCount'),
                $reason->number('unreachedSiteCount'),
            ),
            RollBackJobKind::NOT_ROLLED_BACK => __(
                'the rollback failed or was refused on a site; what comes after it was left as it was',
                'mihratsiia-core',
            ),
            CheckRollback::FILE_MISSING => __(
                'the file is missing on disk',
                'mihratsiia-core',
            ),
            CheckRollback::INSTALLATION_SHARED => sprintf(
                /* translators: %d: how many networks of sites
                 * the installation of WordPress holds */
                _n(
                    'the migration applies to the whole installation, which %d network shares; write a migration that undoes it',
                    'the migration applies to the whole installation, which %d networks share; write a migration that undoes it',
                    $reason->number('networkCount'),
                    'mihratsiia-core',
                ),
                $reason->number('networkCount'),
            ),
            CheckRollback::SITE_GONE => sprintf(
                /* translators: %d: the id of a site */
                __(
                    'the network no longer has site %d; a repair forgets what was applied there',
                    'mihratsiia-core',
                ),
                $reason->number('site'),
            ),
            CheckRollback::OTHER_SITE => sprintf(
                /* translators: %d: the id of a site */
                __(
                    'site %d is another site than the one this process serves; roll the migrate run back in a process of that site',
                    'mihratsiia-core',
                ),
                $reason->number('site'),
            ),
            CheckRollback::FILE_ALTERED => __(
                'the file was altered after it was applied',
                'mihratsiia-core',
            ),
            CheckRollback::NOT_REVERSIBLE => __(
                'the migration is not reversible',
                'mihratsiia-core',
            ),
            CheckDependents::NEEDED => sprintf(
                /* translators: 1: a migration of another extension,
                 * as its extension and its name, 2: the target it is applied
                 * on, as "network 1" or "site 2", 3: the id of a run */
                __(
                    'migration %1$s, applied on %2$s, needs it: roll back run %3$d first',
                    'mihratsiia-core',
                ),
                $reason->text('dependent'),
                $reason->text('target'),
                $reason->number('run'),
            ),
            CheckDependents::NEEDED_BY_BASELINE => sprintf(
                /* translators: 1: a migration of another extension,
                 * as its extension and its name, 2: the target it is recorded
                 * on, as "network 1" or "site 2" */
                __(
                    'migration %1$s, recorded as a baseline on %2$s, needs it, and no rollback undoes a baseline: write a migration that undoes this one',
                    'mihratsiia-core',
                ),
                $reason->text('dependent'),
                $reason->text('target'),
            ),
            CheckDependents::NEEDED_BY_UNFINISHED => sprintf(
                /* translators: 1: a migration of another extension,
                 * as its extension and its name, 2: the target it was begun
                 * on, as "network 1" or "site 2" */
                __(
                    'migration %1$s, stopped between its steps on %2$s, needs it: migrate until that one is applied, then roll its run back first',
                    'mihratsiia-core',
                ),
                $reason->text('dependent'),
                $reason->text('target'),
            ),
            Runs::REFUSALS_LEFT_OUT => sprintf(
                /* translators: %d: how many refusals
                 * of a run the history left out */
                _n(
                    '%d more refusal was left out',
                    '%d more refusals were left out',
                    $reason->number('count'),
                    'mihratsiia-core',
                ),
                $reason->number('count'),
            ),
            default => null,
        };
    }

    /**
     * that the code an extension belongs to is gone, and the commands
     * that give its id to the code that registers it
     */
    private static function ownerGone(Reason $reason): string
    {
        return sprintf(
            /* translators: 1: that an extension belongs to code that is
             * no longer installed, 2: the kind of code that registers it,
             * a plugin, a must-use plugin or a theme, 3: the address
             * of a site, 4: the id of the extension */
            __(
                '%1$s: if the %2$s is the same product moved, "wp --url=%3$s mihratsiia migration hand-over %4$s" hands the id over to it; if it is another product, deactivate it on %3$s, then "wp --url=%3$s mihratsiia migration forget %4$s" frees the id for it',
                'mihratsiia-core',
            ),
            (string) MigrationWording::ofModule($reason),
            MigrationWording::kind($reason->text('kind')),
            $reason->text('address'),
            $reason->text('extension'),
        );
    }

    /**
     * a moment as the site shows dates and times, in its own formats
     */
    private static function moment(int $timestamp): string
    {
        $date   = get_option('date_format');
        $time   = get_option('time_format');
        $moment = wp_date(
            (is_string($date) ? $date : 'Y-m-d') . ' '
                . (is_string($time) ? $time : 'H:i'),
            $timestamp,
        );

        // `wp_date()` refuses only a timestamp that is no number
        return false === $moment ? (string) $timestamp : $moment;
    }

    /**
     * that another process holds the lock, and the run of the ledger
     * it holds it for
     */
    private static function heldByRun(Reason $reason): string
    {
        $held  = SharedWording::held($reason->number('waitSeconds'));
        $run   = $reason->number('run');
        $kind  = $reason->text('kind');
        $job   = $reason->number('job');
        $entry = $reason->text('entryPoint');
        $user  = $reason->number('user');
        $since = self::moment($reason->number('startTime'));

        if (0 === $user) {
            return sprintf(
                /* translators: 1: that another process holds the lock,
                 * 2: the id of a run,
                 * 3: its kind, as migrate, repair, rollback, hand-over
                 * or forget,
                 * 4: the id of its job, 5: where it was asked from,
                 * as admin, application, CLI, PHP or automatic,
                 * 6: when it started */
                __(
                    '%1$s: run %2$d, a %3$s run of job %4$d asked from %5$s, running since %6$s',
                    'mihratsiia-core',
                ),
                $held,
                $run,
                $kind,
                $job,
                $entry,
                $since,
            );
        }

        return sprintf(
            /* translators: 1: that another process holds the lock,
             * 2: the id of a run,
             * 3: its kind, as migrate, repair, rollback, hand-over
             * or forget,
             * 4: the id of its job, 5: where it was asked from,
             * as admin, application, CLI, PHP or automatic,
             * 6: the id of the user who asked, 7: when it started */
            __(
                '%1$s: run %2$d, a %3$s run of job %4$d asked from %5$s by user %6$d, running since %7$s',
                'mihratsiia-core',
            ),
            $held,
            $run,
            $kind,
            $job,
            $entry,
            $user,
            $since,
        );
    }
}
