# `InvalidExtensionException`

`Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException`

an extension refused: registered wrongly by its plugin or theme, with a directory or a baseline that cannot be read, under an id the ledger keeps for another plugin, must-use plugin or theme, asked for by an id no extension of this process is registered under, named for a job on sites none of which is known to register or run it, or asked for a new migration of a kind of target it registers no directory for, or of none named where it registers several. it tells why in no language as well (`Explained`)

`final class InvalidExtensionException extends RuntimeException implements `[`Explained`](../exceptions/explained.md)

## constants

- `INVALID_ID = 'migration/extension id invalid'`: an id that breaks the rule of `ExtensionId`: `extension`
- `NO_DIRECTORY = 'migration/extension without directory'`: an extension that names no directory of migrations: `extension`
- `EMPTY_DIRECTORY = 'migration/extension directory empty'`: a directory named by an empty path: `extension`
- `NO_DIRECTORY_FOR_TARGET_KIND = 'migration/extension without directory for target kind'`: a kind of target the extension registers no directory for, asked of it for a new migration or by the history table of its baseline: `extension`, `targetKind` (`TargetKind`)
- `SEVERAL_DIRECTORIES = 'migration/extension with several directories'`: a new migration of no kind of target named, where the extension registers directories for several: `extension`; `targetKinds`, those it does (`TargetKind`), joined by ", "
- `UNREADABLE_DIRECTORY = 'migration/extension directory unreadable'`: a directory that does not exist or cannot be read: `extension`, `directory`
- `NOT_INSTALLED = 'migration/extension owner not installed'`: a plugin's main file, a file of a must-use plugin or a theme's directory that is not installed where wordpress loads its kind from: `extension`, `kind` (`OwnerKind`), `path`
- `OWNED_BY_ANOTHER = 'migration/extension owned by another'`: an extension whose id the ledger keeps for another plugin, must-use plugin or theme, which is installed: `extension`; `kind` (`OwnerKind`) and `location` of the code that registers it; `ownerKind` and `ownerLocation` of the owner the ledger keeps (`Owner`); `address`, that of the site whose process refused it, as WP-CLI's `--url` takes it
- `OWNER_GONE = 'migration/extension owner gone'`: an extension whose id the ledger keeps for another plugin, must-use plugin or theme, which is no longer installed: the details of `OWNED_BY_ANOTHER`
- `UNREADABLE_BASELINE = 'migration/extension baseline unreadable'`: a baseline whose code threw: `extension`, `detail`, what the code threw
- `RUNS_AFTER_ITSELF = 'migration/extension runs after itself'`: an extension that runs after itself: `extension`
- `INVALID_REMOVED_MIGRATION = 'migration/removed migration invalid'`: a migration declared removed by a name that breaks the rule of `MigrationName`, or with a version that is none: `extension`, `migration`, `version`
- `REMOVED_MIGRATION_ON_DISK = 'migration/removed migration on disk'`: a migration declared removed whose file is there: `extension`, `migration`, `version`
- `MANUAL_MIGRATION_WITHOUT_FILE = 'migration/manual migration without file'`: a migration declared manual that has no file: `extension`, `migration`
- `INVALID_DEPENDENCY = 'migration/dependency invalid'`: a dependency declared by a name that breaks the rule of `MigrationName`, or on a label that names no migration: `extension`, `migration`, `dependency`, the label
- `DEPENDENCY_OF_UNKNOWN_MIGRATION = 'migration/dependency of an unknown migration'`: a dependency declared for a migration of the extension that has no file: `extension`, `migration`
- `DEPENDENCY_ON_LATER_MIGRATION = 'migration/dependency on a later migration'`: a migration declared to need one of the same extension that a migrate run takes after it, or itself: `extension`, `migration`, `dependency`, the names of the two
- `REGISTERED_TWICE = 'migration/extension registered twice'`: an id two extensions register under: `extension`
- `NOT_REGISTERED = 'migration/extension not registered'`: an extension no code of the process registers: `extension`
- `RUN_ON_NO_SITE = 'migration/extension run on no site'`: an extension named for a job on sites none of which is known to run it: `extension`; `address`, the URL of a site of the network that does, absent where none is known to
- `REGISTERED_ON_NO_SITE = 'migration/extension registered on no site'`: an extension named for a job on sites none of which is known to register it: `extension` and `address`, as `RUN_ON_NO_SITE` has them
- `CYCLE = 'migration/extensions in a cycle'`: extensions that each migrate run after another: `extensions`, joined by ", "

## properties

- `readonly `[`Reason`](../values/reason.md)` $reason`
