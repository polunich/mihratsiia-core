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

namespace Polunich\Mihratsiia\Core\App\Presentation\Hooks;

use Closure;
use Polunich\Mihratsiia\Core\App\Domain\Copies;
use Polunich\Mihratsiia\Core\App\Domain\Copy;
use Polunich\Mihratsiia\Core\App\Domain\Standing;
use Polunich\Mihratsiia\Core\App\Presentation\Wording;
use Polunich\Mihratsiia\Core\Vendor\Psr\Log\LoggerInterface;
use Throwable;

/**
 * the test of site health that lists the copies of the core on the site,
 * what the selection made of each and which are older than the tables
 * of the core need. it is critical where the copy that runs is older,
 * so the core refuses its tables, or where a plugin or theme bundles
 * a prefixed copy; recommended where another copy the site may run
 * is older, or where the lowest version the tables need could not be read;
 * and good otherwise, telling where a copy the site cannot run
 * may hold what its plugin or theme needs
 */
final readonly class SiteHealth
{
    /**
     * the id of the test among those of site health
     */
    public const string TEST = 'mihratsiia_core_copies';

    /**
     * @param Closure(): Copies $copies
     * @param Closure(): ?string $floor the lowest version of the core
     *                                  the tables of the core need,
     *                                  null where no module made its tables
     */
    public function __construct(
        private Closure $copies,
        private Closure $floor,
        private LoggerInterface $logger,
    ) {}

    public function boot(): void
    {
        add_filter('site_status_tests', [$this, 'addTest']);
    }

    /**
     * @param array<mixed> $tests
     *
     * @return array<mixed>
     */
    public function addTest(array $tests): array
    {
        $direct = is_array($tests['direct'] ?? null) ? $tests['direct'] : [];

        $direct[self::TEST] = [
            'label' => __(
                'the copies of the Mihratsiia core',
                'mihratsiia-core',
            ),
            'test' => $this->result(...),
        ];
        $tests['direct'] = $direct;

        return $tests;
    }

    /**
     * the result of the test, as site health takes it
     *
     * @return array{
     *     label: string,
     *     status: string,
     *     badge: array{label: string, color: string},
     *     description: string,
     *     actions: string,
     *     test: string,
     * }
     */
    public function result(): array
    {
        $copies = ($this->copies)();
        $floor  = null;

        // the test runs inside the screen and the scheduled check of site
        // health, which call it with nothing to catch what it throws
        try {
            $floor       = ($this->floor)();
            $isFloorRead = true;
        } catch (Throwable $exception) {
            $isFloorRead = false;
            $this->logger->error(
                'the lowest version of the core the tables need could not be read',
                ['exception' => $exception],
            );
        }

        $older      = null === $floor ? [] : $copies->olderThan($floor);
        $conditions = self::conditions(
            $copies,
            $floor,
            isFloorRead: $isFloorRead,
            older: $older,
        );
        $paragraphs = [
            __(
                'plugins and themes bundle copies of the Mihratsiia core, and the site runs one of them, the newest it can run.',
                'mihratsiia-core',
            ),
            ...array_column($conditions, 'paragraph'),
        ];
        $items = [];

        foreach ($copies->all as $copy) {
            $items[] = self::item(
                $copy,
                $copies,
                isOlder: in_array($copy, $older, true),
            );
        }

        return [
            'label'  => $conditions[0]->label ?? self::goodLabel(),
            'status' => $conditions[0]->status ?? 'good',
            'badge'  => [
                'label' => __('mihratsiia', 'mihratsiia-core'),
                'color' => 'blue',
            ],
            'description' => implode('', array_map(
                static fn(string $paragraph): string
                    => '<p>' . esc_html($paragraph) . '</p>',
                $paragraphs,
            )) . '<ul>' . implode('', $items) . '</ul>',
            'actions' => '',
            'test'    => self::TEST,
        ];
    }

    /**
     * the conditions that hold, from the worst
     *
     * @param list<Copy> $older the copies older than the tables need
     *
     * @return list<SiteHealthCondition>
     */
    private static function conditions(
        Copies $copies,
        ?string $floor,
        bool $isFloorRead,
        array $older,
    ): array {
        $standingsOfOlder = array_map($copies->standingOf(...), $older);
        $conditions       = [];

        if (in_array(Standing::Selected, $standingsOfOlder, true)) {
            $conditions[] = new SiteHealthCondition(
                'critical',
                __(
                    'the site runs a copy of the Mihratsiia core older than its tables need',
                    'mihratsiia-core',
                ),
                sprintf(
                    /* translators: %s: the lowest version of the core
                     * the tables need */
                    __(
                        'the tables of the Mihratsiia core need version %s of the core or later, and the copy the site runs is older, so the core refuses to use them. run a copy of that version or newer on this site: update the plugin or theme that bundles the running copy, or activate, on this site or for the network, a plugin or theme that bundles a newer copy.',
                        'mihratsiia-core',
                    ),
                    $floor ?? '',
                ),
            );
        }

        if ([] !== $copies->withStanding(Standing::Prefixed)) {
            $conditions[] = new SiteHealthCondition(
                'critical',
                __(
                    'a plugin or theme bundles a prefixed copy of the Mihratsiia core',
                    'mihratsiia-core',
                ),
                __(
                    'a prefixed copy never runs and nothing loads its classes, so the plugin or theme that bundles it fails where it calls the core. its author should bundle the core without prefixing its namespace.',
                    'mihratsiia-core',
                ),
            );
        }

        if ([] !== array_filter($standingsOfOlder, self::mayRunLater(...))) {
            $conditions[] = new SiteHealthCondition(
                'recommended',
                __(
                    'a plugin or theme bundles a copy of the Mihratsiia core older than its tables need',
                    'mihratsiia-core',
                ),
                sprintf(
                    /* translators: %s: the lowest version of the core
                     * the tables need */
                    __(
                        'the tables of the Mihratsiia core need version %s of the core or later. a copy older than that refuses to use them where the site runs it, as when the plugin or theme that bundles the running copy is deactivated: update the plugins and themes that bundle the older copies.',
                        'mihratsiia-core',
                    ),
                    $floor ?? '',
                ),
            );
        }

        if (! $isFloorRead) {
            $conditions[] = new SiteHealthCondition(
                'recommended',
                __(
                    'the lowest version of the Mihratsiia core its tables need could not be read',
                    'mihratsiia-core',
                ),
                __(
                    'no copy was compared with the lowest version of the core the tables need, which could not be read: the PHP error log tells why.',
                    'mihratsiia-core',
                ),
            );
        }

        if (
            [] !== $copies->withStanding(Standing::NeedsNewerPhp)
            || [] !== $copies->withStanding(Standing::NeedsNewerWordPress)
        ) {
            $conditions[] = new SiteHealthCondition(
                'good',
                self::goodLabel(),
                __(
                    'a plugin or theme that bundles a copy the site cannot run may need what that copy adds.',
                    'mihratsiia-core',
                ),
            );
        }

        return $conditions;
    }

    /**
     * whether a copy of the standing may run on a later request, so its age
     * matters beside the running one: a prefixed copy never runs,
     * so it never uses the tables
     */
    private static function mayRunLater(Standing $standing): bool
    {
        return Standing::Selected !== $standing
            && Standing::Prefixed !== $standing;
    }

    /**
     * the item of the list of copies: its version, what the selection made
     * of it, whether it is older than the tables need, and its directory
     */
    private static function item(
        Copy $copy,
        Copies $copies,
        bool $isOlder,
    ): string {
        $standing = Wording::of($copies->standingOf($copy));

        if ($isOlder) {
            $text = sprintf(
                /* translators: 1: the version of a copy of the core,
                 * 2: what the selection made of it, 3: its directory */
                __(
                    '%1$s, %2$s, older than the tables need: %3$s',
                    'mihratsiia-core',
                ),
                $copy->version,
                $standing,
                $copy->directory,
            );
        } else {
            $text = sprintf(
                /* translators: 1: the version of a copy of the core,
                 * 2: what the selection made of it, 3: its directory */
                __('%1$s, %2$s: %3$s', 'mihratsiia-core'),
                $copy->version,
                $standing,
                $copy->directory,
            );
        }

        return '<li>' . esc_html($text) . '</li>';
    }

    private static function goodLabel(): string
    {
        return __(
            'the site runs the newest copy of the Mihratsiia core it can run',
            'mihratsiia-core',
        );
    }
}
