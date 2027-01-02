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

namespace Polunich\Mihratsiia\Core\Migration\Infrastructure;

use Polunich\Mihratsiia\Core\Vendor\Psr\Log\LoggerInterface;

/**
 * the code OPcache compiled of the files the process requires.
 * it would run that of the release before for a file that changed since,
 * where it looks at no timestamp, or looked at that of the file lately.
 * one instance serves the process
 */
final class Opcache
{
    /**
     * the state each file was forgotten in, by the path as given
     *
     * @var array<string, array{int, int}|null>
     */
    private array $forgotten = [];

    private bool $isRefusalLogged = false;

    public function __construct(
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * has the next require of the file compile the contents it holds.
     * a file that did not change since the last call is left alone:
     * where OPcache looks at no timestamp it would drop its code all the same,
     * and the memory it took is free again only once OPcache restarts
     */
    public function forget(string $path): void
    {
        $state = self::state($path);

        if (null !== $state && $state === ($this->forgotten[$path] ?? null)) {
            return;
        }

        $this->forgotten[$path] = $state;

        if (
            ! function_exists('opcache_invalidate')
            // PHP warns where `opcache.restrict_api` forbids the call
            || @opcache_invalidate($path)
            || $this->isRefusalLogged
            || ! self::mayRunReleaseBefore($path)
        ) {
            return;
        }

        $this->isRefusalLogged = true;

        $this->logger->warning(
            'OPcache may run the migration files of the release before, as {path}, since `opcache.restrict_api` forbids this site to reset them: reset OPcache with each release, or allow the site to',
            ['path' => $path],
        );
    }

    /**
     * the times that change with the contents of the file:
     * on Windows the `ctime` is that of its creation,
     * and elsewhere a release may keep the `mtime` its files were made at
     *
     * @return array{int, int}|null null for a file that is not there
     */
    private static function state(string $path): ?array
    {
        clearstatcache(true, $path);

        $stat = @stat($path);

        return false === $stat ? null : [$stat['mtime'], $stat['ctime']];
    }

    /**
     * whether OPcache may run what the file held before its last change,
     * as it may not be told to drop it: it looks at no timestamp,
     * or not again until `opcache.revalidate_freq` seconds have passed
     * between the request that looked and the one it serves.
     * a request of no known time counts as later: it would be logged each time
     */
    private static function mayRunReleaseBefore(string $path): bool
    {
        if (
            '' === (string) ini_get('opcache.restrict_api')
            || ! self::isOn('opcache.enable')
            || ('cli' === PHP_SAPI && ! self::isOn('opcache.enable_cli'))
        ) {
            return false;
        }

        if (! self::isOn('opcache.validate_timestamps')) {
            return true;
        }

        $seconds    = (int) ini_get('opcache.revalidate_freq');
        $changeTime = (int) @filectime($path);

        // PHP sets it, and it counts as a whole number alone
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $requestTime = $_SERVER['REQUEST_TIME'] ?? null;

        return $seconds > 0
            && is_int($requestTime)
            && $changeTime + $seconds >= $requestTime;
    }

    private static function isOn(string $setting): bool
    {
        return filter_var(ini_get($setting), FILTER_VALIDATE_BOOL);
    }
}
