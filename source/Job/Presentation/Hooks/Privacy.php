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

namespace Polunich\Mihratsiia\Core\Job\Presentation\Hooks;

use Closure;
use DateTimeInterface;
use Polunich\Mihratsiia\Core\Job\Application\UserHistory\EraseUserHistory;
use Polunich\Mihratsiia\Core\Job\Application\UserHistory\ReadUserHistory;
use Polunich\Mihratsiia\Core\Job\Domain\Job;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Window;
use Polunich\Mihratsiia\Core\Shared\Presentation\PersonalData;
use Polunich\Mihratsiia\Core\Vendor\Psr\Log\LoggerInterface;
use Throwable;
use WP_User;

/**
 * the personal data the jobs keep: the user id of whoever started a job,
 * and the UUID of the application password that authenticated it.
 * an export lists those of the network of the request;
 * an erasure there, and the deletion of an account in every network,
 * keep the jobs, the audit of what was asked, as no one's.
 * the policy text discloses it,
 * how long a job is kept, and the error log of the core, which no module owns;
 * a module that keeps records of a user of its own discloses,
 * exports and erases them beside these
 */
final readonly class Privacy
{
    /**
     * the id the exporter and the eraser of the jobs are registered by
     */
    public const string KEY = 'mihratsiia';

    /**
     * the name the privacy policy guide shows beside each suggested text
     * of the core, where wordpress asks for the name of a plugin
     */
    public const string PLUGIN_NAME = 'Mihratsiia';

    /**
     * @param Closure(): ReadUserHistory $readJobs
     * @param Closure(): EraseUserHistory $erase
     * @param LoggerInterface $logger where an anonymization that failed
     *                                is told, since no caller is
     */
    public function __construct(
        private Closure $readJobs,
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
                'Mihratsiia jobs',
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
            'eraser_friendly_name' => __('Mihratsiia jobs', 'mihratsiia-core'),
            'callback'             => $this->erase(...),
        ];

        return $erasers;
    }

    public function suggestPolicyText(): void
    {
        if (! function_exists('wp_add_privacy_policy_content')) {
            return;
        }

        wp_add_privacy_policy_content(
            self::PLUGIN_NAME,
            wp_kses_post(wpautop(
                __(
                    'the Mihratsiia core keeps a history of the jobs started on this site: who started each job, by the user id, and, for a request an application password authenticated, by the UUID of that password; when; and from where, the screen, the REST API, WP-CLI or the code of a plugin or a theme. it keeps no name, email address or IP address. a job is kept until an operator deletes it, on the screen of the jobs, through the REST API, with WP-CLI or from the code of a plugin or a theme. a personal data export lists these records; an erasure, and the deletion of an account, keep them as the audit of what was asked and remove the user id and the application password from them. where WordPress has several networks, an export and an erasure cover the records of the network they are asked on, and the deletion of an account those of every network.

the core writes to the error log of PHP what fails with no caller to tell, as anonymizing the records of a deleted account, and names that account by its user id. where the setting of PHP zend.exception_ignore_args is off, a line may hold the arguments of the calls that failed, personal data among them. the core neither rotates nor removes the log: how long it is kept and who may read it are settings of the server.',
                    'mihratsiia-core',
                ),
            )),
        );
    }

    /**
     * core fires the action also when it only removed the user from one site
     * of a network, so the jobs are anonymized once no account has the id.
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
                'could not anonymize the jobs of the deleted user {userId}',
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

        $jobs = ($this->readJobs)()(
            (int) $user->ID,
            new Window(
                (max(1, $page) - 1) * PersonalData::PAGE_SIZE,
                PersonalData::PAGE_SIZE,
            ),
        );

        return [
            'data' => array_map(self::exportedJob(...), $jobs->items),
            'done' => $jobs->isLast,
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
     * the messages of the erasure, none where it changed no job
     *
     * @return list<string>
     */
    private static function erasureMessages(int $changed): array
    {
        if (0 === $changed) {
            return [];
        }

        return [sprintf(
            /* translators: %d: the jobs changed */
            _n(
                'the history of jobs keeps %d job this user started, as the audit of what was asked, without the user id and the application password',
                'the history of jobs keeps %d jobs this user started, as the audit of what was asked, without the user id and the application password',
                $changed,
                'mihratsiia-core',
            ),
            $changed,
        )];
    }

    /**
     * @return array<string, mixed>
     */
    private static function exportedJob(Job $job): array
    {
        $id         = (string) $job->id->value;
        $startTime  = $job->startTime->format(DateTimeInterface::ATOM);
        $entryPoint = $job->origin->entryPoint->value;
        $password   = $job->origin->applicationPasswordUuid;

        return [
            'group_id'    => 'mihratsiia-jobs',
            'group_label' => __('Mihratsiia jobs', 'mihratsiia-core'),
            'item_id'     => 'mihratsiia-job-' . $id,
            'data'        => PersonalData::pairs([
                __('job', 'mihratsiia-core')                  => $id,
                __('kind', 'mihratsiia-core')                 => $job->kind(),
                __('started', 'mihratsiia-core')              => $startTime,
                __('from', 'mihratsiia-core')                 => $entryPoint,
                __('application password', 'mihratsiia-core') => $password,
            ]),
        ];
    }
}
