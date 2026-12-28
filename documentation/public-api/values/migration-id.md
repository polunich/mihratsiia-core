# `MigrationId`

`Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId`

a migration among those of every extension: a name is unique within its extension alone

`final readonly class MigrationId`

## properties

- `readonly `[`ExtensionId`](../values/extension-id.md)` $extensionId`
- `readonly `[`MigrationName`](../values/migration-name.md)` $migrationName`

## methods

### `equals()`

```php
equals(MigrationId $other): bool
```

parameters:

- `$other`, [`MigrationId`](../values/migration-id.md)

### `label()`

```php
label(): string
```

`<extension id>/<migration name>`: neither holds a `/`
