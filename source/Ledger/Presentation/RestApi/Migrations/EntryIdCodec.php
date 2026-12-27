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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Migrations;

use InvalidArgumentException;
use Override;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\DecodeException;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\Pointer;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\Schema\Schema;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\SegmentCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\StringCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\ViolationCode;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\VisibilityFilter;

/**
 * the id of one migration on one target (`EntryId::key()`).
 * every character is unreserved in a URL, so the id stands
 * in a path segment as it is
 */
final readonly class EntryIdCodec implements SegmentCodec
{
    private const string SEGMENT = Target::KEY_PATTERN . '~'
        . ExtensionId::PATTERN . '~' . MigrationName::PATTERN;

    private const string SCHEMA_PATTERN = '^' . self::SEGMENT . '$';

    #[Override]
    public function decode(
        mixed $input,
        Pointer $pointer,
        ?VisibilityFilter $visibilityFilter = null,
    ): string {
        if (
            ! is_string($input)
            || 1 !== preg_match('/' . self::SCHEMA_PATTERN . '/D', $input)
        ) {
            throw new DecodeException([
                ViolationCode::PatternMismatch->at(
                    $pointer,
                    self::SCHEMA_PATTERN,
                ),
            ]);
        }

        return $input;
    }

    #[Override]
    public function encode(mixed $value): string
    {
        if (
            ! is_string($value)
            || 1 !== preg_match('/' . self::SCHEMA_PATTERN . '/D', $value)
        ) {
            throw new InvalidArgumentException(
                'an entry id is <target>~<extension>~<migration>',
            );
        }

        return $value;
    }

    #[Override]
    public function schema(?VisibilityFilter $visibilityFilter = null): Schema
    {
        return new StringCodec(pattern: self::SCHEMA_PATTERN)
            ->schema($visibilityFilter);
    }

    #[Override]
    public function segmentPattern(): string
    {
        return self::SEGMENT;
    }
}
