# `InvalidMigrationFileException`

`Polunich\Mihratsiia\Core\Migration\Domain\Files\InvalidMigrationFileException`

a migration file that cannot take part in a migrate run: misnamed, named twice, unreadable, or returning what this runner refuses to apply; or one that cannot be created: its name is taken or declared removed, no name sorts after the last one, or its path cannot be written. it tells why in no language as well (`Explained`)

`final class InvalidMigrationFileException extends RuntimeException implements `[`Explained`](../exceptions/explained.md)

## constants

- `INVALID_NAME = 'migration/migration file misnamed'`: a file whose name breaks the rule of `MigrationName`: `path`
- `NAMED_TWICE = 'migration/migration file named twice'`: a name in two directories of the extension: `extension`, `migration`
- `UNREADABLE = 'migration/migration file unreadable'`: a file that cannot be read: `path`
- `UNKNOWN_FORMAT = 'migration/migration file of unknown format'`: a file that returns what neither this runner nor an adapter knows: `path`, `type`
- `BATCHED_REPEATABLE = 'migration/migration file batched and repeatable'`: a repeatable file that returns a batched migration: `path`
- `AMBIGUOUS = 'migration/migration file ambiguous'`: a file whose migration is both a `Migration` and `Batched`: `path`
- `AMBIGUOUSLY_REVERSIBLE = 'migration/migration file ambiguously reversible'`: a file whose migration is both `Reversible` and `BatchedReversible`: `path`
- `EXISTS = 'migration/migration file exists'`: a file to be created whose name one of the extension has, or whose path is taken: `path`, that of the one there
- `NAMED_AS_REMOVED = 'migration/migration file named as removed'`: a file to be created by the name of a migration its extension declares removed: `extension`, `migration`, `version`
- `NO_LATER_NAME = 'migration/migration file without later name'`: a file to be created after a migration that no name sorts after, as one whose date is none of the calendar: `extension`, `migration`
- `UNWRITABLE = 'migration/migration file unwritable'`: a file to be created, or the directory for it, that cannot be written: `path`

## properties

- `readonly `[`Reason`](../values/reason.md)` $reason`
