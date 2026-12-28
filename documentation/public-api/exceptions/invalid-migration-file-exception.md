# `InvalidMigrationFileException`

`Polunich\Mihratsiia\Core\Migration\Domain\Files\InvalidMigrationFileException`

a migration file that cannot take part in a migrate run: misnamed, named twice, unreadable, or returning what this runner refuses to apply. it tells why in no language as well (`Explained`)

`final class InvalidMigrationFileException extends RuntimeException implements `[`Explained`](../exceptions/explained.md)

## constants

- `INVALID_NAME = 'migration/migration file misnamed'`: a file whose name breaks the rule of `MigrationName`: `path`
- `NAMED_TWICE = 'migration/migration file named twice'`: a name in two directories of the extension: `extension`, `migration`
- `UNREADABLE = 'migration/migration file unreadable'`: a file that cannot be read: `path`
- `UNKNOWN_FORMAT = 'migration/migration file of unknown format'`: a file that returns what neither this runner nor an adapter knows: `path`, `type`
- `BATCHED_REPEATABLE = 'migration/migration file batched and repeatable'`: a repeatable file that returns a batched migration: `path`
- `AMBIGUOUS = 'migration/migration file ambiguous'`: a file whose migration is both a `Migration` and `Batched`: `path`

## properties

- `readonly `[`Reason`](../values/reason.md)` $reason`
