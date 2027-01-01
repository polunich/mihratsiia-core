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
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use RuntimeException;
use Throwable;

/**
 * an extension refused: registered wrongly by its plugin or theme,
 * with a directory or a baseline that cannot be read,
 * under an id the ledger keeps for another plugin, must-use plugin or theme,
 * asked for by an id no extension of this process is registered under,
 * named for a job on sites none of which is known to register or run it,
 * or asked for a new migration of a kind of target it registers
 * no directory for, or of none named where it registers several.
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
     * a kind of target the extension registers no directory for,
     * asked of it for a new migration or by the history table
     * of its baseline: `extension`, `targetKind` (`TargetKind`)
     */
    public const string NO_DIRECTORY_FOR_TARGET_KIND = Area::NAMESPACE_NAME
        . '/extension without directory for target kind';

    /**
     * a new migration of no kind of target named, where the extension
     * registers directories for several: `extension`; `targetKinds`,
     * those it does (`TargetKind`), joined by ", "
     */
    public const string SEVERAL_DIRECTORIES = Area::NAMESPACE_NAME
        . '/extension with several directories';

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
     * a migration declared removed by a name that breaks the rule
     * of `MigrationName`, or with a version that is none:
     * `extension`, `migration`, `version`
     */
    public const string INVALID_REMOVED_MIGRATION = Area::NAMESPACE_NAME
        . '/removed migration invalid';

    /**
     * a migration declared removed whose file is there:
     * `extension`, `migration`, `version`
     */
    public const string REMOVED_MIGRATION_ON_DISK = Area::NAMESPACE_NAME
        . '/removed migration on disk';

    /**
     * a migration declared manual that has no file: `extension`, `migration`
     */
    public const string MANUAL_MIGRATION_WITHOUT_FILE = Area::NAMESPACE_NAME
        . '/manual migration without file';

    /**
     * a dependency declared by a name that breaks the rule of `MigrationName`,
     * or on a label that names no migration:
     * `extension`, `migration`, `dependency`, the label
     */
    public const string INVALID_DEPENDENCY = Area::NAMESPACE_NAME
        . '/dependency invalid';

    /**
     * a dependency declared for a migration of the extension
     * that has no file: `extension`, `migration`
     */
    public const string DEPENDENCY_OF_UNKNOWN_MIGRATION = Area::NAMESPACE_NAME
        . '/dependency of an unknown migration';

    /**
     * a migration declared to need one of the same extension
     * that a migrate run takes after it, or itself:
     * `extension`, `migration`, `dependency`, the names of the two
     */
    public const string DEPENDENCY_ON_LATER_MIGRATION = Area::NAMESPACE_NAME
        . '/dependency on a later migration';

    /**
     * an id two extensions register under: `extension`
     */
    public const string REGISTERED_TWICE = Area::NAMESPACE_NAME
        . '/extension registered twice';

    /**
     * an extension no code of the process registers: `extension`
     */
    public const string NOT_REGISTERED = Area::NAMESPACE_NAME
        . '/extension not registered';

    /**
     * an extension named for a job on sites none of which is known to run it:
     * `extension`; `address`, the URL of a site of the network that does,
     * absent where none is known to
     */
    public const string RUN_ON_NO_SITE = Area::NAMESPACE_NAME
        . '/extension run on no site';

    /**
     * an extension named for a job on sites none of which is known
     * to register it: `extension` and `address`, as `RUN_ON_NO_SITE` has them
     */
    public const string REGISTERED_ON_NO_SITE = Area::NAMESPACE_NAME
        . '/extension registered on no site';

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
    public static function withoutDirectoryFor(
        ExtensionId $id,
        TargetKind $targetKind,
    ): self {
        return new self(new Reason(
            self::NO_DIRECTORY_FOR_TARGET_KIND,
            ['extension' => $id->value, 'targetKind' => $targetKind->value],
        ));
    }

    /**
     * @internal
     *
     * @param list<TargetKind> $targetKinds those it registers
     *                                      a directory for
     */
    public static function severalDirectories(
        ExtensionId $id,
        array $targetKinds,
    ): self {
        return new self(new Reason(
            self::SEVERAL_DIRECTORIES,
            [
                'extension'   => $id->value,
                'targetKinds' => implode(
                    ', ',
                    array_column($targetKinds, 'value'),
                ),
            ],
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
     * @param string $detail what the code of the baseline threw,
     *                       or why its table could not be read
     */
    public static function unreadableBaseline(
        ExtensionId $id,
        string $detail,
        ?Throwable $previous = null,
    ): self {
        return new self(
            new Reason(
                self::UNREADABLE_BASELINE,
                ['extension' => $id->value, 'detail' => $detail],
            ),
            previous: $previous,
        );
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
     *
     * @param string $migrationName as the code of the extension names it
     * @param string $version as the code of the extension gives it
     */
    public static function invalidRemovedMigration(
        ExtensionId $id,
        string $migrationName,
        string $version,
        Throwable $previous,
    ): self {
        return new self(
            new Reason(
                self::INVALID_REMOVED_MIGRATION,
                [
                    'extension' => $id->value,
                    'migration' => $migrationName,
                    'version'   => $version,
                ],
            ),
            previous: $previous,
        );
    }

    /**
     * @internal
     *
     * @param string $version the version told to have removed the migration
     */
    public static function removedMigrationOnDisk(
        MigrationId $migrationId,
        string $version,
    ): self {
        return new self(new Reason(
            self::REMOVED_MIGRATION_ON_DISK,
            [
                'extension' => $migrationId->extensionId->value,
                'migration' => $migrationId->migrationName->value,
                'version'   => $version,
            ],
        ));
    }

    /**
     * @internal
     *
     * @param string $migrationName as the code of the extension names it
     */
    public static function manualMigrationWithoutFile(
        ExtensionId $id,
        string $migrationName,
    ): self {
        return new self(new Reason(
            self::MANUAL_MIGRATION_WITHOUT_FILE,
            ['extension' => $id->value, 'migration' => $migrationName],
        ));
    }

    /**
     * @internal
     *
     * @param string $migrationName as the code of the extension names it
     * @param string $label as the code of the extension gives it
     */
    public static function invalidDependency(
        ExtensionId $id,
        string $migrationName,
        string $label,
        Throwable $previous,
    ): self {
        return new self(
            new Reason(
                self::INVALID_DEPENDENCY,
                [
                    'extension'  => $id->value,
                    'migration'  => $migrationName,
                    'dependency' => $label,
                ],
            ),
            previous: $previous,
        );
    }

    /**
     * @internal
     */
    public static function dependencyOfUnknownMigration(
        ExtensionId $id,
        string $migrationName,
    ): self {
        return new self(new Reason(
            self::DEPENDENCY_OF_UNKNOWN_MIGRATION,
            ['extension' => $id->value, 'migration' => $migrationName],
        ));
    }

    /**
     * @internal
     *
     * @param MigrationId $dependent the migration that needs the other
     */
    public static function dependencyOnLaterMigration(
        MigrationId $dependent,
        MigrationName $needed,
    ): self {
        return new self(new Reason(
            self::DEPENDENCY_ON_LATER_MIGRATION,
            [
                'extension'  => $dependent->extensionId->value,
                'migration'  => $dependent->migrationName->value,
                'dependency' => $needed->value,
            ],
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
    public static function notRegistered(ExtensionId $id): self
    {
        return new self(new Reason(
            self::NOT_REGISTERED,
            ['extension' => $id->value],
        ));
    }

    /**
     * @internal
     *
     * @param string|null $address the address of a site of the network
     *                             that runs the extension,
     *                             null where none is known to
     */
    public static function runOnNoSite(ExtensionId $id, ?string $address): self
    {
        return self::withoutSite(self::RUN_ON_NO_SITE, $id, $address);
    }

    /**
     * @internal
     *
     * @param string|null $address the address of a site of the network
     *                             that registers the extension,
     *                             null where none is known to
     */
    public static function registeredOnNoSite(
        ExtensionId $id,
        ?string $address,
    ): self {
        return self::withoutSite(self::REGISTERED_ON_NO_SITE, $id, $address);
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

    private static function withoutSite(
        string $code,
        ExtensionId $id,
        ?string $address,
    ): self {
        $parameters = ['extension' => $id->value];

        if (null !== $address) {
            $parameters['address'] = $address;
        }

        return new self(new Reason($code, $parameters));
    }
}
