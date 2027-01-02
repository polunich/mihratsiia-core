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

// the message of an exception is plain text, which escaping as HTML would alter
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

namespace Polunich\Mihratsiia\Core\Shared\Domain\Lock;

use Closure;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\NetworkId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Time\MonotonicClock;

/**
 * the lock of what the networks of the installation share, held by one process
 * of one network at a time. it is taken only within the locks of networks,
 * those by their ids and it the last, by every process alike,
 * so that none waits for another in a circle.
 * a process that holds the lock of its network meets it held by a process
 * of another network alone, of which it tells nothing more
 * (`LockHeldException::HELD_BY_ANOTHER_NETWORK`)
 *
 * @internal
 */
final readonly class InstallationLock
{
    /**
     * @param Lock $lock the lock of the installation, which gives
     *                   those of its networks (`Lock::forNetwork()`)
     */
    public function __construct(
        private Lock $lock,
        private Networks $networks,
        private MonotonicClock $clock,
    ) {}

    /**
     * runs the work under the lock of the network of the process,
     * which may hold it already, and that of the installation
     *
     * @template T
     *
     * @param callable(Closure(): void): T $work given what lets go
     *                                           of the lock of the installation
     *                                           before the work ends
     * @param int $waitSeconds how long to wait for other holders in all
     *
     * @param-immediately-invoked-callable $work
     *
     * @return T
     *
     * @throws LockHeldException when another process holds a lock of them
     *                           past the wait
     * @throws LockUnavailableException when a lock cannot be taken at all
     */
    public function runExclusively(callable $work, int $waitSeconds = 0): mixed
    {
        return $this->runHolding(
            [$this->networks->servedId()],
            $work,
            LockWait::start($this->clock, $waitSeconds),
        );
    }

    /**
     * runs the work under the locks of every network
     * and that of the installation,
     * so that no run of any network goes on beside it
     *
     * @template T
     *
     * @param callable(Closure(): void): T $work as `runExclusively()` takes it
     * @param int $waitSeconds how long to wait for other holders in all
     *
     * @param-immediately-invoked-callable $work
     *
     * @return T
     *
     * @throws LockHeldException when another process holds a lock of them
     *                           past the wait
     * @throws LockUnavailableException when a lock cannot be taken at all
     * @throws DatabaseException when the networks cannot be read
     */
    public function runHoldingEveryNetwork(
        callable $work,
        int $waitSeconds = 0,
    ): mixed {
        return $this->runHolding(
            $this->everyNetworkId(),
            $work,
            LockWait::start($this->clock, $waitSeconds),
        );
    }

    /**
     * whether a process holds the lock of the installation at this moment:
     * one of another network, where this one holds the lock of its network
     * and not that of the installation
     *
     * @throws LockUnavailableException when the lock cannot be asked about
     */
    public function isHeld(): bool
    {
        return null !== $this->lock->holder();
    }

    /**
     * the network of the process among them where it is gone as well,
     * since the work writes what that network keeps
     *
     * @return non-empty-list<NetworkId> lowest first
     *
     * @throws DatabaseException
     */
    private function everyNetworkId(): array
    {
        $servedId = $this->networks->servedId();
        $ids      = [$servedId->value => $servedId];

        foreach ($this->networks->ids() as $networkId) {
            $ids[$networkId->value] = $networkId;
        }

        ksort($ids, SORT_NUMERIC);

        return array_values($ids);
    }

    /**
     * @template T
     *
     * @param list<NetworkId> $networkIds those whose locks are still
     *                                    to take, lowest first
     * @param callable(Closure(): void): T $work
     *
     * @param-immediately-invoked-callable $work
     *
     * @return T
     *
     * @throws LockHeldException
     * @throws LockUnavailableException
     */
    private function runHolding(
        array $networkIds,
        callable $work,
        LockWait $wait,
    ): mixed {
        $networkId = array_shift($networkIds);

        if (null === $networkId) {
            return self::takeFromOthers($this->lock, $wait)->run($work);
        }

        $lock = $this->lock->forNetwork($networkId);
        $held = $networkId->equals($this->networks->servedId())
            ? $lock->take($wait->remainingSeconds())
            : self::takeFromOthers($lock, $wait);

        return $held->run(
            fn(): mixed => $this->runHolding($networkIds, $work, $wait),
        );
    }

    /**
     * takes a lock that a process of another network alone can hold
     *
     * @throws LockHeldException
     * @throws LockUnavailableException
     */
    private static function takeFromOthers(Lock $lock, LockWait $wait): HeldLock
    {
        $waitSeconds = $wait->remainingSeconds();

        try {
            return $lock->take($waitSeconds);
        } catch (LockHeldException $exception) {
            throw LockHeldException::byAnotherNetwork(
                $waitSeconds,
                $exception,
            );
        }
    }
}
