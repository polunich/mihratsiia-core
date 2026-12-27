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

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure;

use LogicException;
use Override;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\HeldLock;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\Lock;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\NetworkId;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Session;
use Polunich\Mihratsiia\Core\Vendor\Psr\Log\LoggerInterface;
use wpdb;

/**
 * `GET_LOCK()` on `$wpdb`'s session: a process that dies releases
 * it with its session, and a `COMMIT` or `ROLLBACK` of the guarded work leaves
 * it held. a name is server-wide and at most 64 characters, as mysql enforces,
 * so it ends in a hash of the database and of the installation's table prefix:
 * two installations never block each other, on one server or in one database.
 * the longest name of a purpose is `mihratsiia_` 11,
 * a namespace of 12 (`QualifiedName::NAMESPACE_MAXIMUM_LENGTH`), `_`,
 * a purpose of 23 (`Lock::MAXIMUM_PURPOSE_LENGTH`), `_` and the hash of 16: 64;
 * that of a network as long, with `platform` 8 and `network_` 8 before an id
 * of 19 digits.
 * the session is pinned while the lock is held (`Session`),
 * so no statement of the work runs on a session that does not hold it
 */
final readonly class AdvisoryLock implements Lock
{
    private const string PREFIX = 'mihratsiia_';

    private const int INSTALLATION_HASH_LENGTH = 16;

    /**
     * the characters of a purpose (`Lock::forPurpose()`)
     */
    private const string PURPOSE_PATTERN = '/^[a-z0-9_]+$/D';

    /**
     * the longest wait the server is asked for, a year,
     * which no caller tells from an endless one:
     * mariadb answers `NULL` to a negative timeout and does not take the lock,
     * and it reads a timeout past its range as negative,
     * as it does `PHP_INT_MAX`; mysql would wait on either.
     * a longer wait asked of the lock is asked of the server as this one
     */
    private const int MAXIMUM_WAIT_SECONDS = 365 * 86400;

    private Session $session;

    /**
     * @param string $namespace the owner of the purpose,
     *                          `''` with the lock of no purpose
     * @param string $purpose `''` for the lock of no purpose;
     *                        else a-z, 0-9 and `_`,
     *                        at most `Lock::MAXIMUM_PURPOSE_LENGTH` characters,
     *                        so the name stays within its 64
     */
    public function __construct(
        private wpdb $database,
        private LoggerInterface $logger,
        private string $namespace = '',
        private string $purpose = '',
    ) {
        $this->session = new Session($database);
    }

    /**
     * @throws LogicException when the namespace or the purpose breaks its rule,
     *                        a defect of the caller that the server
     *                        would otherwise meet only as it takes the lock
     */
    #[Override]
    public function forPurpose(string $namespace, string $purpose): self
    {
        QualifiedName::checkNamespace($namespace);
        self::checkPurpose($purpose);

        return new self($this->database, $this->logger, $namespace, $purpose);
    }

    #[Override]
    public function forNetwork(NetworkId $networkId): self
    {
        return new self(
            $this->database,
            $this->logger,
            QualifiedName::PLATFORM_NAMESPACE,
            'network_' . $networkId->value,
        );
    }

    /**
     * `IS_USED_LOCK()` answers `NULL` for a free lock,
     * so only an error is a failure
     */
    #[Override]
    public function holder(): ?int
    {
        $name   = $this->name();
        $holder = $this->database->get_var(
            $this->prepared('SELECT IS_USED_LOCK(%s)', $name),
        );

        if ('' !== $this->database->last_error) {
            throw $this->refusal(sprintf("IS_USED_LOCK('%s')", $name));
        }

        return is_numeric($holder) ? (int) $holder : null;
    }

    /**
     * one `SELECT` of an `IS_USED_LOCK()` a lock, whatever their number:
     * the server answers a `SELECT` of more expressions than a table
     * may have columns, which its documentation does not promise
     * (`AdvisoryLockTest`)
     *
     * @throws LogicException when the namespace or a purpose breaks its rule,
     *                        as `forPurpose()` refuses it
     * @throws LockUnavailableException when `SELECT DATABASE()`
     *                                  or the `SELECT` of the locks fails
     */
    #[Override]
    public function holdersOf(string $namespace, array $purposes): array
    {
        QualifiedName::checkNamespace($namespace);

        foreach ($purposes as $purpose) {
            self::checkPurpose($purpose);
        }

        if ([] === $purposes) {
            return [];
        }

        $installation = $this->installationHash();
        $names        = array_map(
            static fn(string $purpose): string
                => self::nameOf($namespace, $purpose, $installation),
            $purposes,
        );
        $expressions = array_fill(0, count($names), 'IS_USED_LOCK(%s)');
        $answers     = $this->database->get_row(
            $this->prepared('SELECT ' . implode(', ', $expressions), ...$names),
            ARRAY_N,
        );

        if (! is_array($answers) || '' !== $this->database->last_error) {
            throw $this->refusal(
                sprintf(
                    'IS_USED_LOCK() of %d locks of %s',
                    count($purposes),
                    $namespace,
                ),
            );
        }

        $holders = [];

        foreach ($purposes as $index => $purpose) {
            $holder            = $answers[$index] ?? null;
            $holders[$purpose] = is_numeric($holder) ? (int) $holder : null;
        }

        return $holders;
    }

    /**
     * the name is asked before the lock is taken, not at the release:
     * `name()` may throw, and a throw from the release would replace
     * the outcome of the work
     */
    #[Override]
    public function take(int $waitSeconds = 0): HeldLock
    {
        $name = $this->name();

        $this->acquire(
            $name,
            min(self::MAXIMUM_WAIT_SECONDS, max(0, $waitSeconds)),
        );
        $this->session->pin();

        return new HeldLock(fn() => $this->releaseAndUnpin($name));
    }

    /**
     * @throws LockUnavailableException when `SELECT DATABASE()` fails
     *                                  or answers no name
     */
    public function name(): string
    {
        return self::nameOf(
            $this->namespace,
            $this->purpose,
            $this->installationHash(),
        );
    }

    /**
     * @throws LogicException when the purpose breaks its rule
     */
    private static function checkPurpose(string $purpose): void
    {
        if (
            strlen($purpose) <= Lock::MAXIMUM_PURPOSE_LENGTH
            && 1 === preg_match(self::PURPOSE_PATTERN, $purpose)
        ) {
            return;
        }

        throw new LogicException(
            sprintf(
                'a lock purpose is 1 to %d characters of a-z, 0-9 and "_", "%s" given',
                Lock::MAXIMUM_PURPOSE_LENGTH,
                $purpose,
            ),
        );
    }

    /**
     * the name of the lock of a purpose of an owner, `''` for the lock
     * of no purpose, in the installation of the hash
     */
    private static function nameOf(
        string $namespace,
        string $purpose,
        string $installation,
    ): string {
        return self::PREFIX
            . ('' === $purpose ? '' : $namespace . '_' . $purpose . '_')
            . $installation;
    }

    /**
     * what ends the name of every lock of the installation.
     * the database is the server's answer for the session, not `DB_NAME`:
     * a drop-in may route `$wpdb` to another
     *
     * @throws LockUnavailableException when `SELECT DATABASE()` fails
     *                                  or answers no name
     */
    private function installationHash(): string
    {
        $database = $this->database->get_var('SELECT DATABASE()');

        if (! is_string($database) || '' !== $this->database->last_error) {
            throw $this->refusal('SELECT DATABASE()');
        }

        return substr(
            hash('sha256', $database . ':' . $this->database->base_prefix),
            0,
            self::INSTALLATION_HASH_LENGTH,
        );
    }

    /**
     * `GET_LOCK()` answers `1` taken, `0` timed out, `NULL` on an error
     *
     * @throws LockUnavailableException when `GET_LOCK()` fails
     *                                  or answers `NULL`
     * @throws LockHeldException when `GET_LOCK()` times out
     */
    private function acquire(string $name, int $waitSeconds): void
    {
        $acquired = $this->database->get_var(
            $this->prepared('SELECT GET_LOCK(%s, %d)', $name, $waitSeconds),
        );

        if (null === $acquired || '' !== $this->database->last_error) {
            throw $this->refusal(
                sprintf("GET_LOCK('%s', %d)", $name, $waitSeconds),
            );
        }

        if ('1' !== (string) $acquired) {
            throw LockHeldException::afterWaiting($waitSeconds);
        }
    }

    private function releaseAndUnpin(string $name): void
    {
        try {
            $this->release($name);
        } finally {
            $this->session->unpin();
        }
    }

    /**
     * `RELEASE_LOCK()` answers `1` released, `NULL` with an error
     * where the server failed, and `0` or `NULL` otherwise where the session
     * lost the lock during the work, so another process may have run beside it.
     * nothing is thrown: the caller needs the outcome of the work,
     * and a lock left held dies with the session
     */
    private function release(string $name): void
    {
        $query = $this->database->prepare(
            'SELECT RELEASE_LOCK(%s)',
            [$name],
        );
        $released = is_string($query) ? $this->database->get_var($query) : null;

        if ('1' === $released) {
            return;
        }

        if ('' !== $this->database->last_error) {
            $this->logger->error(
                'could not release the lock {name}: {error}',
                ['name' => $name, 'error' => $this->database->last_error],
            );

            return;
        }

        $this->logger->error(
            'this session no longer held the lock {name} when its work ended (RELEASE_LOCK returned {result}); another process may have overlapped it',
            ['name' => $name, 'result' => $released ?? 'NULL'],
        );
    }

    /**
     * `wpdb::prepare()` answers no query only for values that do not match
     * the format: a defect of this class, not a failure of the server
     *
     * @param literal-string $format
     *
     * @throws LogicException when `wpdb::prepare()` answers no query
     */
    private function prepared(string $format, string|int ...$values): string
    {
        $query = $this->database->prepare($format, ...$values);

        if (! is_string($query) || '' === $query) {
            throw new LogicException(
                sprintf('wpdb could not prepare %s', $format),
            );
        }

        return $query;
    }

    /**
     * the server's failure at a statement of the lock:
     * its error, or its answer of `NULL` where it gave none
     */
    private function refusal(string $statement): LockUnavailableException
    {
        $error = $this->database->last_error;

        return LockUnavailableException::serverRefused(
            '' === $error
                ? sprintf('%s answered NULL', $statement)
                : sprintf('%s failed: %s', $statement, $error),
        );
    }
}
