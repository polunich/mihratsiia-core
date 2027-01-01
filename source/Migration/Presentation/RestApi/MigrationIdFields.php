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

namespace Polunich\Mihratsiia\Core\Migration\Presentation\RestApi;

use Closure;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\StringCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Attribute;

/**
 * @internal the attributes by which a resource names a migration
 *
 * @template T of object
 */
final readonly class MigrationIdFields
{
    /**
     * @param Closure(T): MigrationId $migrationId the migration of a record
     */
    public function __construct(
        private Closure $migrationId,
    ) {}

    public function extensionId(): Attribute
    {
        return Attribute::make('extensionId', new StringCodec())
            ->accessor($this->extensionIdOf(...));
    }

    public function migrationName(): Attribute
    {
        return Attribute::make('migrationName', new StringCodec())
            ->accessor($this->migrationNameOf(...));
    }

    /**
     * @param T $record
     */
    private function extensionIdOf(object $record): string
    {
        return ($this->migrationId)($record)->extensionId->value;
    }

    /**
     * @param T $record
     */
    private function migrationNameOf(object $record): string
    {
        return ($this->migrationId)($record)->migrationName->value;
    }
}
