# `MigrationFile`

`Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile`

one migration file of an extension, named by the file name without `.php`. its contents are read when they are asked for, each time, so listing the files of an extension reads none of them

`final readonly class MigrationFile`

## constants

- `EXTENSION = '.php'`

## properties

- `readonly `[`MigrationName`](../values/migration-name.md)` $name`
- `readonly `[`MigrationCategory`](../values/migration-category.md)` $category`
- `readonly `[`ExtensionId`](../values/extension-id.md)` $extensionId`
- `readonly `[`TargetKind`](../values/target-kind.md)` $targetKind`
- `readonly string $path`

## methods

### `id()`

```php
id(): MigrationId
```

the migration among those of every extension: the extension of the file with its name

returns [`MigrationId`](../values/migration-id.md)

### `checksum()`

```php
checksum(): Checksum
```

the checksum of the contents the file holds now

returns [`Checksum`](../values/checksum.md)

throws:

- [`InvalidMigrationFileException`](../exceptions/invalid-migration-file-exception.md): when the file cannot be read
