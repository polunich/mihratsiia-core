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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Declarations;

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;

/**
 * the migrations an extension shipped once and ships no more,
 * each with the first version of its code without the file.
 * no file is left to tell the kind of target each applied to,
 * so they are told by that kind
 *
 * @internal
 */
final readonly class RemovedMigrations
{
    /**
     * a version starts with a digit:
     * `version_compare()` takes one that starts with a letter, as `v4.0`,
     * for older than every one that starts with a digit
     */
    private const string VERSION_PATTERN = '/^[0-9][0-9A-Za-z.+_-]*$/D';

    /**
     * @param array<
     *     value-of<TargetKind>,
     *     non-empty-array<string, string>,
     * > $versions by the kind of target, then by migration name,
     *             the kinds that have one alone
     */
    private function __construct(
        private array $versions,
    ) {}

    public static function none(): self
    {
        return new self([]);
    }

    /**
     * with one more of the kind
     *
     * @param string $version the first version of the code without its file
     *
     * @throws InvalidArgumentException when the version breaks its rule
     */
    public function with(
        TargetKind $targetKind,
        MigrationName $name,
        string $version,
    ): self {
        if (1 !== preg_match(self::VERSION_PATTERN, $version)) {
            throw new InvalidArgumentException(
                sprintf(
                    'a version starts with a digit and goes on in a-z, A-Z, 0-9, ".", "-", "+" and "_", "%s" given',
                    $version,
                ),
            );
        }

        $versions = $this->versions;

        $versions[$targetKind->value][$name->value] = $version;

        ksort($versions[$targetKind->value], SORT_STRING);

        return new self($versions);
    }

    /**
     * whether the extension declares a migration of the kind removed
     */
    public function has(TargetKind $targetKind): bool
    {
        return isset($this->versions[$targetKind->value]);
    }

    /**
     * the version that removed each migration of the kind
     *
     * @return array<string, string> by migration name, in name order
     */
    public function versions(TargetKind $targetKind): array
    {
        return $this->versions[$targetKind->value] ?? [];
    }

    /**
     * the version that removed the migration of the kind,
     * null where the extension declares none
     */
    public function version(
        TargetKind $targetKind,
        MigrationName $migrationName,
    ): ?string {
        return $this->versions($targetKind)[$migrationName->value] ?? null;
    }

    /**
     * @return list<string> a line for each migration (`Declarations::facts()`)
     */
    public function facts(): array
    {
        $facts = [];

        foreach (TargetKind::cases() as $kind) {
            foreach ($this->versions($kind) as $name => $version) {
                $facts[] = implode(
                    ' ',
                    ['removed', $kind->value, $name, $version],
                );
            }
        }

        return $facts;
    }

    /**
     * whether the extension declares the migration removed, of whatever kind
     */
    public function names(MigrationName $migrationName): bool
    {
        return array_any(
            $this->versions,
            static fn(array $ofKind): bool
                => isset($ofKind[$migrationName->value]),
        );
    }
}
