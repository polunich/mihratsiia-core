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

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure\Database;

use Override;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\UnitOfWork;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Retries\Backoff;
use Polunich\Mihratsiia\Core\Vendor\Psr\Log\LoggerInterface;
use Throwable;

/**
 * a mysql transaction on `$wpdb`'s session, opened, kept and undone
 * by the connection, which refuses one inside another: `START TRANSACTION`
 * commits one already open, so a unit inside another would split
 * the outer one. DDL commits the transaction too: the work creates no table,
 * its schema is brought up before, and `Schema` refuses to bring one up
 * inside the work.
 *
 * a deadlock that ends the transaction undoes every write of the work,
 * which then runs again from the start, after a pause (`Backoff`).
 * the connection tells such a deadlock,
 * whatever the work did with its exception.
 * the connection runs no statement of the work again itself,
 * so the two levels never multiply their runs
 */
final readonly class WpdbUnitOfWork implements UnitOfWork
{
    public function __construct(
        private Connection $connection,
        private LoggerInterface $logger,
        private Backoff $backoff,
    ) {}

    #[Override]
    public function run(callable $work): mixed
    {
        $retries = $this->backoff->start();

        while (true) {
            $this->connection->begin();

            try {
                $result = $work();

                $this->connection->commit();

                return $result;
            } catch (Throwable $exception) {
                $isDeadlocked = $this->connection->isTransactionDeadlocked();

                $this->rollBack();

                if (! $isDeadlocked || ! $retries->pauseBeforeNextRun()) {
                    throw $exception;
                }
            }
        }
    }

    /**
     * a failed rollback is logged, not thrown: the caller needs what the work
     * threw, and mysql rolls the transaction back when the session ends
     */
    private function rollBack(): void
    {
        try {
            $this->connection->rollBack();
        } catch (DatabaseException $exception) {
            $this->logger->error(
                'could not roll back a unit of work',
                ['exception' => $exception],
            );
        }
    }
}
