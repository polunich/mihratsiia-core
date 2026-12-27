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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Extensions;

use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Owner;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\OwnerKind;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use RuntimeException;
use Throwable;

/**
 * an extension refused: registered wrongly by its plugin or theme,
 * with a directory or a baseline that cannot be read,
 * under an id the ledger keeps for another plugin, must-use plugin or theme,
 * or asked for by an id no extension of this process is registered under.
 * it tells why in no language as well (`Explained`)
 *
 * @api
 */
final class InvalidExtensionException extends RuntimeException implements
    Explained
{
    /**
     * an id that breaks the rule of `ExtensionId`: `extension`
     */
    public const string INVALID_ID
        = Area::NAMESPACE_NAME . '/extension id invalid';

    /**
     * an extension that names no directory of migrations: `extension`
     */
    public const string NO_DIRECTORY = Area::NAMESPACE_NAME
        . '/extension without directory';

    /**
     * a directory named by an empty path: `extension`
     */
    public const string EMPTY_DIRECTORY = Area::NAMESPACE_NAME
        . '/extension directory empty';

    /**
     * a directory that does not exist or cannot be read:
     * `extension`, `directory`
     */
    public const string UNREADABLE_DIRECTORY = Area::NAMESPACE_NAME
        . '/extension directory unreadable';

    /**
     * a plugin's main file, a file of a must-use plugin or a theme's directory
     * that is not installed where wordpress loads its kind from:
     * `extension`, `kind` (`OwnerKind`), `path`
     */
    public const string NOT_INSTALLED = Area::NAMESPACE_NAME
        . '/extension owner not installed';

    /**
     * an extension whose id the ledger keeps for another plugin, must-use
     * plugin or theme, which is installed: `extension`; `kind` (`OwnerKind`)
     * and `location` of the code that registers it; `ownerKind`
     * and `ownerLocation` of the owner the ledger keeps (`Owner`); `address`,
     * that of the site whose process refused it, as WP-CLI's `--url` takes it
     */
    public const string OWNED_BY_ANOTHER = Area::NAMESPACE_NAME
        . '/extension owned by another';

    /**
     * an extension whose id the ledger keeps for another plugin, must-use
     * plugin or theme, which is no longer installed:
     * the details of `OWNED_BY_ANOTHER`
     */
    public const string OWNER_GONE
        = Area::NAMESPACE_NAME . '/extension owner gone';

    /**
     * a baseline whose code threw: `extension`, `detail`, what the code threw
     */
    public const string UNREADABLE_BASELINE = Area::NAMESPACE_NAME
        . '/extension baseline unreadable';

    /**
     * an extension that runs after itself: `extension`
     */
    public const string RUNS_AFTER_ITSELF = Area::NAMESPACE_NAME
        . '/extension runs after itself';

    /**
     * an id two extensions register under: `extension`
     */
    public const string REGISTERED_TWICE = Area::NAMESPACE_NAME
        . '/extension registered twice';

    /**
     * an id no extension of the process registers under: `extension`
     */
    public const string UNKNOWN = Area::NAMESPACE_NAME . '/extension unknown';

    /**
     * extensions that each migrate run after another: `extensions`,
     * joined by ", "
     */
    public const string CYCLE = Area::NAMESPACE_NAME . '/extensions in a cycle';

    /**
     * @internal
     *
     * @param string|null $message the reason with the process it came from,
     *                             null for the reason alone
     */
    public function __construct(
        public readonly Reason $reason,
        ?string $message = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            $message ?? $reason->summary(),
            previous: $previous,
        );
    }

    /**
     * @internal
     */
    public static function invalidId(
        string $id,
        ?Throwable $previous = null,
    ): self {
        return new self(
            new Reason(self::INVALID_ID, ['extension' => $id]),
            previous: $previous,
        );
    }

    /**
     * @internal
     */
    public static function withoutDirectory(ExtensionId $id): self
    {
        return new self(new Reason(
            self::NO_DIRECTORY,
            ['extension' => $id->value],
        ));
    }

    /**
     * @internal
     */
    public static function emptyDirectory(ExtensionId $id): self
    {
        return new self(new Reason(
            self::EMPTY_DIRECTORY,
            ['extension' => $id->value],
        ));
    }

    /**
     * @internal
     */
    public static function unreadableDirectory(
        ExtensionId $id,
        string $directory,
    ): self {
        return new self(new Reason(
            self::UNREADABLE_DIRECTORY,
            ['extension' => $id->value, 'directory' => $directory],
        ));
    }

    /**
     * @internal
     */
    public static function notInstalled(
        ExtensionId $id,
        OwnerKind $kind,
        string $path,
    ): self {
        return new self(new Reason(
            self::NOT_INSTALLED,
            [
                'extension' => $id->value,
                'kind'      => $kind->value,
                'path'      => $path,
            ],
        ));
    }

    /**
     * @internal
     *
     * @param Owner $owner the owner the ledger keeps, which is installed
     * @param Owner $registrant the code that registers the extension
     * @param string $address the address of the site whose process refuses it
     */
    public static function ownedByAnother(
        ExtensionId $id,
        Owner $owner,
        Owner $registrant,
        string $address,
    ): self {
        return new self(self::ownerReason(
            self::OWNED_BY_ANOTHER,
            $id,
            $owner,
            $registrant,
            $address,
        ));
    }

    /**
     * @internal
     *
     * @param Owner $owner the owner the ledger keeps, which is gone
     * @param Owner $registrant the code that registers the extension
     * @param string $address the address of the site whose process refuses it
     */
    public static function ownerGone(
        ExtensionId $id,
        Owner $owner,
        Owner $registrant,
        string $address,
    ): self {
        return new self(self::ownerReason(
            self::OWNER_GONE,
            $id,
            $owner,
            $registrant,
            $address,
        ));
    }

    /**
     * @internal
     *
     * @param string $detail what the code of the baseline threw
     */
    public static function unreadableBaseline(
        ExtensionId $id,
        string $detail,
    ): self {
        return new self(new Reason(
            self::UNREADABLE_BASELINE,
            ['extension' => $id->value, 'detail' => $detail],
        ));
    }

    /**
     * @internal
     */
    public static function runsAfterItself(ExtensionId $id): self
    {
        return new self(new Reason(
            self::RUNS_AFTER_ITSELF,
            ['extension' => $id->value],
        ));
    }

    /**
     * @internal
     */
    public static function registeredTwice(ExtensionId $id): self
    {
        return new self(new Reason(
            self::REGISTERED_TWICE,
            ['extension' => $id->value],
        ));
    }

    /**
     * @internal
     */
    public static function unknown(ExtensionId $id): self
    {
        return new self(new Reason(self::UNKNOWN, ['extension' => $id->value]));
    }

    /**
     * @internal
     *
     * @param list<string> $ids
     */
    public static function cycle(array $ids): self
    {
        return new self(new Reason(
            self::CYCLE,
            ['extensions' => implode(', ', $ids)],
        ));
    }

    private static function ownerReason(
        string $code,
        ExtensionId $id,
        Owner $owner,
        Owner $registrant,
        string $address,
    ): Reason {
        return new Reason(
            $code,
            [
                'extension'     => $id->value,
                'kind'          => $registrant->kind->value,
                'location'      => $registrant->location,
                'ownerKind'     => $owner->kind->value,
                'ownerLocation' => $owner->location,
                'address'       => $address,
            ],
        );
    }
}
