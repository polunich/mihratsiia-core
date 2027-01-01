# `CreatedMigrationFile`

`Polunich\Mihratsiia\Core\Migration\Domain\Creation\CreatedMigrationFile`

a migration file as it was created

`final readonly class CreatedMigrationFile`

## properties

- `readonly `[`MigrationFile`](../registering/migration-file.md)` $file`
- `readonly bool $isDirectoryCreated`: whether the directory it lies in was missing and was made with it, as for the first migration of an extension; where no first one is expected, the extension registers a mistyped path
