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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\Hooks;

use Closure;
use DateTimeInterface;
use Polunich\Mihratsiia\Core\Job\Presentation\Hooks\Privacy as JobPrivacy;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\EraseUserRuns;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunReader;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Run;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Window;
use Polunich\Mihratsiia\Core\Shared\Presentation\PersonalData;
use Polunich\Mihratsiia\Core\Vendor\Psr\Log\LoggerInterface;
use Throwable;
use WP_User;

/**
 * the personal data the runs keep: the user id of whoever started a run,
 * and the UUID of the application password that authenticated it.
 * an export lists them; an erasure, and the deletion of an account,
 * keep the runs, the audit of what changed the schema, as no one's. the policy
 * text discloses it beside the jobs' own (`Job\Presentation\Hooks\Privacy`),
 * with how long the runs are kept and the text the migrations write
 * into them, which no user owns
 */
final readonly class Privacy
{
    /**
     * the id the exporter and the eraser of the runs are registered by
     */
    public const string KEY = 'mihratsiia_migration';

    /**
     * @param Closure(): RunReader $runReader
     * @param Closure(): EraseUserRuns $erase
     * @param LoggerInterface $logger where an anonymization that failed
     *                                is told, since no caller is
     */
    public function __construct(
        private Closure $runReader,
        private Closure $erase,
        private LoggerInterface $logger,
    ) {}

    public function boot(): void
    {
        add_filter(
            'wp_privacy_personal_data_exporters',
            [$this, 'addExporter'],
        );
        add_filter('wp_privacy_personal_data_erasers', [$this, 'addEraser']);
        add_action('admin_init', [$this, 'suggestPolicyText']);
        add_action('deleted_user', [$this, 'anonymizeDeletedUser']);
    }

    /**
     * @param array<string, mixed> $exporters
     *
     * @return array<string, mixed>
     */
    public function addExporter(array $exporters): array
    {
        $exporters[self::KEY] = [
            'exporter_friendly_name' => __(
                'Mihratsiia migration runs',
                'mihratsiia-core',
            ),
            'callback' => $this->export(...),
        ];

        return $exporters;
    }

    /**
     * @param array<string, mixed> $erasers
     *
     * @return array<string, mixed>
     */
    public function addEraser(array $erasers): array
    {
        $erasers[self::KEY] = [
            'eraser_friendly_name' => __(
                'Mihratsiia migration runs',
                'mihratsiia-core',
            ),
            'callback' => $this->erase(...),
        ];

        return $erasers;
    }

    /**
     * a text of its own beside the jobs' one,
     * which wordpress keeps both of under the core's name
     */
    public function suggestPolicyText(): void
    {
        if (! function_exists('wp_add_privacy_policy_content')) {
            return;
        }

        wp_add_privacy_policy_content(
            JobPrivacy::PLUGIN_NAME,
            wp_kses_post(wpautop(
                __(
                    'of the database migrations run on this site, each run a step of a job that an operator or the code of a plugin or a theme started, the Mihratsiia core keeps who started each run, by the user id and the UUID of the application password, when, and from where, as it does for a job. a run is kept as long as the job it was a step of, and goes when an operator deletes that job; a job stays while the ledger of migrations names a run of it. a personal data export lists these runs; an erasure, and the deletion of an account, keep them as the audit of changes to the database and remove the user id and the application password from them. where WordPress has several networks, an export and an erasure cover the runs of the network they are asked on, and the deletion of an account those of every network.

the runs also keep what the code of the migrations writes: the lines a migration logs, the errors it throws and the queries of it that fail, with the errors the database gave. the core cannot tell personal data in that text, so a personal data export does not list it and an erasure does not remove it; it is kept as long as its run.',
                    'mihratsiia-core',
                ),
            )),
        );
    }

    /**
     * core fires the action also when it only removed the user from one site
     * of a network, so the runs are anonymized once no account has the id.
     * a failure is logged: the deletion of an account must not end in an error
     * page over it
     */
    public function anonymizeDeletedUser(int $userId): void
    {
        if (false !== get_userdata($userId)) {
            return;
        }

        try {
            ($this->erase)()->ofDeletedUser($userId);
        } catch (Throwable $exception) {
            $this->logger->error(
                'could not anonymize the runs of the deleted user {userId}',
                ['userId' => $userId, 'exception' => $exception],
            );
        }
    }

    /**
     * @return array{data: list<array<string, mixed>>, done: bool}
     *
     * @throws DatabaseException
     */
    private function export(string $emailAddress, int $page = 1): array
    {
        $user = get_user_by('email', $emailAddress);

        if (! $user instanceof WP_User) {
            return ['data' => [], 'done' => true];
        }

        $runs = ($this->runReader)()->ofUser(
            (int) $user->ID,
            new Window(
                (max(1, $page) - 1) * PersonalData::PAGE_SIZE,
                PersonalData::PAGE_SIZE,
            ),
        );

        return [
            'data' => array_map(self::exportedRun(...), $runs->items),
            'done' => $runs->isLast,
        ];
    }

    /**
     * @return array{
     *     items_removed: bool,
     *     items_retained: bool,
     *     messages: list<string>,
     *     done: bool,
     * }
     *
     * @throws DatabaseException
     */
    private function erase(string $emailAddress, int $page = 1): array
    {
        $user    = get_user_by('email', $emailAddress);
        $changed = $user instanceof WP_User
            ? ($this->erase)()((int) $user->ID)
            : 0;

        return [
            'items_removed'  => $changed > 0,
            'items_retained' => $changed > 0,
            'messages'       => self::erasureMessages($changed),
            'done'           => true,
        ];
    }

    /**
     * the messages of an erasure that changed the given number of runs
     *
     * @return list<string>
     */
    private static function erasureMessages(int $changed): array
    {
        if (0 === $changed) {
            return [];
        }

        return [sprintf(
            /* translators: %d: the runs changed */
            _n(
                'the history of database migrations keeps %d run this user started, as the audit of the database, without the user id and the application password',
                'the history of database migrations keeps %d runs this user started, as the audit of the database, without the user id and the application password',
                $changed,
                'mihratsiia-core',
            ),
            $changed,
        )];
    }

    /**
     * @return array<string, mixed>
     */
    private static function exportedRun(Run $run): array
    {
        $id         = (string) $run->id->value;
        $kind       = $run->kind->value;
        $siteId     = (string) $run->siteId->value;
        $startTime  = $run->startTime->format(DateTimeInterface::ATOM);
        $entryPoint = $run->origin->entryPoint->value;
        $jobId      = (string) $run->jobId->value;
        $password   = $run->origin->applicationPasswordUuid;

        return [
            'group_id'    => 'mihratsiia-migration-runs',
            'group_label' => __('Mihratsiia migration runs', 'mihratsiia-core'),
            'item_id'     => 'mihratsiia-migration-run-' . $id,
            'data'        => PersonalData::pairs([
                __('run', 'mihratsiia-core')                  => $id,
                __('kind', 'mihratsiia-core')                 => $kind,
                __('site', 'mihratsiia-core')                 => $siteId,
                __('started', 'mihratsiia-core')              => $startTime,
                __('from', 'mihratsiia-core')                 => $entryPoint,
                __('job', 'mihratsiia-core')                  => $jobId,
                __('application password', 'mihratsiia-core') => $password,
            ]),
        ];
    }
}
