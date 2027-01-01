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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Migrations;

use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\DescribedCodec;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Members;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\Codec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\ListCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\StringCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Operation\Values;

/**
 * @internal the extensions a run names, as a client writes them:
 *           `extensionIds` among the parameters of a job,
 *           and in the query of a read of what such a run would do
 */
final class NamedExtensions
{
    public const string NAME = 'extensionIds';

    private const string SEPARATOR = ',';

    private function __construct() {}

    /**
     * the ids as a body lists them
     *
     * @return Codec<list<string>>
     */
    public static function codec(): Codec
    {
        return new ListCodec(self::idCodec());
    }

    /**
     * one id
     */
    public static function idCodec(): StringCodec
    {
        return new StringCodec(
            1,
            ExtensionId::MAXIMUM_LENGTH,
            pattern: '^' . ExtensionId::PATTERN . '$',
        );
    }

    /**
     * the ids as a query lists them, comma-separated
     * as JSON:API writes the lists of its own parameters
     *
     * @return DescribedCodec<string>
     */
    public static function queryCodec(): DescribedCodec
    {
        return new DescribedCodec(
            new StringCodec(pattern: sprintf(
                '^%1$s(?:%2$s%1$s)*$',
                ExtensionId::PATTERN,
                self::SEPARATOR,
            )),
            'the ids of the extensions the run names, comma-separated;'
                . ' every extension where it is left out',
        );
    }

    /**
     * the ids as `codec()` read them, each by the rule of an extension id
     *
     * @return list<ExtensionId>|null null for every extension
     */
    public static function of(mixed $ids): ?array
    {
        if (! is_array($ids)) {
            return null;
        }

        return ExtensionId::fromValues(
            array_values(array_filter($ids, is_string(...))),
        );
    }

    /**
     * the ids as `codec()` writes them
     *
     * @param list<ExtensionId>|null $extensionIds null for every extension
     *
     * @return list<string>|null
     */
    public static function values(?array $extensionIds): ?array
    {
        if (null === $extensionIds) {
            return null;
        }

        return array_map(
            static fn(ExtensionId $extensionId): string => $extensionId->value,
            $extensionIds,
        );
    }

    /**
     * the ids as `queryCodec()` read them
     *
     * @param Values<mixed> $queryParameters
     *
     * @return list<ExtensionId>|null null for every extension
     */
    public static function inQuery(Values $queryParameters): ?array
    {
        $ids = Members::optional($queryParameters, self::NAME);

        return is_string($ids)
            ? self::of(explode(self::SEPARATOR, $ids))
            : null;
    }
}
