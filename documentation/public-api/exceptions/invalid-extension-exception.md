# `InvalidExtensionException`

`Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException`

an extension refused: registered wrongly by its plugin or theme, with a directory or a baseline that cannot be read, under an id the ledger keeps for another plugin, must-use plugin or theme, or asked for by an id no extension of this process is registered under. it tells why in no language as well (`Explained`)

`final class InvalidExtensionException extends RuntimeException implements `[`Explained`](../exceptions/explained.md)

## constants

- `INVALID_ID = 'migration/extension id invalid'`: an id that breaks the rule of `ExtensionId`: `extension`
- `NO_DIRECTORY = 'migration/extension without directory'`: an extension that names no directory of migrations: `extension`
- `EMPTY_DIRECTORY = 'migration/extension directory empty'`: a directory named by an empty path: `extension`
- `UNREADABLE_DIRECTORY = 'migration/extension directory unreadable'`: a directory that does not exist or cannot be read: `extension`, `directory`
- `NOT_INSTALLED = 'migration/extension owner not installed'`: a plugin's main file, a file of a must-use plugin or a theme's directory that is not installed where wordpress loads its kind from: `extension`, `kind` (`OwnerKind`), `path`
- `OWNED_BY_ANOTHER = 'migration/extension owned by another'`: an extension whose id the ledger keeps for another plugin, must-use plugin or theme, which is installed: `extension`; `kind` (`OwnerKind`) and `location` of the code that registers it; `ownerKind` and `ownerLocation` of the owner the ledger keeps (`Owner`); `address`, that of the site whose process refused it, as WP-CLI's `--url` takes it
- `OWNER_GONE = 'migration/extension owner gone'`: an extension whose id the ledger keeps for another plugin, must-use plugin or theme, which is no longer installed: the details of `OWNED_BY_ANOTHER`
- `UNREADABLE_BASELINE = 'migration/extension baseline unreadable'`: a baseline whose code threw: `extension`, `detail`, what the code threw
- `RUNS_AFTER_ITSELF = 'migration/extension runs after itself'`: an extension that runs after itself: `extension`
- `REGISTERED_TWICE = 'migration/extension registered twice'`: an id two extensions register under: `extension`
- `UNKNOWN = 'migration/extension unknown'`: an id no extension of the process registers under: `extension`
- `CYCLE = 'migration/extensions in a cycle'`: extensions that each migrate run after another: `extensions`, joined by ", "

## properties

- `readonly `[`Reason`](../values/reason.md)` $reason`
