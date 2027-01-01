# `SeedFile`

`Polunich\Mihratsiia\Core\Seed\Domain\Files\SeedFile`

one seed file of an extension, named by the file name without `.php`. it is required when its seed is asked for, so listing the files of an extension runs none of them

`final readonly class SeedFile`

## properties

- `readonly `[`SeedName`](../seeds/seed-name.md)` $name`
- `readonly `[`ExtensionId`](../values/extension-id.md)` $extensionId`
- `readonly `[`TargetKind`](../values/target-kind.md)` $targetKind`
- `readonly string $path`

## methods

### `id()`

```php
id(): SeedId
```

returns [`SeedId`](../seeds/seed-id.md)
